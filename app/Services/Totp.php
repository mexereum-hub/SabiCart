<?php

namespace App\Services;

// RFC 6238 TOTP (SHA-1, 30s step, 6 digits) with RFC 4648 base32 secrets.
// No external dependencies: implemented directly so shared hosts need nothing extra.
class Totp
{
    public static function secret(): string
    {
        return self::base32Encode(random_bytes(20));
    }

    public static function provisioningUri(string $secret, string $account, string $issuer = 'SabiCart'): string
    {
        return 'otpauth://totp/'.rawurlencode($issuer.':'.$account).'?secret='.$secret.'&issuer='.rawurlencode($issuer).'&digits=6&period=30';
    }

    public static function code(string $secret, ?int $time = null): string
    {
        $counter = intdiv($time ?? time(), 30);
        $key = self::base32Decode($secret);
        $hash = hash_hmac('sha1', pack('N2', 0, $counter), $key, true);
        $offset = ord($hash[19]) & 0x0F;
        $value = unpack('N', substr($hash, $offset, 4))[1] & 0x7FFFFFFF;

        return str_pad((string) ($value % 1000000), 6, '0', STR_PAD_LEFT);
    }

    // Returns the matched 30s step counter, or null. Callers use the step for replay protection.
    public static function verify(string $secret, string $code, int $window = 1): ?int
    {
        $code = preg_replace('/\s+/', '', $code);
        if (! preg_match('/^\d{6}$/', $code)) {
            return null;
        }
        $counter = intdiv(time(), 30);
        for ($i = -$window; $i <= $window; $i++) {
            $step = $counter + $i;
            if (hash_equals(self::code($secret, $step * 30), $code)) {
                return $step;
            }
        }

        return null;
    }

    private static function base32Encode(string $data): string
    {
        $map = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $out = '';
        $bits = '';
        foreach (str_split($data) as $c) {
            $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
        }
        for ($i = 0; $i + 5 <= strlen($bits); $i += 5) {
            $out .= $map[bindec(substr($bits, $i, 5))];
        }

        return $out;
    }

    private static function base32Decode(string $input): string
    {
        $map = array_flip(str_split('ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'));
        $bits = '';
        $out = '';
        foreach (str_split(strtoupper($input)) as $c) {
            if (! isset($map[$c])) {
                continue;
            }$bits .= str_pad(decbin($map[$c]), 5, '0', STR_PAD_LEFT);
        }
        for ($i = 0; $i + 8 <= strlen($bits); $i += 8) {
            $out .= chr(bindec(substr($bits, $i, 8)));
        }

        return $out;
    }
}
