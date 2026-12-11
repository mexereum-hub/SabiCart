<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

// Resolve the number a shopper should message: the store's own WhatsApp display number
// read from Meta when possible, otherwise the owner's phone, with a leading 0 expanded
// to the country code implied by the store currency. The Meta lookup is cached per
// store so checkout-return and tracking requests do not each pay a Graph API round trip.
class StoreContact
{
    private const TTL_HIT = 3600;

    private const TTL_MISS = 300;

    public static function whatsapp(object $store): string
    {
        $digits = self::metaDigits($store);
        if ($digits === '') {
            $digits = self::ownerDigits($store);
        }
        if ($digits !== '' && str_starts_with($digits, '0')) {
            $cc = ['NGN' => '234', 'GHS' => '233', 'ZAR' => '27', 'KES' => '254'][strtoupper((string) $store->currency)] ?? '';
            if ($cc !== '') {
                $digits = $cc.substr($digits, 1);
            }
        }

        return $digits;
    }

    // Cached Meta display_phone_number. A hit is cached for an hour; an empty result
    // (API failure or no number) for five minutes so recovery is not delayed.
    private static function metaDigits(object $store): string
    {
        if (empty($store->phone_number_id) || empty($store->whatsapp_token)) {
            return '';
        }
        $key = 'store-contact:'.$store->id;
        $cached = Cache::get($key);
        if (is_string($cached)) {
            return $cached;
        }
        $digits = '';
        try {
            $version = config('services.meta.version');
            if (preg_match('/^v\d+\.\d+$/', $version)) {
                $token = Crypt::decryptString($store->whatsapp_token);
                $res = Http::withToken($token)->timeout(6)->get('https://graph.facebook.com/'.$version.'/'.$store->phone_number_id, ['fields' => 'display_phone_number']);
                $n = $res->json('display_phone_number');
                if (is_string($n)) {
                    $digits = preg_replace('/\D+/', '', $n);
                }
            }
        } catch (\Throwable $e) {
        }
        Cache::put($key, $digits, $digits !== '' ? now()->addSeconds(self::TTL_HIT) : now()->addSeconds(self::TTL_MISS));

        return $digits;
    }

    private static function ownerDigits(object $store): string
    {
        $owner = DB::table('users')->where('store_id', $store->id)->where('role', 'merchant')->orderBy('id')->first();

        return $owner && $owner->phone ? preg_replace('/\D+/', '', (string) $owner->phone) : '';
    }
}
