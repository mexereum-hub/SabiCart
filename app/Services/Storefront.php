<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

// Public storefront helpers: store handle resolution, WhatsApp handoff
// number lookup and single-use checkout tokens shared with the bot.
class Storefront
{
    // A storefront checkout token lives for two hours and is single-use.
    public const TOKEN_TTL = 7200;

    public static function resolve(string $handle): ?object
    {
        $handle = trim($handle);
        if ($handle === '') {
            return null;
        }
        $store = DB::table('stores')->where('slug', $handle)->first();
        if (! $store && ctype_digit($handle)) {
            $store = DB::table('stores')->where('id', (int) $handle)->first();
        }

        return $store ?: null;
    }

    public static function handle(object $store): string
    {
        return (string) ($store->slug ?: $store->id);
    }

    public static function link(object $store): string
    {
        return url('/s/'.self::handle($store));
    }

    // Unique, URL-safe store handle generated from the store name.
    public static function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = mb_substr(Str::slug($name) ?: 'store', 0, 60);
        $slug = $base;
        $n = 2;
        while (DB::table('stores')->where('slug', $slug)->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists()) {
            $slug = $base.'-'.$n++;
        }

        return $slug;
    }

    // The WhatsApp number shoppers are handed to at checkout. Prefer the
    // number the merchant saved; otherwise ask Meta for the number connected
    // to the store's phone_number_id and cache the answer for six hours.
    public static function whatsappNumber(object $store): ?string
    {
        $saved = self::digits((string) ($store->whatsapp_number ?? ''));
        if ($saved !== '') {
            return $saved;
        }

        $resolved = Cache::remember('storefront:wa:'.$store->id, now()->addHours(6), function () use ($store) {
            if (empty($store->phone_number_id) || empty($store->whatsapp_token)) {
                return null;
            }
            try {
                $version = (string) config('services.meta.version', 'v24.0');
                $response = Http::withToken(Crypt::decryptString((string) $store->whatsapp_token))
                    ->timeout(8)
                    ->get('https://graph.facebook.com/'.$version.'/'.$store->phone_number_id, ['fields' => 'display_phone_number']);
                $number = $response->ok() ? self::digits((string) ($response->json('display_phone_number') ?? '')) : '';
            } catch (\Throwable) {
                $number = '';
            }

            return $number !== '' ? $number : null;
        });

        return $resolved ?: null;
    }

    public static function digits(string $value): string
    {
        return (string) preg_replace('/\D+/', '', $value);
    }

    // Issue a short token carrying a normalized cart, bound to one store.
    public static function issueToken(object $store, array $cart): string
    {
        $token = Str::lower(Str::random(32));
        Cache::put(self::tokenKey($token), ['store' => (int) $store->id, 'cart' => $cart], now()->addSeconds(self::TOKEN_TTL));

        return $token;
    }

    // Single-use redemption: the token is pulled from cache, so a retry or a
    // forwarded message cannot replay the same cart.
    public static function redeemToken(string $token, object $store): ?array
    {
        $token = strtolower(trim($token));
        if (! preg_match('/^[a-z0-9]{16,64}$/', $token)) {
            return null;
        }
        $data = Cache::pull(self::tokenKey($token));
        if (! is_array($data) || (int) ($data['store'] ?? 0) !== (int) $store->id || ! is_array($data['cart'] ?? null)) {
            return null;
        }

        return $data['cart'];
    }

    private static function tokenKey(string $token): string
    {
        return 'storefront:token:'.$token;
    }
}
