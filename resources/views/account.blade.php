@extends ('layout', ['title'=>'Account'])
@section ('content')
    <div class="page-head">
        <div>
            <div class="eyebrow">ACCOUNT SECURITY</div>
            <h1>Account security</h1>
            <p>Choose a unique password of at least 12 characters.</p>
        </div>
    </div>
    @if (session('mfa_backup_codes'))
        <section>
            <h2>Save your backup codes</h2>
            <p>Each code works once if you lose access to your authenticator app. They are shown only now — store them somewhere safe.</p>
            <ul>
                @foreach (session('mfa_backup_codes') as $code)
                    <li><code>{{ $code }}</code></li>
                @endforeach
            </ul>
        </section>
    @endif
    <section>
        <h2>Two-factor authentication</h2>
        @if ($mfaEnabled)
            <p>Enabled. {{ $backupCount }} backup code{{ $backupCount===1?'':'s' }} remaining.</p>
            <form method="post" action="/account/mfa/disable" class="stack">
                @csrf
                <label
                    >Current password<input
                        name="current_password"
                        type="password"
                        autocomplete="current-password"
                        required /></label
                ><label
                    >Authentication or backup code<input
                        name="code"
                        autocomplete="one-time-code"
                        required /></label
                ><button class="quiet">
                    Disable two-factor authentication
                </button>
            </form>
        @else
            <p>Add a second step at sign-in using an authenticator app.</p>
            <p><a class="button" href="/account/mfa/setup">Set up two-factor authentication</a></p>
        @endif
    </section>
    <section>
        <h2>Change password</h2>
        <form method="post" action="/account" class="stack">
            @csrf
            <label
                >Current password<input
                    name="current_password"
                    type="password"
                    autocomplete="current-password"
                    required /></label
            ><label
                >New password<input
                    name="password"
                    type="password"
                    minlength="12"
                    maxlength="128"
                    autocomplete="new-password"
                    required /></label
            ><label
                >Confirm new password<input
                    name="password_confirmation"
                    type="password"
                    minlength="12"
                    maxlength="128"
                    autocomplete="new-password"
                    required /></label
            ><button>Change password</button>
        </form>
    </section>
@endsection
