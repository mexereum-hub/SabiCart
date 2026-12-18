<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

// Korapay Identity API client for Nigerian CAC (KYB) and BVN (KYC) checks.
// Keys are independent of Paystack: Paystack still collects payments, while
// Korapay only runs identity/business verification.
class Korapay
{
    public const DEFAULT_BASE_URL = 'https://api.korapay.com/merchant/api/v1';

    // Live keys are always allowed; test keys only when APP_ENV=local so a
    // test key can never run real verification on a live server.
    public static function keyAllowed(?string $key): bool
    {
        return (bool) $key && (str_starts_with($key, 'sk_live_') || (config('app.env') === 'local' && str_starts_with($key, 'sk_test_')));
    }

    public static function configured(): bool
    {
        return self::keyAllowed(trim((string) config('services.korapay.secret_key', '')));
    }

    public static function key(?string $key = null): string
    {
        $key = trim((string) ($key ?? config('services.korapay.secret_key', '')));
        if (! self::keyAllowed($key)) {
            throw new \RuntimeException('A Korapay LIVE secret key is required (test keys work only when APP_ENV=local).');
        }

        return $key;
    }

    public static function baseUrl(): string
    {
        $base = trim((string) config('services.korapay.base_url', self::DEFAULT_BASE_URL));

        return rtrim($base !== '' ? $base : self::DEFAULT_BASE_URL, '/');
    }

    public static function request(string $method, string $path, array $data = []): array
    {
        $key = self::key();
        $pending = Http::withToken($key)->acceptJson()->timeout(15);
        $url = self::baseUrl().$path;
        $response = $method === 'GET' ? $pending->get($url, $data) : $pending->post($url, $data);
        $json = $response->json();
        if (! $response->successful()) {
            $message = is_array($json) && is_string($json['message'] ?? null) && $json['message'] !== ''
                ? $json['message']
                : 'Korapay rejected the verification request';
            throw new KorapayException($message, $response->status(), is_array($json) ? $json : []);
        }
        if (! is_array($json)) {
            throw new KorapayException('Korapay returned an unexpected response.', 502);
        }
        if (($json['status'] ?? false) !== true) {
            $message = is_string($json['message'] ?? null) && $json['message'] !== ''
                ? $json['message']
                : 'Korapay rejected the verification request';
            // A 2xx body with status=false is a declined lookup (e.g. record
            // not found), not a transport failure.
            throw new KorapayException($message, 422, $json);
        }
        if (! isset($json['data']) || ! is_array($json['data'])) {
            throw new KorapayException('Korapay returned an unexpected response.', 502, $json);
        }

        return $json;
    }

    public static function verifyCac(string $cacNumber, ?string $registrationName = null): array
    {
        $payload = [
            'id' => $cacNumber,
            'registration_type' => substr($cacNumber, 0, 2),
            'verification_consent' => true,
        ];
        $name = trim((string) $registrationName);
        if ($name !== '') {
            $payload['registration_name'] = $name;
        }

        return self::request('POST', '/identities/ng/cac', $payload);
    }

    public static function verifyBvn(string $bvn, string $firstName, string $lastName, string $dateOfBirth): array
    {
        return self::request('POST', '/identities/ng/bvn', [
            'id' => $bvn,
            'verification_consent' => true,
            'validation' => [
                'first_name' => $firstName,
                'last_name' => $lastName,
                'date_of_birth' => $dateOfBirth,
            ],
        ]);
    }
}
