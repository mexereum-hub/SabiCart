<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

// Platform billing rules: subscription access and the 3% per-order commission
// plan. All money is handled as integer subunits (minor units).
class Billing
{
    // 300 basis points = 3.00% of the order total.
    public const COMMISSION_BPS = 300;

    // A store may sell while active and either on the commission plan with a
    // recorded agreement, or holding an unexpired active subscription.
    public static function active(object $store): bool
    {
        if (($store->status ?? '') !== 'active') {
            return false;
        }
        if (self::onCommission($store)) {
            return true;
        }
        if (self::pinActive($store)) {
            return true;
        }

        return DB::table('subscriptions')->where('store_id', $store->id)->where('status', 'active')->where('paid_until', '>', now())->exists();
    }

    // True while the store holds an unexpired access-PIN redemption.
    public static function pinActive(object $store): bool
    {
        return DB::table('pin_redemptions')->where('store_id', $store->id)->where('access_until', '>', now())->exists();
    }

    // Latest active PIN access end for display, or null.
    public static function pinAccessUntil(object $store): ?string
    {
        $until = DB::table('pin_redemptions')->where('store_id', $store->id)->where('access_until', '>', now())->max('access_until');

        return $until ? date('j M Y', strtotime($until)) : null;
    }

    // True when the store is on the per-order commission plan and has agreed.
    public static function onCommission(object $store): bool
    {
        return ($store->billing_model ?? 'subscription') === 'commission' && ! empty($store->commission_agreed_at);
    }

    // Commission in minor units, rounded half up to the nearest subunit and
    // never more than the order total.
    public static function commission(int $amount, int $bps = self::COMMISSION_BPS): int
    {
        if ($amount <= 0 || $bps <= 0) {
            return 0;
        }

        return max(0, min($amount, intdiv($amount * $bps + 5000, 10000)));
    }

    // Human-readable rate for a basis-point value, e.g. 300 -> "3%".
    public static function rateLabel(int $bps): string
    {
        return rtrim(rtrim(number_format($bps / 100, 2, '.', ''), '0'), '.').'%';
    }

    // Whether the store holds an unexpired active subscription right now.
    public static function subscribed(object $store): bool
    {
        return DB::table('subscriptions')->where('store_id', $store->id)->where('status', 'active')->where('paid_until', '>', now())->exists();
    }
}
