<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

// Safe cancellation of unpaid orders: status change, stock release, coupon
// release and audit entry happen atomically and only once.
class OrderCancel
{
    // Cancels a pending order. Returns the number of physical stock lines
    // released, or null when the order was not pending (nothing changed).
    public static function pending(object $order, ?int $actorId = null, ?string $reason = null): ?int
    {
        return DB::transaction(function () use ($order, $actorId, $reason) {
            $cur = DB::table('store_orders')->where('id', $order->id)->lockForUpdate()->first();
            if (! $cur || $cur->payment_status !== 'pending') {
                return null;
            }
            DB::table('store_orders')->where('id', $cur->id)->update(['payment_status' => 'cancelled', 'updated_at' => now()]);
            $released = 0;
            foreach (OrderItems::for($cur) as $item) {
                if (($item['type'] ?? '') === 'physical' && (int) ($item['id'] ?? 0) > 0) {
                    $released += DB::table('products')->where('store_id', $cur->store_id)->where('id', $item['id'])->increment('stock', max(1, (int) ($item['quantity'] ?? 1)));
                }
            }
            if ($cur->coupon_code) {
                DB::table('coupons')->where('store_id', $cur->store_id)->where('code', $cur->coupon_code)->where('used_count', '>', 0)->decrement('used_count');
            }
            // Return any ad-reward shipping credit to the shopper's balance.
            Ad::releaseOrderCredit($cur);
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
