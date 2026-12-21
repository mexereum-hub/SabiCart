<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

// Merchant advertising platform. Merchants prepay a fee (min ₦2500 / week) to
// run ads. Ads appear on other merchants' dashboards (opt-out per store) and,
// for WhatsApp shoppers who send ADS ON, as occasional sponsored messages in
// the chat. Tapping "View offer" earns the shopper the campaign's fixed NGN
// reward (or a legacy % of the ad fee) as a pending reward; it moves to a
// usable shipping-credit balance when they complete a paid order, and is
// redeemed automatically against the delivery charge of their next NGN-store
// order. Rewards return to the balance if that order is cancelled or
// refunded before fulfillment. Campaign duration starts at admin approval,
// not at draft creation.
//
// No shopper personal data is shared with the advertising merchant — only
// aggregated impression/click metrics are exposed.
class Ad
{
    public const MIN_FEE_KOBO = 250000; // ₦2500.00

    public const DEFAULT_DURATION_DAYS = 7;

    public const DEFAULT_REWARD_PERCENT = 30; // % of ad fee per qualifying view

    public const REQUIRED_DWELL_SECONDS = 20;

    public const SHOPPER_AD_INTERVAL_SECONDS = 1800; // min gap between ads in a shopper's chat

    public static function feeAllowed(int $feeKobo): bool
    {
        return $feeKobo >= self::MIN_FEE_KOBO;
    }

