@extends('layout', ['title'=>'Account'])
@section('content')
<div class="page-head"><div><div class="eyebrow">ACCOUNT SECURITY</div><h1>Change password</h1><p>Choose a unique password of at least 12 characters.</p></div></div><section><form method="post" action="/account" class="stack">@csrf<label>Current password<input name="current_password" type="password" autocomplete="current-password" required></label><label>New password<input name="password" type="password" minlength="12" maxlength="128" autocomplete="new-password" required></label><label>Confirm new password<input name="password_confirmation" type="password" minlength="12" maxlength="128" autocomplete="new-password" required></label><button>Change password</button></form></section>
@endsection
