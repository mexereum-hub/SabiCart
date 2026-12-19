<?php

namespace App\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

// TOTP second factor plus one-time backup codes. authenticate() accepts either
// a current authenticator code (with replay protection via mfa_last_step) or an
// unused backup code, which is consumed on use.
class Mfa
{
    public static function authenticate(object $user, string $input): bool
    {
        $input = trim($input);
        if (! empty($user->mfa_secret)) {
            try {
                $secret = Crypt::decryptString($user->mfa_secret);
            } catch (\Throwable) {
                $secret = null;
            }
            if ($secret) {
                $step = Totp::verify($secret, $input);
                if ($step !== null && $step > (int) ($user->mfa_last_step ?? -1)) {
                    DB::table('users')->where('id', $user->id)->update(['mfa_last_step' => $step, 'updated_at' => now()]);

                    return true;
                }
            }
        }

        return self::consumeBackupCode($user, $input);
    }

    public static function backupCodes(): array
    {
        $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789'; // no I,L,O,0,1
        $codes = [];
        for ($i = 0; $i < 8; $i++) {
            $c = '';
            for ($j = 0; $j < 8; $j++) {
                $c .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }$codes[] = substr($c, 0, 4).'-'.substr($c, 4);
        }

        return $codes;
    }

    public static function backupCodeHashes(array $codes): array
    {
        return array_map(fn ($c) => hash('sha256', self::normalizeBackup($c)), $codes);
    }

    private static function consumeBackupCode(object $user, string $input): bool
    {
        $codes = json_decode((string) ($user->mfa_backup_codes ?? ''), true);
        if (! is_array($codes) || $codes === []) {
            return false;
        }
        $norm = hash('sha256', self::normalizeBackup($input));
        foreach ($codes as $i => $hash) {
            if (hash_equals((string) $hash, $norm)) {
                unset($codes[$i]);
                DB::table('users')->where('id', $user->id)->update(['mfa_backup_codes' => json_encode(array_values($codes)), 'updated_at' => now()]);

                return true;
            }
        }

        return false;
    }

    private static function normalizeBackup(string $code): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code));
    }
}
