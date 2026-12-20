@extends ('layout', ['title'=>'Set up two-factor authentication'])
@section ('content')
    <div class="login">
        <div class="eyebrow">TWO-FACTOR AUTHENTICATION</div>
        <h1>Set up an authenticator app</h1>
        <p>1. Open an authenticator app (Google Authenticator, Authy, 1Password…) and add an account manually.<br />2. Enter this key:<br /><code style="display: block; font-size: 18px; letter-spacing: 2px; padding: 10px; background: #f4f4f4; border-radius: 6px; margin: 8px 0">{{ $secret }}</code><br />3. Or paste this URI if your app supports it:<br /><code style="display: block; font-size: 12px; word-break: break-all; padding: 8px; background: #f4f4f4; border-radius: 6px; margin: 8px 0">{{ $uri }}</code><br />4. Enter the 6-digit code it shows to finish setup.</p>
        <form method="post" action="/account/mfa/confirm" class="stack">
            @csrf
            <label
                >Authentication code<input
                    name="code"
                    inputmode="numeric"
                    minlength="6"
                    maxlength="6"
                    autocomplete="one-time-code"
                    required /></label
            ><button type="submit">Enable two-factor authentication</button>
        </form>
        <p class="muted">You will receive one-time backup codes after enabling.</p>
    </div>
@endsection
