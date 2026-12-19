<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class Paystack
{
    // Live keys are always allowed; test keys only when APP_ENV=local so a
    // test key can never process real money if it leaks onto the server.
    public static function keyAllowed(?string $key): bool
    {
        return (bool) $key && (str_starts_with($key, 'sk_live_') || (config('app.env') === 'local' && str_starts_with($key, 'sk_test_')));
    }

    public static function key(?string $key): string
    {
        if (! self::keyAllowed($key)) {
            throw new RuntimeException('A Paystack LIVE secret key is required (test keys work only when APP_ENV=local).');
        }

        return $key;
    }

    public static function request(string $key, string $method, string $path, array $data = []): array
    {
        $key = self::key($key);
        $pending = Http::withToken($key)->acceptJson()->timeout(12);
        $response = $method === 'GET' ? $pending->get('https://api.paystack.co'.$path) : $pending->post('https://api.paystack.co'.$path, $data);
        $json = $response->throw()->json();
        if (($json['status'] ?? false) !== true || ! isset($json['data'])) {
            throw new RuntimeException('Paystack request rejected.');
        }

        return $json['data'];
    }

    public static function valid(string $body, ?string $current, ?string $legacy, ?string $signing, ?string $key): bool
    {
        if ($current) {
            if (! $signing) {
                return false;
            }$parts = explode(',', $current);
            $time = null;
            $signatures = [];
            foreach ($parts as $p) {
                $p = trim($p);
                if (str_starts_with($p, 't=')) {
                    if ($time !== null) {
                        return false;
                    }$time = substr($p, 2);
                } elseif (str_starts_with($p, 'v1=')) {
                    $v = explode(':', substr($p, 3), 2);
                    if (count($v) === 2 && preg_match('/^whk_[a-zA-Z0-9_-]+$/', $v[0])) {
                        $signatures[] = $v[1];
                    }
                }
            }if (! $time || ! ctype_digit($time) || abs(time() - (int) $time) > 300) {
                return false;
            }$expected = hash_hmac('sha512', $time.'.'.$body, $signing);
            foreach ($signatures as $sig) {
                if (hash_equals($expected, $sig)) {
                    return true;
                }
            }

            return false;
        }

        return $key && $legacy && hash_equals(hash_hmac('sha512', $body, $key), $legacy);
    }

    public static function checkoutUrl(array $response, string $reference): string
    {
        $url = $response['authorization_url'] ?? '';
        $p = parse_url($url);
        if (($response['reference'] ?? '') !== $reference || ($p['scheme'] ?? '') !== 'https' || ($p['host'] ?? '') !== 'checkout.paystack.com') {
            throw new RuntimeException('Unexpected checkout response.');
        }

        return $url;
    }
}
