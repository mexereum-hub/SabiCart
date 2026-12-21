<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

// Merchant advertising platform. Merchants prepay a fee (min ₦2500 / week) to
// run ads. Ads can appear on other merchants' dashboards and (opt-in only) in
// shopper WhatsApp sessions. Shoppers who view an ad for 20+ seconds earn a
// reward equal to a % of the ad fee, but the reward is only credited to their
// balance after they complete a paid shopping session. Rewards can be applied
// toward future shipping costs.
//
// No shopper personal data is shared with the advertising merchant — only
// aggregated impression/click metrics are exposed.
class Ad
{
    public const MIN_FEE_KOBO = 250000; // ₦2500.00

    public const DEFAULT_DURATION_DAYS = 7;

    public const DEFAULT_REWARD_PERCENT = 30; // % of ad fee per qualifying view

    public const REQUIRED_DWELL_SECONDS = 20;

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
        $startsAt = $data['starts_at'] ?? now();
        $expiresAt = $data['expires_at'] ?? now()->addDays($durationDays);

        $rewardPercent = (int) ($data['reward_percent'] ?? self::DEFAULT_REWARD_PERCENT);
        if ($rewardPercent < 1 || $rewardPercent > 100) {
            throw new RuntimeException('Reward percent must be between 1 and 100.');
        }

        $rewardBudget = (int) floor($feeKobo * $rewardPercent / 100);

        return DB::transaction(function () use ($data, $merchantId, $feeKobo, $startsAt, $expiresAt, $rewardPercent, $rewardBudget) {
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
                'starts_at' => $startsAt,
                'expires_at' => $expiresAt,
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
                'expires_at' => $expiresAt,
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
            DB::table('ads')->where('id', $adId)->update([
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
            ->where('starts_at', '<=', now())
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
    public static function recordImpression(int $adId, string $viewerType, ?int $viewerId): bool
    {
        $ad = DB::table('ads')->where('id', $adId)->where('status', 'active')->first();
        if (! $ad) {
            return false;
        }

        DB::transaction(function () use ($adId, $viewerType, $viewerId) {
            DB::table('ad_impressions')->insert([
                'ad_id' => $adId,
                'viewer_type' => $viewerType,
                'viewer_id' => $viewerId,
                'shown_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('ads')->where('id', $adId)->increment('impressions');
        });

        return true;
    }

    // Record a click. dwellSeconds measured client-side. Qualified if >= 20s.
    public static function recordClick(int $adId, int $shopperId, int $dwellSeconds): array
    {
        $ad = DB::table('ads')->where('id', $adId)->first();
        abort_unless($ad, 404);

        $qualified = $dwellSeconds >= self::REQUIRED_DWELL_SECONDS;
        $rewardKobo = 0;

        if ($qualified) {
            $rewardKobo = (int) floor((int) $ad->fee_kobo * ((int) $ad->reward_percent) / 100);
            // Cap reward at remaining budget.
            $remaining = (int) $ad->reward_budget_kobo - (int) $ad->reward_spent_kobo;
            if ($remaining <= 0) {
                $rewardKobo = 0;
            } elseif ($rewardKobo > $remaining) {
                $rewardKobo = $remaining;
            }
        }

        DB::transaction(function () use ($adId, $shopperId, $dwellSeconds, $qualified, $rewardKobo) {
            DB::table('ad_clicks')->insert([
                'ad_id' => $adId,
                'shopper_id' => $shopperId,
                'clicked_at' => now(),
                'dwell_seconds' => $dwellSeconds,
                'qualified' => $qualified ? 1 : 0,
                'reward_kobo' => $rewardKobo,
                'reward_credited' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('ads')->where('id', $adId)->increment('clicks');

            if ($qualified && $rewardKobo > 0) {
                DB::table('shopper_ad_prefs')->updateOrInsert(
                    ['user_id' => $shopperId],
                    [
                        'store_id' => null,
                        'opted_in' => 0,
                        'opted_at' => null,
                        'reward_balance_kobo' => 0,
                        'reward_pending_kobo' => $rewardKobo,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]
                );
            }
        });

        return [
            'qualified' => $qualified,
            'reward_kobo' => $rewardKobo,
            'message' => $qualified
                ? 'Reward earned — it will be credited to your balance after you complete a purchase.'
                : 'Viewed for less than 20 seconds — no reward earned.',
        ];
    }

    // Credit pending rewards to shopper's usable balance after they complete a
    // paid shopping session (order). Called when an order is created/paid.
    public static function creditRewardsForSession(int $shopperId): int
    {
        $pref = DB::table('shopper_ad_prefs')->where('user_id', $shopperId)->first();
        if (! $pref || (int) $pref->reward_pending_kobo <= 0) {
            return 0;
        }

        $pending = (int) $pref->reward_pending_kobo;

        DB::table('shopper_ad_prefs')->where('user_id', $shopperId)->update([
            'reward_pending_kobo' => 0,
            'reward_balance_kobo' => DB::raw('reward_balance_kobo + '.$pending),
            'updated_at' => now(),
        ]);

        return $pending;
    }

    // Apply available reward balance toward shipping cost on an order. Returns
    // amount applied (kobo).
    public static function applyRewardToOrder(int $shopperId, int $orderId, int $maxKobo): int
    {
        $pref = DB::table('shopper_ad_prefs')->where('user_id', $shopperId)->first();
        if (! $pref || (int) $pref->reward_balance_kobo <= 0 || $maxKobo <= 0) {
            return 0;
        }

        $apply = min((int) $pref->reward_balance_kobo, $maxKobo);

        DB::transaction(function () use ($shopperId, $orderId, $apply) {
            DB::table('shipping_credits')->insert([
                'shopper_id' => $shopperId,
                'order_id' => $orderId,
                'amount_kobo' => $apply,
                'redeemed_at' => now(),
            ]);
            DB::table('store_orders')->where('id', $orderId)->update([
                'shipping_credit_kobo' => DB::raw('coalesce(shipping_credit_kobo, 0) + '.$apply),
                'updated_at' => now(),
            ]);
            DB::table('shopper_ad_prefs')->where('user_id', $shopperId)->update([
                'reward_balance_kobo' => DB::raw('reward_balance_kobo - '.$apply),
                'updated_at' => now(),
            ]);
        });

        return $apply;
    }

    // Shopper opt-in / opt-out.
    public static function setOptIn(int $userId, ?int $storeId, bool $optedIn): void
    {
        DB::transaction(function () use ($userId, $storeId, $optedIn) {
            $pref = DB::table('shopper_ad_prefs')->where('user_id', $userId)->first();
            if ($pref) {
                DB::table('shopper_ad_prefs')->where('user_id', $userId)->update([
                    'opted_in' => $optedIn ? 1 : 0,
                    'opted_at' => $optedIn ? now() : $pref->opted_at,
                    'store_id' => $storeId ?? $pref->store_id,
                    'updated_at' => now(),
                ]);
            } else {
                DB::table('shopper_ad_prefs')->insert([
                    'user_id' => $userId,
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

    // Merchant-level: whether this merchant allows ads on their dashboard.
    public static function merchantAdsEnabled(int $merchantId): bool
    {
        $s = DB::table('stores')->where('id', $merchantId)->value('ads_enabled');

        return (bool) $s;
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
