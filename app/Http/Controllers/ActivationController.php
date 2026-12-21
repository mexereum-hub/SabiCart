<?php

namespace App\Http\Controllers;

use App\Services\Activation;
use App\Services\SetupProgress;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ActivationController extends Controller
{
    public function form(Request $r)
    {
        $u = $r->user();
        abort_unless($u->enabled && $u->role === 'merchant' && $u->store_id, 403);
        if ($u->activated_at) {
            return redirect($this->nextUrl($u));
        }
        $store = DB::table('stores')->where('id', $u->store_id)->first();
        $delivery = $u->activation_delivery ? json_decode((string) $u->activation_delivery, true) : null;

        return view('activate', [
            'phone' => $u->phone,
            'steps' => SetupProgress::steps($u, $store),
            'activationSentAt' => $u->activation_sent_at,
            'delivery' => is_array($delivery) ? $delivery : null,
        ]);
    }

    // Self-service resend for owners who never received the first code.
    // Throttled per route and per-send (a fresh code invalidates the old one,
    // so resends are capped to avoid mail/WhatsApp spam).
    public function resend(Request $r)
    {
        $u = $r->user();
        abort_unless($u->enabled && $u->role === 'merchant' && $u->store_id, 403);
        if ($u->activated_at) {
            return redirect($this->nextUrl($u));
        }
        if ($u->activation_sent_at && now()->diffInSeconds(Carbon::parse($u->activation_sent_at), false) < 60) {
            return back()->withErrors(['resend' => 'A code was sent less than a minute ago — check your inbox and spam folder first.']);
        }
        $issued = (new Activation)->issue($u);
        $channels = $this->channelSummary($issued['delivery']);

        return back()->with('message', 'A new activation code was issued and sent'.$channels.'. The previous code no longer works.');
    }

    private function channelSummary(array $delivery): string
    {
        $parts = [];
        if ($delivery['email'] ?? false) {
            $parts[] = 'by email';
        } elseif (array_key_exists('email', $delivery)) {
            $parts[] = 'email delivery failed';
        }
        $wa = $delivery['whatsapp'] ?? null;
        if ($wa === true) {
            $parts[] = 'on WhatsApp';
        } elseif ($wa === false) {
            $parts[] = 'WhatsApp delivery failed';
        }

        return $parts ? ' ('.implode(' and ', $parts).')' : '';
    }

    private function nextUrl(object $u): string
    {
        $store = DB::table('stores')->where('id', $u->store_id)->first(['onboarding_required', 'onboarded_at']);

        return $store && $store->onboarding_required && ! $store->onboarded_at ? '/merchant/onboarding' : '/merchant';
    }

    public function verify(Request $r)
    {
        $u = $r->user();
        abort_unless($u->enabled && $u->role === 'merchant' && $u->store_id, 403);
        if ($u->activated_at) {
            return redirect($this->nextUrl($u));
        }$v = $r->validate(['code' => 'required|digits:6']);
        if (! (new Activation)->verify($u, $v['code'])) {
            return back()->withErrors(['code' => 'That activation code is invalid or has expired.']);
        }DB::table('audit_logs')->insert(['actor_id' => $u->id, 'store_id' => $u->store_id, 'action' => 'account.activated', 'created_at' => now(), 'updated_at' => now()]);

        return redirect($this->nextUrl($u));
    }
}
