@extends ('layout', ['title'=>'Sign in'])
@section ('content')
    <div class="login">
        <div class="eyebrow">MERCHANTS & PLATFORM ADMIN</div>
        <h1>Sign in to your workspace</h1>
        <p>Manage your stores, orders, and subscriptions in one place.</p>
        <form method="post" action="/login" class="stack">
            @csrf
            <label
                >Email address<input
                    type="email"
                    name="email"
                    autocomplete="username"
                    value="{{ old('email') }}"
                    required /></label
            ><label
                >Password<input
                    type="password"
                    name="password"
                    autocomplete="current-password"
                    required
            /></label>
            <div class="form-actions">
                <button type="submit">Sign in</button
                ><a class="button quiet" href="/forgot">Forgot password?</a>
            </div>
        </form>
        <p class="muted">Already ordered? <a href="/track">Track your order without signing in</a>.</p>
        <p class="muted">Access is created by the platform administrator.</p>
    </div>
@endsection
