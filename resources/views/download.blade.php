@extends ('layout', ['title'=>'Secure download'])
@push ('head')
    <meta name="robots" content="noindex,nofollow" />
    <meta name="referrer" content="no-referrer" />
@endpush
@section ('content')
    <div class="login">
        <div class="eyebrow">SECURE DOWNLOAD</div>
        <h1>Confirm it is you</h1>
        <p>This link is tied to a paid order. Enter the email address or WhatsApp number used at checkout to receive your file.</p>
        <form method="post" action="/download/{{ $token }}" class="stack">
            @csrf
            <label
                >Email or WhatsApp number<input
                    name="contact"
                    value="{{ old('contact') }}"
                    maxlength="190"
                    autocomplete="off"
                    spellcheck="false"
                    required
                    autofocus
            /></label>
            <button type="submit">Download file</button>
        </form>
        <p class="muted">Links expire 24 hours after purchase. Lost your link? Message the store on WhatsApp and send STATUS for fresh links.</p>
    </div>
@endsection
