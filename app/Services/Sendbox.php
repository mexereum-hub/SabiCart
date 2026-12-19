<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

// Sendbox rate-quote client. Sendbox is a Nigerian courier aggregator that
// returns quotes from multiple carriers (GIG, DHL, FedEx, Kwik, etc.), so the
// merchant can always ship via the cheapest option for a given route.
//
// Customer payments still go through Paystack; Sendbox is used ONLY to
// calculate the delivery amount shown to the shopper at checkout.
//
// NOTE: Verify the exact request/response shape against Sendbox's current API
// docs before going live. The quote() method below is written to a sensible
// normalized contract and throws a clear SendboxException on any error so the
// checkout gracefully falls back to the merchant's flat delivery_fee.
class Sendbox
{
    public const DEFAULT_BASE_URL = 'https://api.sendbox.ng/api/v1';

    // Live keys are always allowed; test keys only when APP_ENV=local so a
    // test key can never quote real shipments on a live server.
    public static function keyAllowed(?string $key): bool
    {
        return (bool) $key && (str_starts_with($key, 'sk_live_') || (config('app.env') === 'local' && str_starts_with($key, 'sk_test_')));
    }

    public static function configured(): bool
    {
        return self::keyAllowed(trim((string) config('services.sendbox.secret_key', '')));
    }

    public static function key(?string $key = null): string
    {
        $key = trim((string) ($key ?? config('services.sendbox.secret_key', '')));
        if (! self::keyAllowed($key)) {
            throw new \RuntimeException('A Sendbox LIVE secret key is required (test keys work only when APP_ENV=local).');
        }

        return $key;
    }

    public static function baseUrl(): string
    {
        $base = trim((string) config('services.sendbox.base_url', self::DEFAULT_BASE_URL));

        return rtrim($base !== '' ? $base : self::DEFAULT_BASE_URL, '/');
    }

    // Quote the cheapest delivery rate for a shipment.
    //
    // $params:
    //   origin_state        string   e.g. 'Lagos' (merchant's home state)
    //   destination_state   string   e.g. 'Ogun' (shopper's state)
    //   weight_grams        int      total parcel weight in grams
    //   dimensions_cm       array    ['length'=>..,'width'=>..,'height'=>..] optional
    //
    // Returns: ['carrier' => 'GIG', 'amount' => 15000, 'currency' => 'NGN']
    //   (amount in kobo/subunits)
    public static function quote(array $params, ?string $key = null): array
    {
        $key = self::key($key);
        $origin = Shipping::normalize((string) ($params['origin_state'] ?? ''));
        $destination = Shipping::normalize((string) ($params['destination_state'] ?? ''));
        $weight = (int) ($params['weight_grams'] ?? 0);

        if ($origin === null || $destination === null || $weight <= 0) {
            throw new SendboxException('Cannot quote: origin state, destination state and positive weight are required.', 400);
        }

        $payload = [
            'origin' => $origin,
            'destination' => $destination,
            'weight' => $weight,
            'weight_unit' => 'g',
        ];
        if (! empty($params['dimensions_cm'] ?? null)) {
            $payload['dimensions'] = $params['dimensions_cm'];
        }

        try {
            $response = Http::withToken($key)->acceptJson()->timeout(15)
                ->post(self::baseUrl().'/shipping/quote', $payload);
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

        // Sendbox may return a single quote or a list of carrier quotes.
        // Normalize both to a single cheapest quote.
        $quotes = isset($json['data']) && is_array($json['data']) ? $json['data'] : (is_array($json) ? [$json] : []);
        if ($quotes === []) {
            throw new SendboxException('Sendbox returned no carriers for this route.', 404, $json);
        }

        $best = null;
        foreach ($quotes as $q) {
            if (! is_array($q)) {
                continue;
            }
            $amount = (int) ($q['amount'] ?? $q['price'] ?? $q['rate'] ?? 0);
            $carrier = (string) ($q['carrier'] ?? $q['courier'] ?? $q['provider'] ?? 'Sendbox');
            if ($amount <= 0) {
                continue;
            }
            if ($best === null || $amount < $best['amount']) {
                $best = ['carrier' => $carrier, 'amount' => $amount, 'currency' => ($q['currency'] ?? 'NGN')];
            }
        }

        if ($best === null) {
            throw new SendboxException('Sendbox returned no valid rate for this route.', 404, $json);
        }

        return $best;
    }
}
