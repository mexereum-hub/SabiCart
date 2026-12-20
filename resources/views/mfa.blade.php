@extends ('layout', ['title'=>'Two-factor verification'])
@section ('content')
    <div class="login">
        <div class="eyebrow">TWO-FACTOR AUTHENTICATION</div>
        <h1>Enter your authentication code</h1>
        <p>Open your authenticator app and enter the 6-digit code. Lost your device? Use one of your backup codes instead.</p>
        <form method="post" action="/mfa" class="stack">
            @csrf
            <label
                >Authentication code<input
                    name="code"
                    inputmode="numeric"
                    autocomplete="one-time-code"
                    required
                    autofocus /></label
            ><button type="submit">Verify</button>
        </form>
        <form method="post" action="/logout" style="margin-top: 12px">
            @csrf
            <button type="submit" class="quiet">Sign out</button>
        </form>
    </div>
@endsection
