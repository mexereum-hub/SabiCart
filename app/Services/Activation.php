<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class Activation
{
    // Issues a fresh code and returns it with per-channel delivery results so
    // callers can show the owner what actually happened (email / WhatsApp /
    // not-configured) instead of claiming a send that may have failed.
    public function issue(User $user): array
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $delivery = [
            'email' => $this->email($user, $code),
            'whatsapp' => $this->whatsapp($user, $code),
            'at' => now()->toIso8601String(),
        ];
        DB::table('users')->where('id', $user->id)->update([
            'activation_code' => Hash::make($code),
            'activation_expires_at' => now()->addDays(7),
            'activation_sent_at' => now(),
            'activation_delivery' => json_encode($delivery, JSON_THROW_ON_ERROR),
            'updated_at' => now(),
        ]);

        return ['code' => $code, 'delivery' => $delivery];
    }

    public function verify(User $user, string $code): bool
    {
        if (! $user->activation_code || ! $user->activation_expires_at || now()->greaterThan(Carbon::parse($user->activation_expires_at))) {
            return false;
        }
        if (! Hash::check($code, $user->activation_code)) {
            return false;
        }
        DB::table('users')->where('id', $user->id)->update(['activated_at' => now(), 'activation_code' => null, 'activation_expires_at' => null, 'activation_delivery' => null, 'updated_at' => now()]);

        return true;
    }

    private function email(User $user, string $code): bool
    {
        try {
            Mail::raw("Your SabiCart activation code is $code.\nIt expires in 7 days. Sign in and enter it to activate your store account.", fn ($m) => $m->to($user->email)->subject('Your SabiCart activation code'));

            return true;
        } catch (\Throwable $e) {
            Log::warning('activation_email_failed', ['user' => $user->id, 'error' => get_class($e)]);

            return false;
        }
    }

    // true = delivered, false = attempted and failed, null = not configured.
    private function whatsapp(User $user, string $code): ?bool
    {
        $id = config('services.meta.platform_phone_number_id');
        $token = config('services.meta.platform_token');
        $version = config('services.meta.version');
        if (! $user->phone || ! $id || ! $token || ! preg_match('/^v\d+\.\d+$/', (string) $version)) {
            return null;
        }
        try {
            Http::withToken($token)->timeout(12)->post('https://graph.facebook.com/'.$version.'/'.$id.'/messages', ['messaging_product' => 'whatsapp', 'to' => $user->phone, 'type' => 'text', 'text' => ['body' => "SabiCart: your activation code is $code. It expires in 7 days."]])->throw();

            return true;
        } catch (\Throwable $e) {
            Log::warning('activation_whatsapp_failed', ['user' => $user->id, 'error' => get_class($e)]);

            return false;
        }
    }
}
