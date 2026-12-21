@extends ('layout', ['title'=>'Activate account'])
@section ('content')
    <div class="login">
        <div class="eyebrow">ACCOUNT ACTIVATION</div>
        <h1>Enter your activation code</h1>
        <p>We sent a 6-digit code to your email{{ $phone ? ' and WhatsApp' : '' }}. Enter it below to activate your store account.</p>
        @if ($activationSentAt)
            <p class="muted">
                Last code sent {{ \Illuminate\Support\Carbon::parse($activationSentAt)->diffForHumans() }}.
                @if ($delivery)
                    @php
                        $sent = [];
                        if ($delivery['email'] ?? false) { $sent[] = 'email'; }
                        if (($delivery['whatsapp'] ?? null) === true) { $sent[] = 'WhatsApp'; }
                    @endphp
                    @if ($sent)
                        Delivery confirmed via {{ implode(' and ', $sent) }} — check spam/junk if you don't see it.
                    @else
                        Delivery could not be confirmed on any channel — use
                        resend below or contact the platform administrator.
                    @endif
                @endif
            </p>
        @endif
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
        <form
            method="post"
            action="/activate/resend"
            class="stack"
            style="margin-top: 12px"
        >
            @csrf
            <button class="quiet" type="submit">Resend activation code</button>
            @error ('resend')
                <p class="form-error">{{ $message }}</p>
            @enderror
        </form>
        <p class="muted">Still nothing? Check spam/junk, confirm the WhatsApp number on file is correct, or ask the platform administrator to send a new one manually.</p>
    </div>
    @if (\App\Services\SetupProgress::incomplete($steps))
        @include ('_setup-progress')
    @endif
@endsection
