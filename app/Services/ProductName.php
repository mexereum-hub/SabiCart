<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

// Variant products store only their option label in `name` (e.g. "Red / M")
// with `parent_id` pointing at the base product. Everywhere a customer or
// merchant sees the item, the display name is "Parent — Variant".
class ProductName
{
    public static function for(object $p): string
    {
        if (empty($p->parent_id)) {
            return (string) $p->name;
        }$parent = DB::table('products')->where('id', $p->parent_id)->value('name');

        return ($parent ? $parent.' — ' : '').$p->name;
    }

    // Bulk variant of for() — pass a collection of product rows, returns
    // [id => display name] so callers rendering lists avoid N+1 lookups.
    public static function map($products): array
    {
        $parents = DB::table('products')->whereIn('id', $products->pluck('parent_id')->filter()->unique())->pluck('name', 'id');
        $out = [];
        foreach ($products as $p) {
            $parent = empty($p->parent_id) ? null : ($parents[$p->parent_id] ?? null);
            $out[$p->id] = $parent ? $parent.' — '.$p->name : (string) $p->name;
        }

        return $out;
    }
}
