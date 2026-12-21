<?php

namespace App\Http\Controllers;

use App\Jobs\RunStoreWorker;
use App\Services\OrderItems;
use App\Services\Paystack;
use App\Services\StoreContact;
use App\Services\Worker;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class WebhookController extends Controller
{
    private function record(string $kind, ?int $store, string $raw)
    {
        $data = json_decode($raw, true);
        abort_unless(is_array($data), 400);
        DB::table('webhook_events')->insertOrIgnore(['store_id' => $store, 'kind' => $kind, 'dedupe' => hash('sha256', $kind.':'.$store.':'.$raw), 'payload' => $raw, 'created_at' => now(), 'updated_at' => now()]);
        $this->kickWorker();

        return response('ok');
    }

    // Shoppers expect a reply in seconds, but store:work only runs on the
    // once-a-minute cron. When no queue worker is configured, drain the queues
    // in a terminating callback — it runs after the 'ok' response is flushed,
    // so Meta gets its fast ack while the shopper's reply goes out immediately.
    // The shared 'store-work' lock keeps this from colliding with the cron run
    // or a second simultaneous webhook; whoever loses the lock skips and the
    // winner's run picks up every pending row anyway.
    private function kickWorker(): void
    {
        try {
            if (RunStoreWorker::dispatchIfConfigured()) {
                return;
            }
        } catch (\Throwable $e) {
            logger()->warning('worker_queue_dispatch_failed', ['error' => mb_substr($e->getMessage(), 0, 300)]);
        }
        if (app()->runningUnitTests() || ! config('services.worker.inline', true)) {
            return;
        }
        app()->terminating(function () {
            try {
                $lock = Cache::lock('store-work', 180);
                if (! $lock->get()) {
                    return;
                }
                try {
                    (new Worker)->runBurst(20);
                    Cache::put('worker:last_run', now()->toIso8601String());
                } finally {
                    $lock->release();
                }
            } catch (\Throwable $e) {
                logger()->warning('inline_worker_failed', ['error' => mb_substr($e->getMessage(), 0, 300)]);
            }
        });
    }

    public function verifyMeta(Request $r)
    {
        $verify = config('services.meta.verify_token');
        abort_unless($verify && $r->query('hub_mode') === 'subscribe' && hash_equals($verify, (string) $r->query('hub_verify_token')), 403);

        return response((string) $r->query('hub_challenge'), 200)->header('Content-Type', 'text/plain');
    }

    public function meta(Request $r)
    {
        $raw = $r->getContent();
        abort_if(strlen($raw) > 1048576, 413);
        $secret = config('services.meta.app_secret');
        $sig = (string) $r->header('X-Hub-Signature-256');
        abort_unless($secret && hash_equals('sha256='.hash_hmac('sha256', $raw, $secret), $sig), 403);

        return $this->record('meta', null, $raw);
    }

    public function platform(Request $r)
    {
        $raw = $r->getContent();
        abort_if(strlen($raw) > 1048576, 413);
        $key = config('services.paystack.platform_key');
        abort_unless($key && Paystack::keyAllowed($key) && Paystack::valid($raw, $r->header('Paystack-Signature'), $r->header('x-paystack-signature'), config('services.paystack.platform_webhook_secret'), $key), 403);

        return $this->record('platform', null, $raw);
    }

    public function media(string $path)
    {
        abort_unless(str_starts_with($path, 'products/') && ! str_contains($path, '..'), 404);
        $disk = Storage::disk('public');
        abort_unless($disk->exists($path), 404);

        return response()->file($disk->path($path), ['Cache-Control' => 'public, max-age=86400', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function grant(string $token): array
    {
        try {
            $encoded = strtr($token, '-_', '+/');
            $encoded .= str_repeat('=', (4 - strlen($encoded) % 4) % 4);
            $grant = json_decode(Crypt::decryptString($encoded), true, flags: JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            abort(404);
        }abort_unless(is_array($grant) && isset($grant['store'],$grant['order'],$grant['product'],$grant['expires']) && is_int($grant['expires']) && $grant['expires'] > time(), 404);

        return $grant;
    }

    private function paidOrder(array $grant): object
    {
        $order = DB::table('store_orders')->where('id', $grant['order'])->where('store_id', $grant['store'])->where('payment_status', 'paid')->first();
        abort_unless($order, 404);

        return $order;
    }

    private function filePath(array $grant, object $order): array
    {
        $item = collect(OrderItems::for($order))->first(fn ($x) => $x['id'] === $grant['product'] && $x['type'] === 'digital');
        $path = $item['file_path'] ?? '';
        abort_unless($path && str_starts_with($path, 'digital/'.$grant['store'].'/') && Storage::disk('local')->exists($path), 404);

        return [$path, basename($path)];
    }

    public function downloadForm(string $token)
    {
        $grant = $this->grant($token);
        $order = $this->paidOrder($grant);
        $this->filePath($grant, $order);

        return view('download', ['token' => $token]);
    }

    public function downloadVerify(Request $r, string $token)
    {
        $grant = $this->grant($token);
        $order = $this->paidOrder($grant);
        [$path,$name] = $this->filePath($grant, $order);
        $v = $r->validate(['contact' => 'required|string|max:190']);
        $input = trim($v['contact']);
        $emailOk = $order->email !== null && $order->email !== '' && hash_equals(strtolower((string) $order->email), strtolower($input));
        $digits = preg_replace('/\D+/', '', $input);
        $phoneOk = strlen($digits) >= 6 && strlen($digits) <= 20 && hash_equals(preg_replace('/\D+/', '', (string) $order->phone), $digits);
        if (! $emailOk && ! $phoneOk) {
            // Count failed contact guesses per token (hashed — tokens are bearer credentials).
            $key = 'download-miss:'.hash('sha256', $token);
            $misses = (int) Cache::get($key, 0);
            if ($misses >= 8) {
                return back()->withErrors(['contact' => 'Too many attempts. Please wait a few minutes and try again.'])->withInput();
            }
            Cache::put($key, $misses + 1, now()->addSeconds(900));

            return back()->withErrors(['contact' => 'That does not match the email or WhatsApp number on this order.'])->withInput();
        }

        return Storage::disk('local')->download($path, $name, ['Content-Type' => 'application/octet-stream', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff', 'Referrer-Policy' => 'no-referrer']);
    }

    public function checkoutReturn(Request $r)
    {
        $ref = mb_substr((string) $r->query('reference', $r->query('trxref', '')), 0, 64);
        $order = $ref !== '' ? DB::table('store_orders')->where('reference', $ref)->first() : null;
        abort_unless($order, 404);
        $order = (new Worker)->refreshOrder($order);
        $store = DB::table('stores')->where('id', $order->store_id)->first();
        abort_unless($store, 404);
        $number = StoreContact::whatsapp($store);
        $text = 'Hello, I have paid for order '.$order->reference.'. Please track my order.';
        $wa = $number !== '' ? 'https://wa.me/'.$number.'?text='.rawurlencode($text) : null;

        return view('checkout-return', ['order' => $order, 'store' => $store, 'paid' => $order->payment_status === 'paid', 'refundDue' => $order->payment_status === 'refund_due', 'wa' => $wa]);
    }
}
