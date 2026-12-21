<?php

namespace App\Http\Controllers;

use App\Services\Ad;
use App\Services\Worker;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

// Merchant advertising platform. Merchants prepay a fee (min ₦2500/week) to
// run ads. Ads appear on other merchants' dashboards and (shopper opt-in) in
// WhatsApp sessions. Shoppers earn a % of the ad fee as shipping credit after
// viewing 20+ seconds and completing a paid session.
class AdController extends Controller
{
    private function admin(Request $r): void
    {
        abort_unless($r->user()?->enabled && $r->user()->role === 'superadmin', 403);
    }

    private function merchant(Request $r): object
    {
        abort_unless($r->user()?->enabled && $r->user()->role === 'merchant' && $r->user()->store_id, 403);

        return DB::table('stores')->where('id', $r->user()->store_id)->first() ?? abort(403);
    }

    private function audit(Request $r, string $action, ?int $store = null, ?string $target = null): void
    {
        DB::table('audit_logs')->insert([
            'actor_id' => $r->user()->id, 'store_id' => $store, 'action' => $action,
            'target' => $target, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    // Merchant ad dashboard: list own ads and create new ones.
    public function index(Request $r)
    {
        $s = $this->merchant($r);
        $ads = DB::table('ads')->where('merchant_id', $r->user()->id)->orderByDesc('id')->get();

        return view('merchant.ads', [
            'store' => $s,
            'ads' => $ads,
            'adsEnabled' => (bool) ($s->ads_enabled ?? false),
            'minFee' => Ad::formatNaira(Ad::MIN_FEE_KOBO),
        ]);
    }

    // Create a new ad campaign (draft, pending admin approval).
    public function create(Request $r)
    {
        $s = $this->merchant($r);
        $v = $r->validate([
            'title' => 'required|string|max:120',
            'body' => 'nullable|string|max:500',
            'destination_url' => 'required|url|max:500',
            'image_url' => 'nullable|url|max:500',
            'fee_kobo' => 'required|integer|min:'.Ad::MIN_FEE_KOBO,
            'duration_days' => 'nullable|integer|min:1|max:365',
            'reward_percent' => 'nullable|integer|min:1|max:100',
        ]);

        try {
            $result = Ad::create($v, $r->user()->id);
        } catch (RuntimeException $e) {
            return back()->withErrors(['ad' => $e->getMessage()])->withInput();
        }

        $this->audit($r, 'ad.created', $s->id, (string) $result['id']);

        return back()->with('message', 'Ad campaign created as draft (₦'.number_format($result['fee_kobo'] / 100, 2).'). Pay the prepaid fee to submit it for platform review.');
    }

    // Start (or resume) Paystack checkout for the campaign fee.
    public function pay(Request $r, int $id)
    {
        $this->merchant($r);
        try {
            $url = Ad::pay($id, $r->user()->id, (string) $r->user()->email);
        } catch (RuntimeException $e) {
            return back()->withErrors(['ad' => $e->getMessage()]);
        } catch (\Throwable $e) {
            if ($e instanceof HttpExceptionInterface) {
                throw $e;
            }
            logger()->warning('ad_checkout_initialization_failed', ['ad_id' => $id, 'error' => get_class($e), 'detail' => mb_substr($e->getMessage(), 0, 300)]);

            return back()->withErrors(['ad' => 'Checkout could not be started. Please try again or contact the platform administrator.']);
        }

        return redirect()->away($url);
    }

    // Paystack return URL. Verification runs through the same platform event
    // path as the real webhook, so amount/currency/reference are checked
    // server-side before the campaign is marked paid.
    public function payCallback(Request $r)
    {
        $u = $r->user();
        abort_unless($u->enabled && $u->role === 'merchant' && $u->store_id, 403);
        $ref = (string) $r->query('reference', $r->query('trxref', ''));
        if ($ref && DB::table('ads')->where('merchant_id', $u->id)->where('payment_reference', $ref)->exists()) {
            try {
                (new Worker)->event((object) ['kind' => 'platform', 'payload' => json_encode(['event' => 'charge.success', 'data' => ['reference' => $ref]], JSON_THROW_ON_ERROR)]);
            } catch (\Throwable $e) {
                logger()->warning('ad_payment_callback_verification_failed', ['reference' => $ref, 'error' => get_class($e), 'detail' => mb_substr($e->getMessage(), 0, 300)]);
            }
        }

        return redirect('/merchant/ads')->with('message', 'Payment received — your campaign will be submitted for review once Paystack confirms the charge.');
    }

    // Admin: record a manually verified payment (bank transfer, etc).
    public function markPaid(Request $r, int $id)
    {
        $this->admin($r);
        $v = $r->validate(['receipt' => 'required|string|max:120']);
        Ad::markPaidManual($id, $v['receipt']);
        $this->audit($r, 'ad.marked_paid', null, (string) $id.':'.$v['receipt']);

        return back()->with('message', 'Manual payment recorded — the campaign can now be approved.');
    }

    // Pause / resume own campaign.
    public function toggle(Request $r, int $id)
    {
        $s = $this->merchant($r);
        $pause = $r->boolean('pause');
        Ad::toggle($id, $r->user()->id, $pause);
        $this->audit($r, 'ad.toggle', $s->id, (string) $id.':'.($pause ? 'paused' : 'resumed'));

        return back()->with('message', 'Ad campaign '.($pause ? 'paused' : 'resumed').'.');
    }

    // Admin: list all ads for moderation.
    public function adminIndex(Request $r)
    {
        $this->admin($r);
        $ads = DB::table('ads')->join('users', 'ads.merchant_id', '=', 'users.id')
            ->select('ads.*', 'users.name as merchant_name', 'users.email as merchant_email')
            ->orderByDesc('ads.id')->get();

        return view('admin.ads', ['ads' => $ads]);
    }

    // Admin: approve an ad.
    public function approve(Request $r, int $id)
    {
        $this->admin($r);
        try {
            Ad::moderate($id, 'approve');
        } catch (RuntimeException $e) {
            return back()->withErrors(['ad' => $e->getMessage()]);
        }
        $this->audit($r, 'ad.approved', null, (string) $id);

        return back()->with('message', 'Ad approved and is now live.');
    }

    // Admin: reject an ad.
    public function reject(Request $r, int $id)
    {
        $this->admin($r);
        $v = $r->validate(['reason' => 'nullable|string|max:255']);
        Ad::moderate($id, 'reject', $v['reason']);
        $this->audit($r, 'ad.rejected', null, (string) $id.':'.($v['reason'] ?? ''));

        return back()->with('message', 'Ad rejected.');
    }

    // Shopper opt-in / opt-out of ads.
    public function shopperOptIn(Request $r)
    {
        $v = $r->validate([
            'opted_in' => 'required|boolean',
            'store_id' => 'nullable|integer',
        ]);

        Ad::setOptIn($r->user()->id, $v['store_id'] ?? null, $v['opted_in']);
        $this->audit($r, 'ad.shopper_optin', null, (string) ($v['opted_in'] ? 1 : 0));

        return back()->with('message', $v['opted_in'] ? 'You are now opted in to sponsored offers.' : 'You have opted out of sponsored offers.');
    }

    // Record a click on an ad. dwell_seconds measured client-side.
    public function recordClick(Request $r)
    {
        $v = $r->validate([
            'ad_id' => 'required|integer|exists:ads,id',
            'dwell_seconds' => 'required|integer|min:0',
        ]);

        $result = Ad::recordClick($v['ad_id'], $r->user()->id, $v['dwell_seconds']);

        return response()->json([
            'qualified' => $result['qualified'],
            'reward_kobo' => $result['reward_kobo'],
            'message' => $result['message'],
        ]);
    }

    // Credit pending rewards to shopper's balance after they complete a paid
    // shopping session (order created + paid).
    public function creditReward(Request $r)
    {
        $v = $r->validate([
            'order_id' => 'required|integer|exists:store_orders,id',
        ]);

        $order = DB::table('store_orders')->where('id', $v['order_id'])->where('phone', $r->user()->phone ?? $r->user()->email)->first();
        abort_unless($order, 403);
        abort_unless($order->payment_status === 'paid', 403);

        $credited = Ad::creditRewardsForSession($r->user()->id);

        return response()->json([
            'credited_kobo' => $credited,
            'message' => $credited > 0 ? 'Ad rewards credited to your shipping balance.' : 'No pending ad rewards.',
        ]);
    }
}
