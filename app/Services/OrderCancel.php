<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

// Safe cancellation of unpaid orders: the pending→cancelled transition plus
// stock release, coupon release and ad-credit return happen atomically and
// only once. Side effects live in OrderTransitions so every transition path
// applies the same rules.
class OrderCancel
{
    // Cancels a pending order. Returns the number of physical stock lines
    // released, or null when the order was not pending (nothing changed).
    public static function pending(object $order, ?int $actorId = null, ?string $reason = null): ?int
    {
        return DB::transaction(function () use ($order, $actorId, $reason) {
            $cur = DB::table('store_orders')->where('id', $order->id)->lockForUpdate()->first();
            if (! $cur || ! OrderTransitions::allowed($cur->payment_status, 'cancelled')) {
                return null;
            }
            DB::table('store_orders')->where('id', $cur->id)->update(['payment_status' => 'cancelled', 'updated_at' => now()]);
            $released = OrderTransitions::restock($cur);
            OrderTransitions::releaseCoupon($cur);
            // Return any ad-reward shipping credit to the shopper's balance.
            OrderTransitions::releaseCredit($cur);
            DB::table('audit_logs')->insert([
                'actor_id' => $actorId,
                'store_id' => $cur->store_id,
                'action' => 'order.cancelled',
                'target' => (string) $cur->id.($reason ? ': '.$reason : ''),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $released;
        });
    }
}
