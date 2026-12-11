<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

// Order items have been stored in more than one shape across app versions:
//   1. a list of rows: [['id'=>1,'name'=>'Guide','type'=>'digital','price'=>1000,'quantity'=>1], ...]
//   2. an older map of product id => quantity: ['12' => 2, '15' => 1]
// Views and WhatsApp receipts must survive both, so normalise here instead of guessing
// in every caller. Unknown keys are resolved against the products table where possible.
class OrderItems
{
    public static function for(object $order): array
    {
        $raw = json_decode((string) ($order->items ?? ''), true);
        if (! is_array($raw) || $raw === []) {
            return [];
        }
        $out = [];
        if (array_is_list($raw)) {
            foreach ($raw as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $id = (int) ($row['id'] ?? $row['product_id'] ?? 0);
                $qty = max(1, (int) ($row['quantity'] ?? $row['qty'] ?? 1));
                $out[] = ['id' => $id, 'name' => (string) ($row['name'] ?? $row['title'] ?? ($id ? 'Item #'.$id : 'Item')), 'type' => (string) ($row['type'] ?? 'physical'), 'price' => max(0, (int) ($row['price'] ?? $row['amount'] ?? 0)), 'quantity' => $qty, 'file_path' => $row['file_path'] ?? null];
            }

            return $out;
        }
        $want = [];
        foreach ($raw as $key => $row) {
            if (is_array($row)) {
                $id = (int) ($row['id'] ?? $key);
                $qty = (int) ($row['quantity'] ?? $row['qty'] ?? 1);
            } else {
                $id = (int) $key;
                $qty = (int) $row;
            }
            if ($id > 0 && $qty > 0) {
                $want[$id] = $qty;
            }
        }
        if ($want === []) {
            return [];
        }
        $products = DB::table('products')->whereIn('id', array_keys($want))->get()->keyBy('id');
        foreach ($want as $id => $qty) {
            $p = $products->get($id);
            $out[] = ['id' => $id, 'name' => $p?->name ?? 'Item #'.$id, 'type' => $p?->type ?? 'physical', 'price' => (int) ($p?->price ?? 0), 'quantity' => $qty, 'file_path' => $p?->file_path ?? null];
        }

        return $out;
    }
}
