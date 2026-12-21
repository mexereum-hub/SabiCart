<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

// Canonical order state machine. Every payment_status transition in the app
// goes through here so the allowed edges and their side effects (stock,
// coupon usage, ad-reward credit) are defined once instead of being
// re-implemented — and occasionally forgotten — at each call site.
class OrderTransitions
{
    // Allowed payment_status edges. Anything not listed is rejected.
    private const MAP = [
        'pending' => ['paid', 'cancelled'],
        'paid' => ['disputed', 'refunded'],
        'disputed' => ['paid', 'refunded'],
        'refund_due' => ['paid', 'refunded'],
        'cancelled' => ['refund_due'],
        'refunded' => [],
    ];

    public static function allowed(string $from, string $to): bool
    {
        return in_array($to, self::MAP[$from] ?? [], true);
    }

    // States from which an order may be marked refunded (locally or by a
    // verified provider refund/dispute resolution).
    public static function refundable(string $status): bool
    {
        return in_array($status, ['paid', 'disputed', 'refund_due'], true);
    }

    // Fulfillment is only meaningful once payment is verified.
    public static function fulfillable(object $order): bool
    {
        return ($order->payment_status ?? '') === 'paid';
    }

    // When an unpaid order's stock reservation expires: pending orders are
    // auto-cancelled by the worker after services.worker.cancel_after_hours.
    public static function reservationExpiry(object $order): ?Carbon
    {
        if (($order->payment_status ?? '') !== 'pending' || empty($order->created_at)) {
            return null;
        }
        $hours = max(1, (int) config('services.worker.cancel_after_hours', 25));

        return Carbon::parse($order->created_at)->addHours($hours);
    }

    // ---- side effects -------------------------------------------------

    // Return physical stock for every item line. Used by cancellation only —
    // refunds deliberately do NOT restock (the goods may be gone).
    public static function restock(object $order): int
    {
        $released = 0;
        foreach (OrderItems::for($order) as $item) {
            if (($item['type'] ?? '') === 'physical' && (int) ($item['id'] ?? 0) > 0) {
                $released += DB::table('products')->where('store_id', $order->store_id)->where('id', $item['id'])->increment('stock', max(1, (int) ($item['quantity'] ?? 1)));
            }
        }

        return $released;
    }

    // Give back one coupon use. Never drives used_count below zero.
    public static function releaseCoupon(object $order): void
    {
        if (! empty($order->coupon_code)) {
            DB::table('coupons')->where('store_id', $order->store_id)->where('code', $order->coupon_code)->where('used_count', '>', 0)->decrement('used_count');
        }
    }

    // Return ad-reward shipping credit to the shopper's balance.
    public static function releaseCredit(object $order): void
    {
        Ad::releaseOrderCredit($order);
    }

    // Terminal money-back transition: paid|disputed|refund_due → refunded,
    // releasing coupon usage and ad credit. Returns true when applied.
    public static function refund(object $order, ?int $actorId = null, string $via = 'manual'): bool
    {
        return DB::transaction(function () use ($order, $actorId, $via) {
            $cur = DB::table('store_orders')->where('id', $order->id)->lockForUpdate()->first();
            if (! $cur || ! self::allowed($cur->payment_status, 'refunded')) {
                return false;
            }
            DB::table('store_orders')->where('id', $cur->id)->update(['payment_status' => 'refunded', 'updated_at' => now()]);
            self::releaseCoupon($cur);
            self::releaseCredit($cur);
            DB::table('audit_logs')->insert([
                'actor_id' => $actorId,
                'store_id' => $cur->store_id,
                'action' => 'order.refunded_'.$via,
                'target' => (string) $cur->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return true;
        });
    }
}
