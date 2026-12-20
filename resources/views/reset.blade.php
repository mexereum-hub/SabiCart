@extends ('layout', ['title'=>'Choose a new password'])
@section ('content')
    <div class="login">
        <div class="eyebrow">PASSWORD RESET</div>
        <h1>Set a new password</h1>
        <p>Enter the 6-digit code we sent you, plus your new password.</p>
        <form method="post" action="/reset" class="stack">
            @csrf
            <label
                >Email address<input
                    type="email"
                    name="email"
                    autocomplete="username"
                    value="{{ old('email') }}"
                    required /></label
            ><label
                >Reset code<input
                    name="code"
                    inputmode="numeric"
                    minlength="6"
                    maxlength="6"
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
            ><button type="submit">Update password</button>
        </form>
        <p class="muted">No code yet? <a href="/forgot">Request a new one</a>.</p>
    </div>
@endsection
