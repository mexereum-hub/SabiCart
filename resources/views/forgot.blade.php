@extends ('layout', ['title'=>'Reset password'])
@section ('content')
    <div class="login">
        <div class="eyebrow">PASSWORD RESET</div>
        <h1>Forgot your password?</h1>
        <p>Enter your account email and we will send you a 6-digit reset code.</p>
        @if (session('message'))
            <p class="muted">{{ session('message') }}</p>
        @endif
        <form method="post" action="/forgot" class="stack">
            @csrf
            <label
                >Email address<input
                    type="email"
                    name="email"
                    autocomplete="username"
                    value="{{ old('email') }}"
                    required /></label
            ><button type="submit">Send reset code</button>
        </form>
        <p class="muted">Remembered it? <a href="/login">Back to sign in</a>.</p>
    </div>
@endsection
