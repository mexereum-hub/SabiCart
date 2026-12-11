<?php

namespace App\Http\Controllers;

use App\Services\Mfa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MfaController extends Controller
{
    public function challenge(Request $r)
    {
        $u = $r->user();
        abort_unless($u?->enabled, 403);
        if (! $u->mfa_enabled_at || $r->session()->get('mfa_passed')) {
            return redirect($u->role === 'superadmin' ? '/admin' : '/merchant');
        }

        return view('mfa');
    }

    public function verify(Request $r)
    {
        $u = $r->user();
        abort_unless($u?->enabled && $u->mfa_enabled_at, 403);
        $v = $r->validate(['code' => 'required|string|max:20']);
        if (! Mfa::authenticate($u, $v['code'])) {
            return back()->withErrors(['code' => 'Invalid authentication code. Try again or use a backup code.'])->withInput();
        }
        $r->session()->put('mfa_passed', true);
        DB::table('audit_logs')->insert(['actor_id' => $u->id, 'store_id' => $u->store_id, 'action' => 'account.mfa_login', 'created_at' => now(), 'updated_at' => now()]);

        return redirect($u->role === 'superadmin' ? '/admin' : '/merchant');
    }
}
