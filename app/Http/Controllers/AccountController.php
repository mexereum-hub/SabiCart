<?php

namespace App\Http\Controllers;

use App\Services\Mfa;
use App\Services\Totp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AccountController extends Controller
{
    public function form(Request $r)
    {
        abort_unless($r->user()->enabled, 403);
        $u = $r->user();
        $backupCount = $u->mfa_backup_codes ? count(json_decode((string) $u->mfa_backup_codes, true) ?: []) : 0;
        $deletionRequest = DB::table('deletion_requests')->where('user_id', $u->id)->orderByDesc('id')->first();

        return view('account', ['mfaEnabled' => (bool) $u->mfa_enabled_at, 'backupCount' => $backupCount, 'deletionRequest' => $deletionRequest]);
    }

    // Self-service deletion request — tracked with an owner and status; the
    // actual deletion is still performed manually by an administrator.
    public function requestDeletion(Request $r)
    {
        abort_unless($r->user()->enabled, 403);
        $u = $r->user();
        $v = $r->validate(['reason' => 'nullable|string|max:1000']);
        $open = DB::table('deletion_requests')->where('user_id', $u->id)->whereIn('status', ['pending'])->exists();
        if ($open) {
            return back()->withErrors(['deletion' => 'You already have a deletion request awaiting review.']);
        }
        DB::table('deletion_requests')->insert([
            'user_id' => $u->id,
            'store_id' => $u->store_id,
            'email' => $u->email,
            'reason' => $v['reason'] ?? null,
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('audit_logs')->insert(['actor_id' => $u->id, 'store_id' => $u->store_id, 'action' => 'account.deletion_requested', 'created_at' => now(), 'updated_at' => now()]);

        return back()->with('message', 'Deletion request received. Our team will review it and confirm what can be deleted — see the request status below.');
    }

    public function change(Request $r)
    {
        abort_unless($r->user()->enabled, 403);
        $v = $r->validate(['current_password' => 'required|string', 'password' => 'required|string|min:12|max:128|confirmed']);
        if (! Hash::check($v['current_password'], $r->user()->password)) {
            return back()->withErrors(['current_password' => 'Current password is incorrect.']);
        }$r->user()->forceFill(['password' => Hash::make($v['password'])])->save();
        $r->session()->regenerate();
        DB::table('audit_logs')->insert(['actor_id' => $r->user()->id, 'store_id' => $r->user()->store_id, 'action' => 'account.password_changed', 'created_at' => now(), 'updated_at' => now()]);

        return back()->with('message', 'Password changed.');
    }

    public function mfaSetup(Request $r)
    {
        abort_unless($r->user()->enabled, 403);
        if ($r->user()->mfa_enabled_at) {
            return back()->with('message', 'Two-factor authentication is already enabled.');
        }
        $secret = Totp::secret();
        $r->session()->put('mfa_pending_secret', $secret);

        return view('mfa-setup', ['secret' => $secret, 'uri' => Totp::provisioningUri($secret, $r->user()->email)]);
    }

    public function mfaConfirm(Request $r)
    {
        abort_unless($r->user()->enabled, 403);
        $u = $r->user();
        if ($u->mfa_enabled_at) {
            return back()->with('message', 'Two-factor authentication is already enabled.');
        }
        $secret = $r->session()->get('mfa_pending_secret');
        abort_unless($secret, 404);
        $v = $r->validate(['code' => 'required|digits:6']);
        $step = Totp::verify($secret, $v['code']);
        if ($step === null) {
            return back()->withErrors(['code' => 'That code did not match. Check your authenticator app and try again.']);
        }
        $codes = Mfa::backupCodes();
        DB::table('users')->where('id', $u->id)->update([
            'mfa_secret' => Crypt::encryptString($secret),
            'mfa_enabled_at' => now(), 'mfa_last_step' => $step,
            'mfa_backup_codes' => json_encode(Mfa::backupCodeHashes($codes)),
            'updated_at' => now(),
        ]);
        $r->session()->forget('mfa_pending_secret');
        // The user just proved possession of the authenticator, so this session may pass the MFA gate.
        $r->session()->put('mfa_passed', true);
        DB::table('audit_logs')->insert(['actor_id' => $u->id, 'store_id' => $u->store_id, 'action' => 'account.mfa_enabled', 'created_at' => now(), 'updated_at' => now()]);

        return redirect('/account')->with('message', 'Two-factor authentication enabled. Save your backup codes now — they are shown only once.')->with('mfa_backup_codes', $codes);
    }

    public function mfaDisable(Request $r)
    {
        abort_unless($r->user()->enabled, 403);
        $u = $r->user();
        abort_unless($u->mfa_enabled_at, 404);
        $v = $r->validate(['current_password' => 'required|string', 'code' => 'required|string|max:20']);
        if (! Hash::check($v['current_password'], $u->password)) {
            return back()->withErrors(['current_password' => 'Current password is incorrect.']);
        }
        if (! Mfa::authenticate($u, $v['code'])) {
            return back()->withErrors(['code' => 'Invalid authentication code. Try again or use a backup code.']);
        }
        DB::table('users')->where('id', $u->id)->update(['mfa_secret' => null, 'mfa_enabled_at' => null, 'mfa_last_step' => null, 'mfa_backup_codes' => null, 'updated_at' => now()]);
        $r->session()->forget('mfa_passed');
        DB::table('audit_logs')->insert(['actor_id' => $u->id, 'store_id' => $u->store_id, 'action' => 'account.mfa_disabled', 'created_at' => now(), 'updated_at' => now()]);

        return back()->with('message', 'Two-factor authentication disabled.');
    }
}
