<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

// Sendbox rate-quote client, written against the documented contract at
// https://docs.sendbox.co (verified 2026-12):
//
//   POST {base}/shipment_delivery_quote
//   Headers: Authorization: {access token}  (raw token, no Bearer prefix)
//   Body:    origin/destination address objects, weight (kg), dimension,
//            service_type=local, channel_code=api, items[], etc.
//   Reply:   201 with { "rates": [ { "fee", "name", "code", "currency",
//            "is_enabled", ... } ] } — fee is in NAIRA (major units).
//
// Access tokens are permanent keys issued at developers.sendbox.co — there is
// no sk_live_/sk_test_ prefix. Staging base URL:
// https://sandbox.staging.sendbox.co/shipping — use SENDBOX_BASE_URL to point
// at it; always sandbox-test a merchant key before enabling quotes.
//
// Customer payments still go through Paystack; Sendbox is used ONLY to
// calculate the delivery amount shown to the shopper at checkout. Any failure
// throws SendboxException so checkout falls back to the flat delivery_fee.
class Sendbox
{
    public const DEFAULT_BASE_URL = 'https://live.sendbox.co/shipping';

    public const STAGING_BASE_URL = 'https://sandbox.staging.sendbox.co/shipping';

    public static function keyAllowed(?string $key): bool
    {
        return trim((string) $key) !== '';
    }

    public static function configured(): bool
    {
        return self::keyAllowed(trim((string) config('services.sendbox.secret_key', '')));
    }

    public static function key(?string $key = null): string
    {
        $key = trim((string) ($key ?? config('services.sendbox.secret_key', '')));
        if (! self::keyAllowed($key)) {
            throw new \RuntimeException('A Sendbox access token is required (get one at developers.sendbox.co).');
        }

        return $key;
    }

    public static function baseUrl(): string
    {
        $base = trim((string) config('services.sendbox.base_url', self::DEFAULT_BASE_URL));

        return rtrim($base !== '' ? $base : self::DEFAULT_BASE_URL, '/');
    }

    // Quote the cheapest enabled Sendbox rate for a local NG shipment.
    //
    // $params:
    //   origin        array  Sendbox address object (merchant pickup address)
    //   destination   array  Sendbox address object (shopper delivery address)
    //   weight_kg     float  total parcel weight in kilograms
    //   total_value   float  declared shipment value in NAIRA (major units)
    //   currency      string shop currency — only NGN is quoted
    //
    // Returns: ['carrier' => 'Standard', 'amount' => 7500, 'currency' => 'NGN']
    //   (amount in kobo/subunits, converted from Sendbox's naira fee)
    public static function quote(array $params, ?string $key = null): array
    {
        $key = self::key($key);
        $origin = $params['origin'] ?? null;
        $destination = $params['destination'] ?? null;
        $weightKg = (float) ($params['weight_kg'] ?? 0);
        $totalValue = (float) ($params['total_value'] ?? 0);
        $currency = strtoupper((string) ($params['currency'] ?? 'NGN'));

        if (! is_array($origin) || ! is_array($destination) || $weightKg <= 0) {
            throw new SendboxException('Cannot quote: origin, destination and positive weight are required.', 400);
        }
        if ($currency !== 'NGN') {
            throw new SendboxException('Sendbox quotes are only available for NGN stores.', 400);
        }

        $payload = [
            'origin' => self::address($origin),
            'destination' => self::address($destination),
            'weight' => $weightKg,
            'dimension' => $params['dimension'] ?? ['length' => 10, 'width' => 10, 'height' => 10],
            'incoming_option' => 'pickup',
            'region' => 'NG',
            'service_type' => 'local',
            'package_type' => 'general',
            'total_value' => $totalValue,
            'currency' => 'NGN',
            'channel_code' => 'api',
            'pickup_date' => now()->toDateString(),
            'items' => [[
                'name' => 'Store order',
                'weight' => $weightKg,
                'quantity' => 1,
                'value' => $totalValue,
                'description' => 'Store order',
            ]],
            'service_code' => 'standard',
            'customs_option' => 'recipient',
        ];

        try {
            $response = Http::withHeaders(['Authorization' => $key])->acceptJson()
                ->timeout(10)->post(self::baseUrl().'/shipment_delivery_quote', $payload);
        } catch (ConnectionException $e) {
            throw new SendboxException('Sendbox could not be reached. Try again later.', 0, [], $e);
        } catch (\Throwable $e) {
            throw new SendboxException('Sendbox request failed: '.$e->getMessage(), 0, [], $e);
        }

        $json = $response->json();
        if (! $response->successful() || ! is_array($json)) {
            $message = is_array($json) && is_string($json['message'] ?? null) && $json['message'] !== ''
                ? $json['message']
                : 'Sendbox rejected the rate quote';
            throw new SendboxException($message, $response->status(), is_array($json) ? $json : []);
        }

        // Documented shape: { "rates": [ { fee, name, code, currency, is_enabled } ] }.
        // Tolerate a data-wrapped variant just in case.
        $rates = $json['rates'] ?? $json['data']['rates'] ?? null;
        if (! is_array($rates) || $rates === []) {
            throw new SendboxException('Sendbox returned no carriers for this route.', 404, $json);
        }

        $best = null;
        foreach ($rates as $q) {
            if (! is_array($q) || ($q['is_enabled'] ?? true) === false) {
                continue;
            }
            $feeNaira = (float) ($q['fee'] ?? 0);
            if ($feeNaira <= 0) {
                continue;
            }
            $amount = (int) round($feeNaira * 100); // naira -> kobo
            $carrier = (string) ($q['name'] ?? $q['code'] ?? 'Sendbox');
            if ($best === null || $amount < $best['amount']) {
                $best = ['carrier' => $carrier, 'amount' => $amount, 'currency' => ($q['currency'] ?? 'NGN')];
            }
        }

        if ($best === null) {
            throw new SendboxException('Sendbox returned no valid rate for this route.', 404, $json);
        }

        return $best;
    }

    // Normalize a partial address into the documented Sendbox shape. Unknown
    // fields are sent as null — the docs' own sample includes nulls, and the
    // API is expected to rate on state + weight for local shipments.
    private static function address(array $a): array
    {
        return [
            'first_name' => $a['first_name'] ?? null,
            'last_name' => $a['last_name'] ?? null,
            'name' => $a['name'] ?? null,
            'street' => $a['street'] ?? null,
            'street_line_2' => $a['street_line_2'] ?? null,
            'city' => $a['city'] ?? null,
            'state' => $a['state'] ?? null,
            'country' => $a['country'] ?? 'NG',
            'post_code' => $a['post_code'] ?? null,
            'email' => $a['email'] ?? null,
            'phone' => $a['phone'] ?? null,
            'lat' => $a['lat'] ?? null,
            'lng' => $a['lng'] ?? null,
        ];
    }
}
