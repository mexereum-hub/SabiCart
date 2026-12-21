<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class Health
{
    // One snapshot of operational signals, shared by /admin/health and the
    // daily platform:digest email. All counts are cheap indexed lookups.
    public static function snapshot(): array
    {
        $pendingWebhook = DB::table('webhook_events')->where('status', 'pending');
        $failedWebhook = DB::table('webhook_events')->where('status', 'failed');
        $pendingMsg = DB::table('outbound_messages')->where('status', 'pending');
        $lastRun = Cache::get('worker:last_run');

        return [
            'generated_at' => now()->toDateTimeString(),
            'worker_last_run' => $lastRun,
            'worker_last_stats' => json_decode((string) (Cache::get('worker:last_stats') ?: 'null'), true),
            'worker_stale' => ! $lastRun || Carbon::parse($lastRun)->lt(now()->subMinutes(10)),
            'webhook_pending' => (clone $pendingWebhook)->count(),
            'webhook_failed' => (clone $failedWebhook)->count(),
            'webhook_failed_24h' => (clone $failedWebhook)->where('updated_at', '>=', now()->subDay())->count(),
            'webhook_oldest_pending' => (clone $pendingWebhook)->min('created_at'),
            'messages_pending' => (clone $pendingMsg)->count(),
            'messages_failed' => DB::table('outbound_messages')->where('status', 'failed')->count(),
            'messages_expired_24h' => DB::table('outbound_messages')->where('status', 'expired')->where('updated_at', '>=', now()->subDay())->count(),
            'messages_oldest_pending' => (clone $pendingMsg)->min('created_at'),
            'checkouts_pending' => DB::table('billing_attempts')->where('status', 'pending')->count(),
            'orders_pending' => DB::table('store_orders')->where('payment_status', 'pending')->count(),
            'orders_stale' => DB::table('store_orders')->where('payment_status', 'pending')->where('created_at', '<', now()->subDay())->count(),
            'orders_unverified' => DB::table('store_orders')->where('payment_status', 'pending')->whereNull('last_verify_at')->count(),
            'orders_oldest_unchecked' => DB::table('store_orders')->where('payment_status', 'pending')->whereNull('last_verify_at')->min('created_at'),
            'orders_verify_errors' => DB::table('store_orders')->where('payment_status', 'pending')->where('last_verify_status', 'error')->count(),
            'orders_checkout_exhausted' => DB::table('store_orders')->where('payment_status', 'pending')->whereNull('checkout_url')->where('checkout_attempts', '>=', 5)->count(),
            'orders_refund_due' => DB::table('store_orders')->where('payment_status', 'refund_due')->count(),
            'settlements_outstanding_count' => DB::table('store_orders')->where('payment_status', 'paid')->whereNull('settlement_id')->count(),
            'settlements_oldest_outstanding' => DB::table('store_orders')->where('payment_status', 'paid')->whereNull('settlement_id')->min('created_at'),
            'subs_expiring_7d' => DB::table('subscriptions')->where('status', 'active')->where('paid_until', '>', now())->where('paid_until', '<=', now()->addDays(7))->count(),
            'stores_active' => DB::table('stores')->where('status', 'active')->count(),
            'stores_suspended' => DB::table('stores')->where('status', 'suspended')->count(),
            'stores_pending' => DB::table('stores')->where('status', 'pending')->count(),
            'verifications_pending' => DB::table('stores')->where('verification_status', 'pending')->count(),
            'verifications_failed' => DB::table('stores')->where('verification_status', 'failed')->count(),
        ];
    }

    // Human-readable issue lines for the digest; empty array = all clear.
    public static function issues(array $h): array
    {
        $out = [];
        if ($h['worker_stale']) {
            $out[] = 'Worker heartbeat is stale (last run '.($h['worker_last_run'] ?: 'never recorded').') — check the scheduler/cron.';
        }
        if ($h['webhook_failed']) {
            $out[] = $h['webhook_failed'].' failed webhook event(s) total, '.$h['webhook_failed_24h'].' in the last 24h — see /admin.';
        }
        if ($h['webhook_pending'] && $h['webhook_oldest_pending'] && Carbon::parse($h['webhook_oldest_pending'])->lt(now()->subMinutes(30))) {
            $out[] = $h['webhook_pending'].' webhook event(s) pending, oldest from '.$h['webhook_oldest_pending'].' — the worker may be stuck.';
        }
        if ($h['messages_failed']) {
            $out[] = $h['messages_failed'].' WhatsApp message(s) failed permanently — see /admin.';
        }
        if ($h['checkouts_pending']) {
            $out[] = $h['checkouts_pending'].' subscription checkout(s) awaiting reconciliation.';
        }
        if ($h['orders_stale']) {
            $out[] = $h['orders_stale'].' pending order(s) older than 24h — likely abandoned checkouts; cancel them to release stock.';
        }
        if (($h['orders_unverified'] ?? 0) && $h['orders_oldest_unchecked'] && Carbon::parse($h['orders_oldest_unchecked'])->lt(now()->subHours(2))) {
            $out[] = $h['orders_unverified'].' pending order(s) never verified against Paystack, oldest from '.$h['orders_oldest_unchecked'].' — reconciliation may be starved or Paystack unreachable.';
        }
        if (($h['orders_verify_errors'] ?? 0) > 5) {
            $out[] = $h['orders_verify_errors'].' pending order(s) hit Paystack verification errors — check API key/connectivity.';
        }
        if (($h['orders_checkout_exhausted'] ?? 0) > 0) {
            $out[] = $h['orders_checkout_exhausted'].' pending order(s) exhausted Paystack checkout initialization — open the order and use Retry checkout or cancel it.';
        }
        if (($h['orders_refund_due'] ?? 0) > 0) {
            $out[] = $h['orders_refund_due'].' order(s) in refund_due — late payments awaiting a fulfill-or-refund decision in /admin/orders.';
        }
        if (($h['settlements_outstanding_count'] ?? 0) > 0 && ($h['settlements_oldest_outstanding'] ?? null) && Carbon::parse($h['settlements_oldest_outstanding'])->lt(now()->subDays(7))) {
            $out[] = $h['settlements_outstanding_count'].' paid order(s) remain unsettled, oldest from '.$h['settlements_oldest_outstanding'].' — record a settlement in /admin/settlements.';
        }
        if ($h['messages_expired_24h']) {
            $out[] = $h['messages_expired_24h'].' outbound message(s) expired in the last 24h (customer outside the messaging window).';
        }
        if ($h['subs_expiring_7d']) {
            $out[] = $h['subs_expiring_7d'].' subscription(s) expire within 7 days — renewal reminders already go out automatically.';
        }
        if ($h['verifications_pending'] ?? 0) {
            $out[] = $h['verifications_pending'].' store verification(s) pending manual review — see /admin/stores.';
        }

        return $out;
    }
}
