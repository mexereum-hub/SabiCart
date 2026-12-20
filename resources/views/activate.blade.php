@extends ('layout', ['title'=>'Activate account'])
@section ('content')
    <div class="login">
        <div class="eyebrow">ACCOUNT ACTIVATION</div>
        <h1>Enter your activation code</h1>
        <p>We sent a 6-digit code to your email{{ $phone ? ' and WhatsApp' : '' }}. Enter it below to activate your store account.</p>
        <form method="post" action="/activate" class="stack">
            @csrf
            <label
                >Activation code<input
                    name="code"
                    inputmode="numeric"
                    minlength="6"
                    maxlength="6"
                    required /></label
            ><button type="submit">Activate account</button>
        </form>
        <p class="muted">Code expired or not received? Ask the platform administrator to send a new one.</p>
    </div>
@endsection
