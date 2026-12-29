<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

// Offline merchant settlements. Customer payments are collected by the
// platform (Paystack); the merchant's net earnings are paid out of band.
// A payout batch snapshots every outstanding paid order for a store,
// records the external transfer receipt and operator, and links the orders
// so outstanding vs settled balances stay auditable. Adjustments are signed
// entries for refunds/disputes discovered after a payout; voiding a batch
// releases its orders back to outstanding.
class Settlement
{
    // Paid orders not yet covered by a settlement batch.
    public static function outstanding(object $store): array
    {
        $row = DB::table('store_orders')
            ->where('store_id', $store->id)
            ->where('payment_status', 'paid')
            ->whereNull('settlement_id')
            ->whereNull('withdrawal_request_id')
            ->selectRaw('count(*) as n, coalesce(sum(amount),0) as gross, coalesce(sum(commission_amount),0) as commission')
            ->first();

        return [
            'count' => (int) ($row->n ?? 0),
            'gross' => (int) ($row->gross ?? 0),
            'commission' => (int) ($row->commission ?? 0),
            'net' => (int) ($row->gross ?? 0) - (int) ($row->commission ?? 0),
        ];
    }

    // Net amount already paid out (or clawed back) to this store.
    public static function settledNet(int $storeId): int
    {
        return (int) DB::table('settlements')
            ->where('store_id', $storeId)
            ->where('status', 'settled')
            ->sum('net_kobo');
    }

    // Per-store outstanding summary for admin listings.
    public static function outstandingForStores(): Collection
    {
        return DB::table('store_orders')
            ->join('stores', 'stores.id', '=', 'store_orders.store_id')
            ->where('store_orders.payment_status', 'paid')
            ->whereNull('store_orders.settlement_id')
            ->whereNull('store_orders.withdrawal_request_id')
            ->select('store_orders.store_id', 'stores.name as store_name', 'stores.currency',
                DB::raw('count(*) as order_count'),
                DB::raw('coalesce(sum(store_orders.amount),0) as gross'),
                DB::raw('coalesce(sum(store_orders.commission_amount),0) as commission'))
            ->groupBy('store_orders.store_id', 'stores.name', 'stores.currency')
            ->get()
            ->map(function ($r) {
                $r->net = (int) $r->gross - (int) $r->commission;

                return $r;
            });
    }

    // Settle every outstanding paid order for a store into one batch. The
    // external reference is the offline transfer receipt — required, since a
    // batch without a reconciled receipt is not a settlement.
    public static function createPayout(object $store, int $actorId, string $externalReference, ?string $note = null): object
    {
        $externalReference = trim($externalReference);
        if ($externalReference === '') {
            throw new RuntimeException('An external transfer reference is required to record a settlement.');
        }

        return DB::transaction(function () use ($store, $actorId, $externalReference, $note) {
            $orders = DB::table('store_orders')
                ->where('store_id', $store->id)
                ->where('payment_status', 'paid')
                ->whereNull('settlement_id')
                ->whereNull('withdrawal_request_id')
                ->lockForUpdate()
                ->get(['id', 'amount', 'commission_amount']);

            if ($orders->isEmpty()) {
                throw new RuntimeException('This store has no outstanding paid orders to settle.');
            }

            $gross = (int) $orders->sum('amount');
            $commission = (int) $orders->sum('commission_amount');
            $net = $gross - $commission;

            $id = DB::table('settlements')->insertGetId([
                'store_id' => $store->id,
                'reference' => 'set'.Str::lower(Str::random(30)),
                'kind' => 'payout',
                'external_reference' => mb_substr($externalReference, 0, 120),
                'currency' => $store->currency,
                'gross_kobo' => $gross,
                'commission_kobo' => $commission,
                'net_kobo' => $net,
                'order_count' => $orders->count(),
                'note' => $note !== null ? mb_substr(trim($note), 0, 1000) : null,
                'settled_by' => $actorId,
                'settled_at' => now(),
                'status' => 'settled',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('store_orders')->whereIn('id', $orders->pluck('id'))
                ->update(['settlement_id' => $id, 'updated_at' => now()]);

            return DB::table('settlements')->where('id', $id)->first();
        });
    }

    // Signed adjustment for refunds/disputes discovered after payout.
    // Negative net_kobo reduces what the merchant is owed; positive restores it.
    public static function createAdjustment(object $store, int $actorId, int $netKobo, string $externalReference, ?string $note = null): object
    {
        $externalReference = trim($externalReference);
        if ($externalReference === '') {
            throw new RuntimeException('An external reference is required for an adjustment.');
        }
        if ($netKobo === 0) {
            throw new RuntimeException('Adjustment amount cannot be zero.');
        }

        $id = DB::table('settlements')->insertGetId([
            'store_id' => $store->id,
            'reference' => 'adj'.Str::lower(Str::random(30)),
            'kind' => 'adjustment',
            'external_reference' => mb_substr($externalReference, 0, 120),
            'currency' => $store->currency,
            'gross_kobo' => 0,
            'commission_kobo' => 0,
            'net_kobo' => $netKobo,
            'order_count' => 0,
            'note' => $note !== null ? mb_substr(trim($note), 0, 1000) : null,
            'settled_by' => $actorId,
            'settled_at' => now(),
            'status' => 'settled',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table('settlements')->where('id', $id)->first();
    }

    // Reverse a batch: orders return to outstanding. Only allowed while no
    // covered order has since changed payment state.
    public static function void(int $settlementId, int $actorId): void
    {
        DB::transaction(function () use ($settlementId) {
            $s = DB::table('settlements')->where('id', $settlementId)->lockForUpdate()->first();
            if (! $s || $s->status !== 'settled' || $s->kind !== 'payout') {
                throw new RuntimeException('Only settled payout batches can be voided.');
            }
            $changed = DB::table('store_orders')->where('settlement_id', $settlementId)
                ->where('payment_status', '!=', 'paid')->count();
            if ($changed > 0) {
                throw new RuntimeException($changed.' order(s) in this batch changed payment status — record an adjustment instead of voiding.');
            }
            DB::table('store_orders')->where('settlement_id', $settlementId)->update(['settlement_id' => null, 'updated_at' => now()]);
            DB::table('settlements')->where('id', $settlementId)->update(['status' => 'voided', 'updated_at' => now()]);
        });
    }

    // Paid orders inside a settled batch that were later refunded/disputed —
    // surfaced so the operator can record a matching adjustment.
    public static function postSettlementRefunds(int $settlementId): int
    {
        return DB::table('store_orders')->where('settlement_id', $settlementId)
            ->whereIn('payment_status', ['refunded', 'disputed'])->count();
    }
}
