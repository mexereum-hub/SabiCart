<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

// Store coupons: percent or fixed-amount discounts on the item subtotal
// (delivery fee is never discounted). Codes are stored uppercase.
class Coupon
{
    public static function find(object $store, string $code): ?object
    {
        return DB::table('coupons')->where('store_id', $store->id)->where('code', strtoupper(trim($code)))->first();
    }

    // Returns null when usable, otherwise a short reason the customer can understand.
    public static function usable(object $c): ?string
    {
        if (! $c->active) {
            return 'it is no longer active';
        }
        if ($c->expires_at && strtotime($c->expires_at) <= time()) {
            return 'it has expired';
        }
        if ($c->max_uses !== null && (int) $c->used_count >= (int) $c->max_uses) {
            return 'its usage limit is reached';
        }

        return null;
    }

    public static function discountFor(object $c, int $subtotal): int
    {
        if ($subtotal <= 0) {
            return 0;
        }
        $d = $c->kind === 'percent' ? (int) round($subtotal * (int) $c->value / 100) : (int) $c->value;

        return max(0, min($d, $subtotal));
    }

    public static function describe(object $c, object $store): string
    {
        return $c->kind === 'percent' ? $c->value.'% off items' : 'up to '.Money::format((int) $c->value, $store->currency).' off items';
    }
}
