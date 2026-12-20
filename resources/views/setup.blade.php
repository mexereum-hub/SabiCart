@extends ('layout', ['title'=>'First-run setup'])
@section ('content')
    <div class="setup">
        <div class="eyebrow">FIRST-RUN SETUP</div>
        <h1>Set up SabiCart</h1>
        <p>Create the platform administrator and enter the connection details below. This page disappears once a super administrator exists.</p>
        <form method="post" action="/setup" class="stack">
            @csrf
            <section>
                <div class="section-head"><h2>Administrator</h2></div>
                <div class="form-grid">
                    <label
                        >Name<input
                            type="text"
                            name="name"
                            value="{{ old('name') }}"
                            autocomplete="name"
                            required
                    /></label>
                    <label
                        >Email address<input
                            type="email"
                            name="email"
                            value="{{ old('email') }}"
                            autocomplete="username"
                            required
                    /></label>
                    <label
                        >Password<input
                            type="password"
                            name="password"
                            autocomplete="new-password"
                            required
                        /><small>At least 12 characters.</small></label
                    >
                    <label
                        >Confirm password<input
                            type="password"
                            name="password_confirmation"
                            autocomplete="new-password"
                            required
                    /></label>
                </div>
            </section>
            <section>
                <div class="section-head"><h2>Paystack</h2></div>
                <p>One platform key collects both subscription charges and customer order payments. Leave a field blank to keep the value already in <code>.env</code>.</p>
                <div class="form-grid">
                    <label
                        >Platform live secret key<input
                            type="text"
                            name="paystack_key"
                            value="{{ old('paystack_key') }}"
                            placeholder="sk_live_..."
                            autocomplete="off"
                        /><small>Must start with sk_live_.</small></label
                    >
                    <label
                        >Webhook signing secret<input
                            type="text"
                            name="paystack_webhook_secret"
                            value="{{ old('paystack_webhook_secret') }}"
                            placeholder="whsec_..."
                            autocomplete="off"
                    /></label>
                </div>
                <div class="subtle">
                    Paystack webhook URL: <code>{{ $paystack_url }}</code>
                </div>
            </section>
            <section>
                <div class="section-head">
                    <h2>Korapay (KYB / KYC verification)</h2>
                </div>
                <p>Used only to verify merchants' CAC numbers (KYB) and BVNs (KYC). Customer and subscription payments stay on Paystack. Leave blank to keep the value already in <code>.env</code>; a super administrator can also add or replace this key later from the admin dashboard.</p>
                <div class="form-grid">
                    <label
                        >Korapay live secret key<input
                            type="text"
                            name="korapay_key"
                            placeholder="sk_live_..."
                            autocomplete="off"
                        /><small
                            >Found in your Kora dashboard under API keys. Must
                            start with sk_live_.</small
                        ></label
                    >
                </div>
            </section>
            <section>
                <div class="section-head"><h2>Meta / WhatsApp</h2></div>
                <p>Used to verify WhatsApp webhooks and send platform messages. Leave a field blank to keep the value already in <code>.env</code>.</p>
                <div class="form-grid">
                    <label
                        >Meta app secret<input
                            type="text"
                            name="meta_app_secret"
                            value="{{ old('meta_app_secret') }}"
                            autocomplete="off"
                    /></label>
                    <label
                        >Meta verify token<input
                            type="text"
                            name="meta_verify_token"
                            value="{{ old('meta_verify_token') }}"
                            autocomplete="off"
                    /></label>
                    <label
                        >Meta API version<input
                            type="text"
                            name="meta_version"
                            value="{{ old('meta_version','v24.0') }}"
                            autocomplete="off"
                    /></label>
                </div>
                <div class="subtle">
                    WhatsApp callback URL: <code>{{ $whatsapp_url }}</code>
                </div>
            </section>
            <button type="submit">
                Create administrator and save settings
            </button>
        </form>
    </div>
@endsection
