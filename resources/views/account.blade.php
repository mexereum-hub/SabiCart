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
    <section>
        <h2>Delete account &amp; data</h2>
        @if ($deletionRequest)
            <p>
                Latest request:
                <span class="badge">{{ $deletionRequest->status }}</span>
                submitted {{ $deletionRequest->created_at }}.
                @if ($deletionRequest->status === 'pending')
                    Our team will review it and confirm what can be deleted —
                    see
                    <a href="/data-deletion">data deletion instructions</a>
                    for what may be retained.
                @elseif ($deletionRequest->handled_at)
                    Handled {{ $deletionRequest->handled_at }}
                    @if ($deletionRequest->note) —{{ $deletionRequest->note }}@endif
                    .
                @endif
            </p>
        @else
            <p>Request deletion of your personal information. The request is tracked and handled manually by our team — nothing is deleted automatically.</p>
            <form
                method="post"
                action="/account/deletion-request"
                class="stack"
            >
                @csrf
                <label
                    >Reason (optional)<textarea
                        name="reason"
                        maxlength="1000"
                        placeholder="Tell us what you would like deleted"
                    ></textarea>
                </label>
                @error ('deletion')
                    <p class="form-error">{{ $message }}</p>
                @enderror
                <button
                    class="quiet"
                    type="submit"
                    onclick="
                        return confirm(
                            'Submit a deletion request? Our team will review it before anything is deleted.',
                        );
                    "
                >
                    Request account deletion
                </button>
            </form>
        @endif
    </section>
@endsection
