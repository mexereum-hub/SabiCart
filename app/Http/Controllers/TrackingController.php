<?php

namespace App\Http\Controllers;

use App\Services\OrderItems;
use App\Services\StoreContact;
use App\Services\Worker;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

// Public order lookup for shoppers. Orders are addressed by an unguessable reference
// (ord + 30 random characters), so no login is needed and nothing is enumerable.
// Well-formed references that miss are counted per reference: after enough misses
// the reference is refused for a while, slowing anyone probing specific numbers.
class TrackingController extends Controller
{
    private const MISS_LIMIT = 8;

    private const MISS_WINDOW = 900; // seconds

    public function show(Request $r)
    {
        $input = mb_substr(trim((string) $r->query('reference', '')), 0, 120);
        $order = null;
        $store = null;
        $items = [];
        $note = null;
        $wa = null;
        if ($input !== '') {
            $ref = preg_match('/ord[a-z0-9]{30}/i', $input, $m) ? mb_strtolower($m[0]) : null;
            if ($ref === null) {
                $note = 'That does not look like an order number. It starts with ORD and is 33 characters long.';
            } else {
                $key = 'track-miss:'.$ref;
                $misses = (int) Cache::get($key, 0);
                if ($misses >= self::MISS_LIMIT) {
                    $note = 'Too many attempts for this order number. Please wait a few minutes and try again, or message the store on WhatsApp.';
                } else {
                    $order = DB::table('store_orders')->where('reference', $ref)->first();
                    if (! $order) {
                        Cache::put($key, $misses + 1, now()->addSeconds(self::MISS_WINDOW));
                        $note = 'We could not find that order. Check the number on your payment receipt and try again.';
                    }
                }
            }
        }
        if ($order) {
            $order = (new Worker)->refreshOrder($order);
            $store = DB::table('stores')->where('id', $order->store_id)->first();
            if (! $store) {
                $order = null;
                $note = 'We could not find that order.';
            } else {
                $items = OrderItems::for($order);
                $number = StoreContact::whatsapp($store);
                if ($number !== '') {
                    $wa = 'https://wa.me/'.$number.'?text='.rawurlencode('Hello, I would like an update on order '.$order->reference.'.');
                }
            }
        }

        return view('track', ['reference' => $input, 'order' => $order, 'store' => $store, 'items' => $items, 'wa' => $wa, 'note' => $note]);
    }

    // Delivery proof photo — addressed by the same unguessable order reference as /track.
    public function proof(string $reference)
    {
        abort_unless(preg_match('/^ord[a-z0-9]{30}$/i', $reference), 404);
        $o = DB::table('store_orders')->where('reference', mb_strtolower($reference))->first();
        abort_unless($o && $o->payment_status === 'paid' && $o->proof_path, 404);
        abort_unless(Storage::disk('local')->exists($o->proof_path), 404);

        return Storage::disk('local')->response($o->proof_path, null, ['Cache-Control' => 'private, no-store']);
    }
}
