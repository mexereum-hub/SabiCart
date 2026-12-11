<?php

namespace App\Http\Controllers;

use App\Services\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class ResetController extends Controller
{
    public function forgotForm()
    {
        return view('forgot');
    }

    public function forgot(Request $r)
    {
        $v = $r->validate(['email' => 'required|email|max:190']);
        (new PasswordReset)->issue($v['email']);

        return back()->with('message', 'If an account exists for that email, a reset code is on its way.');
    }

    public function resetForm()
    {
        return view('reset');
    }

    public function reset(Request $r)
    {
        $v = $r->validate([
            'email' => 'required|email|max:190',
            'code' => 'required|digits:6',
            'password' => 'required|string|min:12|max:128|confirmed',
        ]);
        $reset = new PasswordReset;
        $id = $reset->verify($v['email'], $v['code']);
        if (! $id) {
            return back()->withErrors(['code' => 'That reset code is invalid or has expired. Request a new one.'])->withInput($r->only('email'));
        }
        DB::table('users')->where('id', $id)->update([
            'password' => Hash::make($v['password']),
            'password_reset_code' => null, 'password_reset_expires_at' => null, 'password_reset_sent_at' => null,
            'updated_at' => now(),
        ]);
        $reset->clear($id);
        DB::table('audit_logs')->insert(['actor_id' => $id, 'store_id' => null, 'action' => 'account.password_reset', 'created_at' => now(), 'updated_at' => now()]);

        return redirect('/login')->with('message', 'Password updated. Sign in with your new password.');
    }
}
