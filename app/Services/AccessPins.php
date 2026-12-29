<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

// Platform access PINs: admin-issued codes that grant a store free,
// commission-free selling access for a fixed duration. Codes are stored
// only as an HMAC lookup hash — the plaintext exists solely at creation
// (and in the optional email), never in the database.
class AccessPins
{
    // Unambiguous alphabet: no 0/O, 1/I/L so codes survive being read aloud
    // or copied from a WhatsApp message.
    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public static function normalize(string $code): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $code));
    }

    private static function lookup(string $normalized): string
    {
        return hash_hmac('sha256', $normalized, (string) config('app.key'));
    }

    // Returns ['code' => plaintext, 'lookup' => hash, 'prefix' => first 4].
    public static function generate(): array
    {
        $chars = '';
        for ($i = 0; $i < 12; $i++) {
            $chars .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }
        $code = substr($chars, 0, 4).'-'.substr($chars, 4, 4).'-'.substr($chars, 8, 4);
        $normalized = self::normalize($code);

        return ['code' => $code, 'lookup' => self::lookup($normalized), 'prefix' => substr($normalized, 0, 4)];
    }

    // Human-readable duration for admin lists and merchant messages.
    public static function durationLabel(int $hours): string
    {
        if ($hours % 168 === 0) {
            $w = intdiv($hours, 168);

            return $w.' week'.($w === 1 ? '' : 's');
        }
        if ($hours % 24 === 0) {
            $d = intdiv($hours, 24);

            return $d.' day'.($d === 1 ? '' : 's');
        }

        return $hours.' hour'.($hours === 1 ? '' : 's');
    }

    // Redeems a PIN for a store. Returns ['ok' => bool, 'message' => string,
    // 'access_until' => ?string, 'pin_id' => ?int]. Access stacks on top of
    // whatever the store already has: the new access_until is the later of
    // now, the store's paid subscription paid_until and its latest PIN
    // redemption, plus the PIN's duration.
    public static function redeem(object $store, object $user, string $code): array
    {
        $normalized = self::normalize($code);
        if (strlen($normalized) < 8) {
            return ['ok' => false, 'message' => 'That PIN is invalid or has expired.', 'access_until' => null, 'pin_id' => null];
        }
        $pin = DB::table('access_pins')->where('code_lookup', self::lookup($normalized))->where('active', 1)->first();
        if (! $pin || ($pin->expires_at && strtotime($pin->expires_at) <= time()) || ($pin->max_uses !== null && $pin->uses_count >= $pin->max_uses)) {
            return ['ok' => false, 'message' => 'That PIN is invalid or has expired.', 'access_until' => null, 'pin_id' => null];
        }
        $accessUntil = DB::transaction(function () use ($pin, $store, $user) {
            $locked = DB::table('access_pins')->where('id', $pin->id)->lockForUpdate()->first();
            if (! $locked || ($locked->max_uses !== null && $locked->uses_count >= $locked->max_uses)) {
                return null;
            }
            $base = time();
            $subUntil = DB::table('subscriptions')->where('store_id', $store->id)->where('status', 'active')->where('paid_until', '>', now())->value('paid_until');
            if ($subUntil) {
                $base = max($base, strtotime($subUntil));
            }
            $pinUntil = DB::table('pin_redemptions')->where('store_id', $store->id)->max('access_until');
            if ($pinUntil) {
                $base = max($base, strtotime($pinUntil));
            }
            $until = date('Y-m-d H:i:s', $base + $locked->duration_hours * 3600);
            DB::table('pin_redemptions')->insert(['access_pin_id' => $locked->id, 'store_id' => $store->id, 'user_id' => $user->id, 'access_until' => $until, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('access_pins')->where('id', $locked->id)->increment('uses_count');
            if (($store->status ?? '') === 'pending') {
                DB::table('stores')->where('id', $store->id)->update(['status' => 'active', 'updated_at' => now()]);
            }

            return $until;
        });
        if (! $accessUntil) {
            return ['ok' => false, 'message' => 'That PIN has just been fully used. Ask for another code.', 'access_until' => null, 'pin_id' => null];
        }

        return ['ok' => true, 'message' => '', 'access_until' => $accessUntil, 'pin_id' => $pin->id];
    }

    // Sends a freshly generated PIN by email. Returns true on success.
    public static function emailPin(string $email, string $code, int $durationHours, ?string $expiresAt, ?string $label): bool
    {
        $duration = self::durationLabel($durationHours);
        $body = "Hello,\n\nHere is your SabiCart access PIN:\n\n    {$code}\n\n"
            ."It gives your store free access for {$duration} — no subscription and no commission on sales while it lasts.\n"
            .($expiresAt ? "The PIN itself must be redeemed before {$expiresAt}.\n" : '')
            .($label ? "Campaign: {$label}\n" : '')
            ."\nTo use it: sign in to your SabiCart merchant account, open the billing page and enter the PIN.\n\n— SabiCart";
        try {
            Mail::raw($body, fn ($m) => $m->to($email)->subject('Your SabiCart access PIN'));

            return true;
        } catch (\Throwable $e) {
            Log::warning('access_pin_email_failed', ['error' => get_class($e)]);

            return false;
        }
    }
}
