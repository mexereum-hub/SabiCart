<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

// Merchant-initiated withdrawals. Eligible orders are paid orders past the
// clearing window that are neither settled nor reserved by an open request.
// A request snapshots those orders, deducts the flat transfer fee and holds
// them until an operator records the bank transfer (creating a settlement
// batch) or rejects the request, which releases the orders back.
class Withdrawal
{
    public static function clearingHours(): int
    {
        return (int) config('payouts.clearing_hours', 36);
    }

    public static function feeFor(string $currency): int
    {
        return (int) (config('payouts.fee_kobo.'.$currency) ?? config('payouts.fee_kobo.NGN', 12000));
    }

    public static function minFor(string $currency): int
    {
        return (int) (config('payouts.min_kobo.'.$currency) ?? config('payouts.min_kobo.NGN', 100000));
    }

    // Paid orders a withdrawal could cover right now: past the clearing
    // window, unsettled and not reserved by an open request.
    private static function eligibleQuery(object $store)
    {
        $cutoff = now()->subHours(self::clearingHours());

        return DB::table('store_orders')
            ->where('store_id', $store->id)
            ->where('payment_status', 'paid')
            ->whereNull('settlement_id')
            ->whereNull('withdrawal_request_id')
            ->whereRaw('COALESCE(paid_at, updated_at) <= ?', [$cutoff]);
    }

    // Summary of withdrawable funds plus amounts still inside the window.
    public static function eligible(object $store): array
    {
        $row = self::eligibleQuery($store)
            ->selectRaw('count(*) as n, coalesce(sum(amount),0) as gross, coalesce(sum(commission_amount),0) as commission')
            ->first();
        $clearing = DB::table('store_orders')
            ->where('store_id', $store->id)
            ->where('payment_status', 'paid')
            ->whereNull('settlement_id')
            ->whereNull('withdrawal_request_id')
            ->whereRaw('COALESCE(paid_at, updated_at) > ?', [now()->subHours(self::clearingHours())])
            ->selectRaw('count(*) as n, coalesce(sum(amount),0) - coalesce(sum(commission_amount),0) as net')
            ->first();

        return [
            'count' => (int) ($row->n ?? 0),
            'gross' => (int) ($row->gross ?? 0),
            'commission' => (int) ($row->commission ?? 0),
            'net' => (int) ($row->gross ?? 0) - (int) ($row->commission ?? 0),
            'clearing_count' => (int) ($clearing->n ?? 0),
            'clearing_net' => (int) ($clearing->net ?? 0),
            'fee' => self::feeFor($store->currency),
            'min' => self::minFor($store->currency),
        ];
    }

    public static function openRequest(object $store): ?object
    {
        return DB::table('withdrawal_requests')->where('store_id', $store->id)->where('status', 'pending')->orderByDesc('id')->first();
    }

    public static function history(object $store, int $limit = 10)
    {
        return DB::table('withdrawal_requests')->where('store_id', $store->id)->orderByDesc('id')->limit($limit)->get();
    }

