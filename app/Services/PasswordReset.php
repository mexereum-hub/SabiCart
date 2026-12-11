<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

// Self-service password recovery: a 6-digit code is emailed (and sent on the
// platform WhatsApp number when configured), valid for 60 minutes.
class PasswordReset
{
    public const TTL_MINUTES = 60;

    // Always resolves silently so the endpoint cannot reveal which emails exist.
    public function issue(string $email): void
    {
        $user = DB::table('users')->where('email', strtolower(trim($email)))->where('enabled', 1)->first();
        if (! $user) {
            return;
        }
        $code = sprintf('%06d', random_int(0, 999999));
        DB::table('users')->where('id', $user->id)->update([
            'password_reset_code' => Hash::make($code),
            'password_reset_expires_at' => now()->addMinutes(self::TTL_MINUTES),
            'password_reset_sent_at' => now(),
            'updated_at' => now(),
        ]);
        $this->email($user->email, $user->name ?? null, $code);
        $this->whatsapp($user->phone ?? null, $user->name ?? null, $code);
    }

    // Returns the user id when the code is valid and unexpired, else null.
    public function verify(string $email, string $code): ?int
    {
        $user = DB::table('users')->where('email', strtolower(trim($email)))->where('enabled', 1)->first();
        if (! $user || ! $user->password_reset_code || ! $user->password_reset_expires_at || now()->gt($user->password_reset_expires_at)) {
            return null;
        }
        if (! Hash::check(trim($code), $user->password_reset_code)) {
            return null;
        }

        return (int) $user->id;
    }

    public function clear(int $userId): void
    {
        DB::table('users')->where('id', $userId)->update(['password_reset_code' => null, 'password_reset_expires_at' => null, 'password_reset_sent_at' => null, 'updated_at' => now()]);
    }

    private function email(string $email, ?string $name, string $code): void
    {
        try {
            Mail::raw("Hello{$this->name($name)},\n\nYour SabiCart password reset code is {$code}.\n\nIt expires in ".self::TTL_MINUTES." minutes. If you did not request this, you can ignore this email — your password stays unchanged.\n\n— SabiCart", function ($m) use ($email) {
                $m->to($email)->subject('Your SabiCart password reset code');
            });
        } catch (\Throwable $e) {
            Log::warning('password_reset_email_failed', ['error' => get_class($e), 'detail' => mb_substr($e->getMessage(), 0, 300)]);
        }
    }

    private function whatsapp(?string $phone, ?string $name, string $code): void
    {
        $phone = trim((string) $phone);
        $id = (string) config('services.meta.platform_phone_number_id');
        $token = (string) config('services.meta.platform_token');
        $version = (string) config('services.meta.version', 'v24.0');
        if ($phone === '' || $token === '' || $id === '') {
            return;
        }
        $text = "Hello{$this->name($name)}, your SabiCart password reset code is {$code}. It expires in ".self::TTL_MINUTES.' minutes. If you did not request this, ignore this message.';
        try {
            Http::withToken($token)->timeout(12)->post('https://graph.facebook.com/'.$version.'/'.$id.'/messages', [
                'messaging_product' => 'whatsapp', 'to' => $phone, 'type' => 'text', 'text' => ['body' => $text],
            ]);
        } catch (\Throwable $e) {
            Log::warning('password_reset_whatsapp_failed', ['error' => get_class($e), 'detail' => mb_substr($e->getMessage(), 0, 300)]);
        }
    }

    private function name(?string $name): string
    {
        return $name ? ' '.$name : '';
    }
}