    // Create a draft ad campaign. The fee is prepaid via Paystack (or a
    // recorded manual receipt); the ad goes live only after payment is
    // verified and an admin approves it.
    public static function create(array $data, int $merchantId): array
    {
        $feeKobo = (int) ($data['fee_kobo'] ?? 0);
        if (! self::feeAllowed($feeKobo)) {
            throw new RuntimeException('Minimum ad fee is ₦2,500.00 for one week.');
        }

        $durationDays = (int) ($data['duration_days'] ?? self::DEFAULT_DURATION_DAYS);
        // The run window is NOT scheduled here — payment and admin review can
        // take days. moderate('approve') stamps starts_at/expires_at so the
        // purchased days are the days the ad is actually live.

        // Reward per qualifying "View offer" tap, in kobo. New campaigns use a
        // fixed amount; null falls back to the legacy percent-of-fee rule.
        $perClick = isset($data['reward_per_click_kobo']) ? max(0, (int) $data['reward_per_click_kobo']) : null;
        $rewardPercent = $perClick !== null ? 0 : (int) ($data['reward_percent'] ?? self::DEFAULT_REWARD_PERCENT);
        if ($perClick === null && ($rewardPercent < 1 || $rewardPercent > 100)) {
            throw new RuntimeException('Reward percent must be between 1 and 100.');
        }

        // Reward budget: explicit cap wins, otherwise the whole fee funds
        // rewards for fixed-per-click campaigns (legacy percent campaigns keep
        // the fee×percent budget they were sold with).
        $rewardBudget = isset($data['reward_budget_kobo'])
            ? max(0, (int) $data['reward_budget_kobo'])
            : ($perClick !== null ? $feeKobo : (int) floor($feeKobo * $rewardPercent / 100));

        return DB::transaction(function () use ($data, $merchantId, $feeKobo, $durationDays, $rewardPercent, $perClick, $rewardBudget) {
            $id = DB::table('ads')->insertGetId([
                'merchant_id' => $merchantId,
                'title' => trim((string) $data['title']),
                'body' => trim((string) ($data['body'] ?? '')),
                'destination_url' => trim((string) $data['destination_url']),
                'image_url' => trim((string) ($data['image_url'] ?? '')),
                'fee_kobo' => $feeKobo,
                'payment_status' => 'unpaid',
                'reward_budget_kobo' => $rewardBudget,
                'reward_spent_kobo' => 0,
                'reward_percent' => $rewardPercent,
                'reward_per_click_kobo' => $perClick,
                'starts_at' => null,
                'expires_at' => null,
                'duration_days' => $durationDays,
                'status' => 'draft',
                'impressions' => 0,
                'clicks' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return [
                'id' => $id,
                'status' => 'draft',
                'payment_status' => 'unpaid',
                'fee_kobo' => $feeKobo,
                'reward_budget_kobo' => $rewardBudget,
                'duration_days' => $durationDays,
            ];
        });
    }

    // Initialize a Paystack checkout for the campaign fee. Returns the hosted
    // checkout URL. Safe to call again for an abandoned checkout — a pending
    // payment with a stored checkout_url is resumed instead of re-referenced.
    public static function pay(int $adId, int $merchantId, string $email): string
    {
        $ad = DB::table('ads')->where('id', $adId)->where('merchant_id', $merchantId)->first();
        abort_unless($ad, 404);
        abort_unless($ad->status === 'draft' && $ad->payment_status !== 'paid', 403);

        if ($ad->payment_status === 'pending' && $ad->checkout_url) {
            return $ad->checkout_url;
        }

        $key = Paystack::key(config('services.paystack.platform_key'));
        $ref = 'ad'.Str::lower(Str::random(32));
        DB::table('ads')->where('id', $adId)->update([
            'payment_reference' => $ref,
            'payment_status' => 'pending',
            'checkout_url' => null,
            'updated_at' => now(),
        ]);

        try {
            $response = Paystack::request($key, 'POST', '/transaction/initialize', [
                'email' => $email,
                'amount' => (int) $ad->fee_kobo,
                'currency' => 'NGN',
                'reference' => $ref,
                'callback_url' => route('merchant.ads.pay.callback'),
            ]);
            $url = Paystack::checkoutUrl($response, $ref);
            DB::table('ads')->where('id', $adId)->update(['checkout_url' => $url, 'updated_at' => now()]);

            return $url;
        } catch (\Throwable $e) {
            DB::table('ads')->where('id', $adId)->where('payment_reference', $ref)->update([
                'payment_status' => 'unpaid',
                'payment_reference' => null,
                'updated_at' => now(),
            ]);
            throw $e;
        }
    }

    // Record a manually verified payment (bank transfer, cash, etc). The
    // receipt reference is stored on the campaign and in the audit log.
    public static function markPaidManual(int $adId, string $receipt): void
    {
        $ad = DB::table('ads')->where('id', $adId)->first();
        abort_unless($ad, 404);
        abort_unless($ad->status === 'draft' && $ad->payment_status !== 'paid', 403);

        DB::table('ads')->where('id', $adId)->update([
            'payment_status' => 'paid',
            'payment_reference' => 'manual:'.Str::limit(trim($receipt), 55, ''),
            'paid_at' => now(),
            'updated_at' => now(),
        ]);
    }

    // Admin approval / rejection. Approval requires the prepaid fee to be
    // verified (Paystack or a recorded manual receipt) first.
    public static function moderate(int $adId, string $action, ?string $reason = null): void
    {
        $ad = DB::table('ads')->where('id', $adId)->first();
        abort_unless($ad, 404);

        if ($action === 'approve') {
            if ($ad->payment_status !== 'paid') {
                throw new RuntimeException('This campaign\'s prepaid fee has not been verified yet.');
            }
            // The purchased run window starts NOW — at approval — so days spent
            // in payment/review never eat into the campaign. Re-approving an
            // ad that already has dates (edge case) keeps its original window.
            $schedule = $ad->starts_at === null
                ? ['starts_at' => now(), 'expires_at' => now()->addDays(max(1, (int) ($ad->duration_days ?? self::DEFAULT_DURATION_DAYS)))]
                : [];
            DB::table('ads')->where('id', $adId)->update($schedule + [
                'status' => 'active',
                'rejection_reason' => null,
                'updated_at' => now(),
            ]);
        } elseif ($action === 'reject') {
            DB::table('ads')->where('id', $adId)->update([
                'status' => 'rejected',
                'rejection_reason' => $reason ?? 'Rejected by administrator.',
                'updated_at' => now(),
            ]);
        } else {
            throw new RuntimeException('Unknown moderation action.');
        }
    }

    // Single merchant-facing state for a campaign, collapsing payment_status
    // and status into the one thing the merchant needs to know next.
    // Returns [label, css-suffix].
    public static function stateBadge(object $ad): array
    {
        return match (true) {
            $ad->status === 'rejected' => ['Rejected', 'error'],
            $ad->status === 'expired' => ['Expired', 'muted'],
            $ad->status === 'paused' => ['Paused', 'warning'],
            $ad->status === 'active' => ['Active', 'success'],
            $ad->payment_status === 'pending' => ['Payment processing', 'warning'],
            $ad->payment_status === 'paid' => ['Awaiting approval', 'warning'],
            default => ['Awaiting payment', 'muted'],
        };
    }

    // Pause / resume own campaign (merchant).
    public static function toggle(int $adId, int $merchantId, bool $pause): void
    {
        $ad = DB::table('ads')->where('id', $adId)->where('merchant_id', $merchantId)->first();
        abort_unless($ad, 404);
        abort_unless(in_array($ad->status, ['active', 'paused'], true), 403);

        DB::table('ads')->where('id', $adId)->update([
            'status' => $pause ? 'paused' : 'active',
            'updated_at' => now(),
        ]);
    }

    // Mark ad as expired when its expires_at passes. Called by worker/scheduler.
    public static function expireStale(): void
    {
        DB::table('ads')
            ->where('status', 'active')
            ->where('expires_at', '<', now())
            ->update(['status' => 'expired', 'updated_at' => now()]);
    }

    // Pick an active, non-expired ad to show. Weighted by remaining reward
    // budget so ads with budget left get shown first. Excludes the merchant's
    // own ads when $excludeMerchantId is set.
    public static function selectForDisplay(?int $excludeMerchantId = null): ?array
    {
        $query = DB::table('ads')
            ->where('status', 'active')
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(function ($q) {
                $q->where('expires_at', '>', now())->orWhereNull('expires_at');
            });

        if ($excludeMerchantId !== null) {
            $query->where('merchant_id', '!=', $excludeMerchantId);
        }

        $ads = $query->get();
        if ($ads->isEmpty()) {
            return null;
        }

        // Weighted random: ads with more remaining reward budget get higher
        // weight, but every active ad has a minimum weight of 1.
        $weights = [];
        $totalWeight = 0;
        foreach ($ads as $a) {
            $remaining = max(0, (int) $a->reward_budget_kobo - (int) $a->reward_spent_kobo);
            $weight = 1 + (int) ($remaining / 1000); // 1 weight per ₦10 of remaining budget
            $weights[] = $weight;
            $totalWeight += $weight;
        }

        $rand = random_int(1, $totalWeight);
        $running = 0;
        foreach ($ads as $i => $ad) {
            $running += $weights[$i];
            if ($rand <= $running) {
                return (array) $ad;
            }
        }

        return (array) $ads->first();
    }

    // Record an impression. Returns true if recorded.
    public static function recordImpression(int $adId, string $viewerType, ?int $viewerId, ?string $phone = null): bool
    {
        $ad = DB::table('ads')->where('id', $adId)->where('status', 'active')->first();
        if (! $ad) {
            return false;
        }

        DB::transaction(function () use ($adId, $viewerType, $viewerId, $phone) {
            DB::table('ad_impressions')->insert([
                'ad_id' => $adId,
                'viewer_type' => $viewerType,
                'viewer_id' => $viewerId,
                'phone' => $phone,
                'shown_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('ads')->where('id', $adId)->increment('impressions');
        });

        return true;
    }

    // Pick and present an ad to an opted-in WhatsApp shopper: respects the
    // per-phone throttle, records the impression and stamps last_ad_at.
    // Returns the ad row or null when nothing should be shown.
    public static function presentToShopper(string $phone): ?array
    {
        $pref = DB::table('shopper_ad_prefs')->where('phone', $phone)->first();
        if (! $pref || ! $pref->opted_in) {
            return null;
        }
        if ($pref->last_ad_at && strtotime((string) $pref->last_ad_at) > time() - self::SHOPPER_AD_INTERVAL_SECONDS) {
            return null;
        }
        // Shopper ads exist to fund rewards — skip campaigns whose reward
        // budget is spent (a few retries cover unlucky weighted picks).
        $ad = null;
        for ($i = 0; $i < 3; $i++) {
            $pick = self::selectForDisplay();
            if (! $pick) {
                return null;
            }
            if ((int) $pick['reward_budget_kobo'] - (int) $pick['reward_spent_kobo'] > 0) {
                $ad = $pick;
                break;
            }
        }
        if (! $ad) {
            return null;
        }

        self::recordImpression((int) $ad['id'], 'shopper', null, $phone);
        DB::table('shopper_ad_prefs')->where('phone', $phone)->update(['last_ad_at' => now(), 'updated_at' => now()]);

        return $ad;
    }

    // Reward per qualifying "View offer" tap: the campaign's fixed per-click
    // amount when set, otherwise the legacy percent-of-fee calculation.
    public static function rewardFor(object $ad): int
    {
        $perClick = (int) ($ad->reward_per_click_kobo ?? 0);
        if ($perClick > 0) {
            return $perClick;
        }

        return (int) floor((int) $ad->fee_kobo * ((int) ($ad->reward_percent ?? 0)) / 100);
    }

    // A shopper tapped "View offer" on a sponsored message — a deliberate
    // engagement, recorded as a qualified click. The reward is the campaign's
    // per-click amount (or legacy % of fee), capped by the remaining reward
    // budget so concurrent taps cannot overspend it. Pending rewards
    // accumulate and move to the usable balance when the shopper completes a
    // paid order.
    public static function recordOfferClick(int $adId, string $phone): array
    {
        $ad = DB::table('ads')->where('id', $adId)->where('status', 'active')->first();
        abort_unless($ad, 404);

        $rewardKobo = 0;
        DB::transaction(function () use ($adId, $phone, &$rewardKobo) {
            // Rewards only for opted-in shoppers — a forged adview reply must
            // not mint credit.
            $optedIn = (bool) DB::table('shopper_ad_prefs')->where('phone', $phone)->value('opted_in');
            if (! $optedIn) {
                $earned = 0;
            } else {
                // Lock the campaign row and cap the reward at what is actually
                // left — a fixed per-click amount larger than the remaining
                // budget pays out the remainder instead of failing outright.
                $fresh = DB::table('ads')->where('id', $adId)->lockForUpdate()->first();
                $remaining = max(0, (int) $fresh->reward_budget_kobo - (int) $fresh->reward_spent_kobo);
                $earned = min(self::rewardFor($fresh), $remaining);
            }
            if ($earned > 0) {
                DB::table('ads')->where('id', $adId)->increment('reward_spent_kobo', $earned);
                $rewardKobo = $earned;
            }

            DB::table('ad_clicks')->insert([
                'ad_id' => $adId,
                'phone' => $phone,
                'source' => 'whatsapp',
                'clicked_at' => now(),
                'dwell_seconds' => self::REQUIRED_DWELL_SECONDS,
                'qualified' => $rewardKobo > 0 ? 1 : 0,
                'reward_kobo' => $rewardKobo,
                'reward_credited' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('ads')->where('id', $adId)->increment('clicks');

            if ($rewardKobo > 0) {
                $pref = DB::table('shopper_ad_prefs')->where('phone', $phone)->lockForUpdate()->first();
                if ($pref) {
                    // Accumulate onto existing pending rewards — never reset
                    // balance, opt-in or store fields.
                    DB::table('shopper_ad_prefs')->where('phone', $phone)->update([
                        'reward_pending_kobo' => DB::raw('reward_pending_kobo + '.$rewardKobo),
                        'updated_at' => now(),
                    ]);
                } else {
                    DB::table('shopper_ad_prefs')->insert([
                        'phone' => $phone,
                        'store_id' => null,
                        'opted_in' => 0,
                        'opted_at' => null,
                        'reward_balance_kobo' => 0,
                        'reward_pending_kobo' => $rewardKobo,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }
        });

        return [
            'qualified' => $rewardKobo > 0,
            'reward_kobo' => $rewardKobo,
            'message' => $rewardKobo > 0
                ? 'Reward earned — it moves to your shipping balance after your next paid order.'
                : 'Offer opened — this campaign\'s reward budget is fully spent.',
        ];
    }

    // Sponsored card for a merchant dashboard: honours the store's ads_enabled
    // visibility setting and never shows the merchant their own campaign.
    public static function forDashboard(?object $store, int $userId): ?array
    {
        if (! $store || ! ($store->ads_enabled ?? false)) {
            return null;
        }

        return self::selectForDisplay($userId);
    }

    // A merchant tapped "View offer" on the dashboard card — a click on the
    // dashboard surface, recorded separately from WhatsApp offer taps (no
    // phone, no reward qualification).
    public static function recordDashboardClick(int $adId, int $userId): bool
    {
        $ad = DB::table('ads')->where('id', $adId)->where('status', 'active')->first();
        if (! $ad) {
            return false;
        }
        DB::transaction(function () use ($adId) {
            DB::table('ad_clicks')->insert([
                'ad_id' => $adId,
                'phone' => null,
                'source' => 'dashboard',
                'clicked_at' => now(),
                'dwell_seconds' => 0,
                'qualified' => 0,
                'reward_kobo' => 0,
                'reward_credited' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('ads')->where('id', $adId)->increment('clicks');
        });

        return true;
    }

    // Move pending rewards to the usable balance once the shopper completes a
    // paid order. Called from payment confirmation.
    public static function creditRewardsForSession(string $phone): int
    {
        $pref = DB::table('shopper_ad_prefs')->where('phone', $phone)->first();
        if (! $pref || (int) $pref->reward_pending_kobo <= 0) {
            return 0;
        }

        $pending = (int) $pref->reward_pending_kobo;

        DB::table('shopper_ad_prefs')->where('phone', $phone)->update([
            'reward_pending_kobo' => 0,
            'reward_balance_kobo' => DB::raw('reward_balance_kobo + '.$pending),
            'updated_at' => now(),
        ]);

        return $pending;
    }

    // Balance quote that holds the prefs row lock until the caller's
    // transaction ends — pair with redeemReward so the quoted amount cannot
    // be spent by a concurrent order in between.
    public static function quoteReward(string $phone, int $maxKobo): int
    {
        if ($maxKobo <= 0) {
            return 0;
        }
        $pref = DB::table('shopper_ad_prefs')->where('phone', $phone)->lockForUpdate()->first();

        return $pref ? min((int) $pref->reward_balance_kobo, $maxKobo) : 0;
    }

    // Spend reward balance against an order's delivery charge. Runs inside the
    // caller's transaction: locks the prefs row, re-checks the balance and
    // records the redemption in shipping_credits.
    public static function redeemReward(string $phone, int $orderId, int $amountKobo): int
    {
        if ($amountKobo <= 0) {
            return 0;
        }
        $pref = DB::table('shopper_ad_prefs')->where('phone', $phone)->lockForUpdate()->first();
        if (! $pref || (int) $pref->reward_balance_kobo < $amountKobo) {
            return 0;
        }

        DB::table('shipping_credits')->insert([
            'phone' => $phone,
            'order_id' => $orderId,
            'amount_kobo' => $amountKobo,
            'redeemed_at' => now(),
        ]);
        DB::table('store_orders')->where('id', $orderId)->update([
            'shipping_credit_kobo' => DB::raw('coalesce(shipping_credit_kobo, 0) + '.$amountKobo),
            'updated_at' => now(),
        ]);
        DB::table('shopper_ad_prefs')->where('phone', $phone)->update([
            'reward_balance_kobo' => DB::raw('reward_balance_kobo - '.$amountKobo),
            'updated_at' => now(),
        ]);

        return $amountKobo;
    }

    // Return an order's shipping credit to the shopper's balance — used when
    // an unpaid order is cancelled or refunded before fulfillment.
    public static function releaseOrderCredit(object $order): void
    {
        $credit = (int) ($order->shipping_credit_kobo ?? 0);
        if ($credit <= 0) {
            return;
        }
        DB::table('shipping_credits')->where('order_id', $order->id)->delete();
        DB::table('store_orders')->where('id', $order->id)->update(['shipping_credit_kobo' => 0, 'updated_at' => now()]);
        DB::table('shopper_ad_prefs')->where('phone', $order->phone)->update([
            'reward_balance_kobo' => DB::raw('reward_balance_kobo + '.$credit),
            'updated_at' => now(),
        ]);
    }

    // Shopper opt-in / opt-out (WhatsApp shoppers are keyed by phone).
    public static function setOptIn(string $phone, ?int $storeId, bool $optedIn): void
    {
        DB::transaction(function () use ($phone, $storeId, $optedIn) {
            $pref = DB::table('shopper_ad_prefs')->where('phone', $phone)->first();
            if ($pref) {
                DB::table('shopper_ad_prefs')->where('phone', $phone)->update([
                    'opted_in' => $optedIn ? 1 : 0,
                    'opted_at' => $optedIn ? now() : $pref->opted_at,
                    'store_id' => $storeId ?? $pref->store_id,
                    'updated_at' => now(),
                ]);
            } else {
                DB::table('shopper_ad_prefs')->insert([
                    'phone' => $phone,
                    'store_id' => $storeId,
                    'opted_in' => $optedIn ? 1 : 0,
                    'opted_at' => $optedIn ? now() : null,
                    'reward_balance_kobo' => 0,
                    'reward_pending_kobo' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });
    }

    public static function setMerchantAdsEnabled(int $merchantId, bool $enabled): void
    {
        DB::table('stores')->where('id', $merchantId)->update([
            'ads_enabled' => $enabled ? 1 : 0,
            'updated_at' => now(),
        ]);
    }

    // Format kobo to naira string.
    public static function formatNaira(int $kobo): string
    {
        $naira = $kobo / 100;

        return '₦'.number_format($naira, 2);
    }
}
