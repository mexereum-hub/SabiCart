<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

// Store coupons: percent or fixed-amount discounts on the eligible item
// subtotal (delivery fee is never discounted). Codes are stored uppercase.
// Scope limits which items count: 'all', 'product' (one product incl. its
// variants) or 'category' (matched case-insensitively, variants inherit the
// parent's category).
class Coupon
{
    public const SCOPES = ['all', 'product', 'category'];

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

    // Subtotal of the cart lines a scoped coupon applies to. Items carry
    // 'id', 'price' and 'quantity'; product/category matching resolves the
    // product row (variants inherit parent id/category for scope checks).
    public static function eligibleSubtotal(object $c, array $items, int $storeId): int
    {
        $scope = (string) ($c->scope ?? 'all');
        if ($scope === 'all' || $scope === '') {
            return array_sum(array_map(fn ($i) => (int) $i['price'] * (int) $i['quantity'], $items));
        }

        $ids = array_values(array_unique(array_map(fn ($i) => (int) $i['id'], $items)));
        $products = DB::table('products')->where('store_id', $storeId)->whereIn('id', $ids)->get()->keyBy('id');
        $parents = $products->pluck('parent_id')->filter()->isEmpty() ? collect() : DB::table('products')->whereIn('id', $products->pluck('parent_id')->filter()->unique())->get()->keyBy('id');
        $value = mb_strtolower(trim((string) ($c->scope_value ?? '')));
        $total = 0;
        foreach ($items as $i) {
            $p = $products->get((int) $i['id']);
            if (! $p) {
                continue;
            }
            $par = $p->parent_id ? $parents->get($p->parent_id) : null;
            $hit = $scope === 'product'
                ? ((int) $c->scope_value === (int) $p->id || (int) $c->scope_value === (int) $p->parent_id)
                : (mb_strtolower(trim((string) ($par ? $par->category : $p->category))) === $value);
            if ($hit) {
                $total += (int) $i['price'] * (int) $i['quantity'];
            }
        }

        return $total;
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
        $base = $c->kind === 'percent' ? $c->value.'% off items' : 'up to '.Money::format((int) $c->value, $store->currency).' off items';
        $scope = (string) ($c->scope ?? 'all');
        if ($scope === 'product') {
            $name = DB::table('products')->where('id', (int) $c->scope_value)->value('name');
            $base .= $name ? ' — '.$name.' only' : ' — one product only';
        } elseif ($scope === 'category' && trim((string) ($c->scope_value ?? '')) !== '') {
            $base .= ' — '.$c->scope_value.' only';
        }

        return $base;
    }
}
