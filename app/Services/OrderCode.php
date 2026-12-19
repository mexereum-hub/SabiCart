<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

// A shopper receives a six-digit fulfillment code with their payment receipt and
// hands it to the merchant only when the order is actually received. The merchant
// must type that code to mark the order fulfilled, so neither side can close an
// order on its own. The code is never rendered in the merchant or admin workspace.
class OrderCode
{
    public static function fresh(): string
    {
        return sprintf('%06d', random_int(0, 999999));
    }

    // Return the order's code, issuing one for orders created before this feature.
    // The "where null" guard keeps two concurrent readers from replacing each other.
    public static function issue(object $order): string
    {
        if (! empty($order->fulfillment_code)) {
            return (string) $order->fulfillment_code;
        }
        DB::table('store_orders')->where('id', $order->id)->whereNull('fulfillment_code')->update(['fulfillment_code' => self::fresh(), 'updated_at' => now()]);

        return (string) (DB::table('store_orders')->where('id', $order->id)->value('fulfillment_code') ?: '');
    }

    public static function matches(object $order, string $input): bool
    {
        $digits = preg_replace('/\D+/', '', $input);
        if (strlen($digits) !== 6) {
            return false;
        }

        return hash_equals(self::issue($order), $digits);
    }

    // Emailed to the shopper when a physical order is marked ready; the merchant
    // must collect this code before the order can be marked fulfilled.
    public static function sendReadyEmail(object $order): void
    {
        $store = DB::table('stores')->where('id', $order->store_id)->first();
        $body = "Hello,\n\nYour order {$order->reference} from ".($store->name ?? 'the store')." is ready.\n\nYour fulfillment code is: ".self::issue($order)."\n\nShow this code to the merchant when you collect your order or when your delivery is handed to you. Do not share it before then.\n\n— SabiCart";
        try {
            Mail::raw($body, fn ($m) => $m->to($order->email)->subject('Your order is ready — fulfillment code'));
        } catch (\Throwable $e) {
            Log::warning('fulfillment_code_email_failed', ['order' => $order->id, 'error' => get_class($e)]);
        }
    }

    // Emailed to the shopper when the merchant marks the order fulfilled —
    // the "where is my order?" answer without them having to ask.
    public static function sendFulfilledEmail(object $order): void
    {
        $store = DB::table('stores')->where('id', $order->store_id)->first();
        $track = ! empty($order->tracking_url) ? "\nTrack your delivery: {$order->tracking_url}\n" : '';
        $body = "Hello,\n\nGood news — your order {$order->reference} from ".($store->name ?? 'the store')." has been fulfilled.{$track}\nYou can check its status anytime by sending STATUS to the store on WhatsApp, or via ".url('/track/'.$order->reference)."\n\n— SabiCart";
        try {
            Mail::raw($body, fn ($m) => $m->to($order->email)->subject('Your order '.$order->reference.' is fulfilled'));
        } catch (\Throwable $e) {
            Log::warning('fulfilled_email_failed', ['order' => $order->id, 'error' => get_class($e)]);
        }
    }
}