    // Creates a pending request and reserves its orders. Returns the request
    // row, or throws RuntimeException with a merchant-readable reason.
    public static function request(object $store, object $user): object
    {
        return DB::transaction(function () use ($store, $user) {
            DB::table('stores')->where('id', $store->id)->lockForUpdate()->first();
            if (self::openRequest($store)) {
                throw new RuntimeException('You already have a payout request in progress.');
            }
            $orders = self::eligibleQuery($store)->lockForUpdate()->get(['id', 'amount', 'commission_amount']);
            if ($orders->isEmpty()) {
                throw new RuntimeException('No funds are withdrawable yet — paid orders become available '.self::clearingHours().' hours after payment.');
            }
            $gross = (int) $orders->sum('amount');
            $commission = (int) $orders->sum('commission_amount');
            $net = $gross - $commission;
            $fee = self::feeFor($store->currency);
            $payable = $net - $fee;
            if ($payable <= 0) {
                throw new RuntimeException('Your withdrawable balance does not cover the transfer fee.');
            }
            if ($payable < self::minFor($store->currency)) {
                throw new RuntimeException('The amount after the transfer fee is below the minimum payout of '.Money::format(self::minFor($store->currency), $store->currency).'.');
            }
            $id = DB::table('withdrawal_requests')->insertGetId([
                'store_id' => $store->id,
                'user_id' => $user->id,
                'status' => 'pending',
                'order_count' => $orders->count(),
                'gross_kobo' => $gross,
                'commission_kobo' => $commission,
                'fee_kobo' => $fee,
                'net_kobo' => $payable,
                'currency' => $store->currency,
                'order_ids' => json_encode($orders->pluck('id')->all(), JSON_THROW_ON_ERROR),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('store_orders')->whereIn('id', $orders->pluck('id'))->update(['withdrawal_request_id' => $id, 'updated_at' => now()]);

            return DB::table('withdrawal_requests')->where('id', $id)->first();
        });
    }

    // Merchant cancels their own pending request; orders are released.
    public static function cancel(object $request): void
    {
        DB::transaction(function () use ($request) {
            $cur = DB::table('withdrawal_requests')->where('id', $request->id)->lockForUpdate()->first();
            if (! $cur || $cur->status !== 'pending') {
                throw new RuntimeException('Only a pending request can be cancelled.');
            }
            DB::table('store_orders')->where('withdrawal_request_id', $cur->id)->update(['withdrawal_request_id' => null, 'updated_at' => now()]);
            DB::table('withdrawal_requests')->where('id', $cur->id)->update(['status' => 'cancelled', 'processed_at' => now(), 'updated_at' => now()]);
        });
    }

    // Operator records the bank transfer: creates a settlement batch covering
    // exactly the request's orders and marks the request paid. Every covered
    // order must still be paid and unsettled — otherwise the request is
    // rejected so the merchant re-requests against fresh balances.
    public static function pay(object $request, int $actorId, string $externalReference, ?string $note = null): object
    {
        $externalReference = trim($externalReference);
        if ($externalReference === '') {
            throw new RuntimeException('An external transfer reference is required to mark a withdrawal paid.');
        }

        return DB::transaction(function () use ($request, $actorId, $externalReference, $note) {
            $cur = DB::table('withdrawal_requests')->where('id', $request->id)->lockForUpdate()->first();
            if (! $cur || $cur->status !== 'pending') {
                throw new RuntimeException('This request is no longer pending.');
            }
            $store = DB::table('stores')->where('id', $cur->store_id)->first() ?? throw new RuntimeException('Store not found.');
            $orderIds = json_decode((string) $cur->order_ids, true) ?: [];
            $orders = DB::table('store_orders')->whereIn('id', $orderIds)->lockForUpdate()->get(['id', 'payment_status', 'settlement_id']);
            $changed = $orders->filter(fn ($o) => $o->payment_status !== 'paid' || $o->settlement_id !== null)->count();
            if ($changed > 0 || $orders->count() !== count($orderIds)) {
                throw new RuntimeException($changed.' covered order(s) changed payment status — reject this request so the merchant can re-request against current balances.');
            }
            $gross = (int) $cur->gross_kobo;
            $commission = (int) $cur->commission_kobo;
            $settlementNote = trim('Withdrawal request #'.$cur->id.($note !== null && trim($note) !== '' ? ' — '.trim($note) : '').' · transfer fee '.Money::format((int) $cur->fee_kobo, $cur->currency).' deducted');
            $sid = DB::table('settlements')->insertGetId([
                'store_id' => $store->id,
                'reference' => 'set'.Str::lower(Str::random(30)),
                'kind' => 'payout',
                'external_reference' => mb_substr($externalReference, 0, 120),
                'currency' => $cur->currency,
                'gross_kobo' => $gross,
                'commission_kobo' => $commission,
                'net_kobo' => (int) $cur->net_kobo,
                'order_count' => $cur->order_count,
                'note' => mb_substr($settlementNote, 0, 1000),
                'settled_by' => $actorId,
                'settled_at' => now(),
                'status' => 'settled',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('store_orders')->whereIn('id', $orderIds)->update(['settlement_id' => $sid, 'updated_at' => now()]);
            DB::table('withdrawal_requests')->where('id', $cur->id)->update(['status' => 'paid', 'settlement_id' => $sid, 'external_reference' => mb_substr($externalReference, 0, 120), 'note' => $note !== null ? mb_substr(trim($note), 0, 1000) : $cur->note, 'processed_by' => $actorId, 'processed_at' => now(), 'updated_at' => now()]);

            return DB::table('settlements')->where('id', $sid)->first();
        });
    }

    // Operator rejects a pending request; its orders return to outstanding.
    public static function reject(object $request, int $actorId, string $reason): void
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new RuntimeException('A rejection reason is required.');
        }
        DB::transaction(function () use ($request, $actorId, $reason) {
            $cur = DB::table('withdrawal_requests')->where('id', $request->id)->lockForUpdate()->first();
            if (! $cur || $cur->status !== 'pending') {
                throw new RuntimeException('This request is no longer pending.');
            }
            DB::table('store_orders')->where('withdrawal_request_id', $cur->id)->update(['withdrawal_request_id' => null, 'updated_at' => now()]);
            DB::table('withdrawal_requests')->where('id', $cur->id)->update(['status' => 'rejected', 'rejection_reason' => mb_substr($reason, 0, 1000), 'processed_by' => $actorId, 'processed_at' => now(), 'updated_at' => now()]);
        });
    }

    public static function adminQueue()
    {
        return DB::table('withdrawal_requests')
            ->join('stores', 'stores.id', '=', 'withdrawal_requests.store_id')
            ->leftJoin('users', 'users.id', '=', 'withdrawal_requests.user_id')
            ->orderByRaw("case when withdrawal_requests.status = 'pending' then 0 else 1 end")
            ->orderByDesc('withdrawal_requests.id')
            ->select('withdrawal_requests.*', 'stores.name as store_name', 'users.name as requester')
            ->limit(50)
            ->get();
    }
}
