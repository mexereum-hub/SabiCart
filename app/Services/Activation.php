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
    public function issue(User $user): string
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        DB::table('users')->where('id', $user->id)->update(['activation_code' => Hash::make($code), 'activation_expires_at' => now()->addDays(7), 'activation_sent_at' => now(), 'updated_at' => now()]);
        $this->email($user, $code);
        $this->whatsapp($user, $code);

        return $code;
    }

    public function verify(User $user, string $code): bool
    {
        if (! $user->activation_code || ! $user->activation_expires_at || now()->greaterThan(Carbon::parse($user->activation_expires_at))) {
            return false;
        }
        if (! Hash::check($code, $user->activation_code)) {
            return false;
        }
        DB::table('users')->where('id', $user->id)->update(['activated_at' => now(), 'activation_code' => null, 'activation_expires_at' => null, 'updated_at' => now()]);

        return true;
    }

    private function email(User $user, string $code): void
    {
        try {
            Mail::raw("Your SabiCart activation code is $code.\nIt expires in 7 days. Sign in and enter it to activate your store account.", fn ($m) => $m->to($user->email)->subject('Your SabiCart activation code'));
        } catch (\Throwable $e) {
            Log::warning('activation_email_failed', ['user' => $user->id, 'error' => get_class($e)]);
        }
    }

    private function whatsapp(User $user, string $code): void
    {
        $id = config('services.meta.platform_phone_number_id');
        $token = config('services.meta.platform_token');
        $version = config('services.meta.version');
        if (! $user->phone || ! $id || ! $token || ! preg_match('/^v\d+\.\d+$/', (string) $version)) {
            return;
        }
        try {
            Http::withToken($token)->timeout(12)->post('https://graph.facebook.com/'.$version.'/'.$id.'/messages', ['messaging_product' => 'whatsapp', 'to' => $user->phone, 'type' => 'text', 'text' => ['body' => "SabiCart: your activation code is $code. It expires in 7 days."]])->throw();
        } catch (\Throwable $e) {
            Log::warning('activation_whatsapp_failed', ['user' => $user->id, 'error' => get_class($e)]);
        }
    }
}
