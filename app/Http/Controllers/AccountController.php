<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AccountController extends Controller {
 public function form(Request $r){abort_unless($r->user()->enabled,403);return view('account');}
 public function change(Request $r){abort_unless($r->user()->enabled,403);$v=$r->validate(['current_password'=>'required|string','password'=>'required|string|min:12|max:128|confirmed']);if(!Hash::check($v['current_password'],$r->user()->password))return back()->withErrors(['current_password'=>'Current password is incorrect.']);$r->user()->forceFill(['password'=>Hash::make($v['password'])])->save();$r->session()->regenerate();DB::table('audit_logs')->insert(['actor_id'=>$r->user()->id,'store_id'=>$r->user()->store_id,'action'=>'account.password_changed','created_at'=>now(),'updated_at'=>now()]);return back()->with('message','Password changed.');}
}
