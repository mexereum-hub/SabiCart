<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

// Shared catalog rules for the WhatsApp bot and the public storefront.
class Catalog
{
    // A store may sell only while its subscription is active.
    public static function active(object $store): bool
    {
        return $store->status === 'active'
            && DB::table('subscriptions')->where('store_id', $store->id)->where('status', 'active')->where('paid_until', '>', now())->exists();
    }

    // Products the WhatsApp bot may browse/buy: active, in stock (or digital),
    // not a parent shell with variants, and - for variants - under an active parent.
    public static function browseable(object $store)
    {
        return DB::table('products')->where('store_id', $store->id)->where('active', 1)
            ->where(fn ($q) => $q->where('type', 'digital')->orWhere('stock', '>', 0))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('products as c')->whereColumn('c.parent_id', 'products.id'))
            ->where(fn ($q) => $q->whereNull('parent_id')->orWhereExists(fn ($x) => $x->select(DB::raw(1))->from('products as pp')->whereColumn('pp.id', 'products.parent_id')->where('pp.active', 1)));
    }

    // Top-level products for the storefront grid. Parents with variants stay
    // visible so shoppers can open the product and pick an option.
    public static function listing(object $store)
    {
        return DB::table('products')->where('store_id', $store->id)->where('active', 1)->whereNull('parent_id')
            ->where(function ($q) {
                $q->where(function ($x) {
                    $x->whereNotExists(fn ($c) => $c->select(DB::raw(1))->from('products as c')->whereColumn('c.parent_id', 'products.id'))
                        ->where(fn ($y) => $y->where('type', 'digital')->orWhere('stock', '>', 0));
                })->orWhereExists(fn ($v) => $v->select(DB::raw(1))->from('products as v')->whereColumn('v.parent_id', 'products.id')->where('v.active', 1)->where('v.stock', '>', 0));
            });
    }

    public static function variants(object $product)
    {
        return DB::table('products')->where('parent_id', $product->id)->where('active', 1)->orderBy('id')->get();
    }

    public static function availability(object $p): string
    {
        if ($p->type === 'digital') {
            return 'Digital download';
        }
        if ($p->stock !== null && $p->stock <= 5) {
            return 'Only '.$p->stock.' left';
        }

        return 'In stock';
    }

    // Maximum quantity a shopper may put in one cart line.
    public static function maxQty(object $p): int
    {
        $stock = $p->type === 'physical' ? (int) $p->stock : 10;

        return max(1, min(10, $stock));
    }

    // Resolve a purchasable product id (standalone product or variant) for a
    // store. Returns null when hidden, sold out, or a variant's parent is hidden.
    public static function purchasable(object $store, int $id): ?object
    {
        $p = DB::table('products')->where('store_id', $store->id)->where('id', $id)->where('active', 1)->first();
        if (! $p) {
            return null;
        }
        if ($p->parent_id) {
            if (! DB::table('products')->where('id', $p->parent_id)->where('active', 1)->exists()) {
                return null;
            }
        } elseif (DB::table('products')->where('parent_id', $p->id)->exists()) {
            return null; // A parent shell with variants is not sold directly.
        }
        if ($p->type === 'physical' && (int) $p->stock < 1) {
            return null;
        }

        return $p;
    }

    // Public photo paths: primary image first, then gallery extras. Variants
    // fall back to their parent's whole set.
    public static function imagePaths(object $p): array
    {
        $paths = array_values(array_filter(array_merge([$p->image_path ?? null], json_decode((string) ($p->gallery ?? ''), true) ?: [])));
        if (! $paths && ! empty($p->parent_id)) {
            $parent = DB::table('products')->where('id', $p->parent_id)->first(['image_path', 'gallery']);
            if ($parent) {
                $paths = array_values(array_filter(array_merge([$parent->image_path], json_decode((string) $parent->gallery, true) ?: [])));
            }
        }

        return $paths;
    }
}
