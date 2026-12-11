<?php

namespace App\Http\Controllers;

use App\Services\Activation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ActivationController extends Controller
{
    public function form(Request $r)
    {
        $u = $r->user();
        abort_unless($u->enabled && $u->role === 'merchant' && $u->store_id, 403);
        if ($u->activated_at) {
            return redirect('/merchant');
        }

return view('activate', ['phone' => $u->phone]);
    }

    public function verify(Request $r)
    {
        $u = $r->user();
        abort_unless($u->enabled && $u->role === 'merchant' && $u->store_id, 403);
        if ($u->activated_at) {
            return redirect('/merchant');
        }$v = $r->validate(['code' => 'required|digits:6']);
        if (! (new Activation)->verify($u, $v['code'])) {
            return back()->withErrors(['code' => 'That activation code is invalid or has expired.']);
        }DB::table('audit_logs')->insert(['actor_id' => $u->id, 'store_id' => $u->store_id, 'action' => 'account.activated', 'created_at' => now(), 'updated_at' => now()]);

        return redirect('/merchant');
    }
}
