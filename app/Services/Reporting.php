<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

// Single source of truth for sales reporting definitions, shared by the
// merchant overview/billing screens, the analytics page and the CSV export:
//
//   gross        — sum of paid order totals (what customers were charged,
//                  including delivery, net of discounts and reward credits)
//   discounts    — coupon discounts embedded in those orders
//   delivery     — shipping rates embedded in those orders
//   rewards      — ad-reward shipping credits applied to those orders
//   commission   — SabiCart commission snapshotted on each order
//   net          — gross − commission (what the merchant earns)
//   refunds      — totals of orders that ended refunded (refund time in
//                  period when a period is given)
//   settled      — net already recorded in settlement batches (all-time)
//   outstanding  — net of paid orders not yet in a settlement batch
class Reporting
{
    public static function forStore(object $store, ?int $days = null): array
    {
        $base = DB::table('store_orders')->where('store_id', $store->id);
        $paid = (clone $base)->where('payment_status', 'paid');
        if ($days !== null && $days > 0) {
            $paid->where('created_at', '>=', now()->subDays($days)->startOfDay());
        }
        $row = $paid->selectRaw('count(*) as n, coalesce(sum(amount),0) as gross, coalesce(sum(discount),0) as discounts, coalesce(sum(shipping_rate),0) as delivery, coalesce(sum(shipping_credit_kobo),0) as rewards, coalesce(sum(commission_amount),0) as commission')->first();

        $refundQ = (clone $base)->where('payment_status', 'refunded');
        if ($days !== null && $days > 0) {
            $refundQ->where('updated_at', '>=', now()->subDays($days)->startOfDay());
        }
        $gross = (int) ($row->gross ?? 0);
        $commission = (int) ($row->commission ?? 0);

        return [
            'orders' => (int) ($row->n ?? 0),
            'gross' => $gross,
            'discounts' => (int) ($row->discounts ?? 0),
            'delivery' => (int) ($row->delivery ?? 0),
            'rewards' => (int) ($row->rewards ?? 0),
            'commission' => $commission,
            'net' => $gross - $commission,
            'refunds' => (int) $refundQ->sum('amount'),
            'settled' => Settlement::settledNet($store->id),
            'outstanding' => Settlement::outstanding($store)['net'],
        ];
    }
}
