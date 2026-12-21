@extends ("layout", ["title"=>"Verification"])
@section ("content")
    <div class="page-head">
        <div>
            <div class="eyebrow">PLATFORM</div>
            <h1>Verification (Korapay)</h1>
            <p>Merchant KYB/KYC provider settings.</p>
        </div>
    </div>
    <section id="verification-settings">
        <div class="section-head">
            <div>
                <h2>Verification (Korapay)</h2>
                <p>Used for merchant KYB (CAC) and KYC (BVN) checks. Customer and subscription payments stay on Paystack.</p>
            </div>
            <span
                class="badge"
                >{{ \App\Services\Korapay::configured() ? 'Configured' : 'Not configured' }}</span
            >
        </div>
        <p>
            @if (\App\Services\Korapay::configured())
                Korapay is connected. If the service is unavailable, onboarding
                saves the merchant's details and marks verification as
                <strong>pending</strong>
                for manual review in the store details below.
            @else
                Add a live Korapay secret key to run automatic checks. Until
                then, new verifications are saved as
                <strong>pending</strong>
                and can be approved manually in each store's details below.
            @endif
        </p>
        <form method="post" action="/admin/settings/korapay" class="form-grid">
            @csrf
            <label
                >Korapay live secret key<input
                    type="password"
                    name="korapay_key"
                    placeholder="{{ \App\Services\Korapay::configured() ? 'Enter a new key to replace the saved one' : 'sk_live_...' }}"
                    autocomplete="off"
                /><small
                    >Must start with sk_live_. Stored in .env as
                    KORAPAY_SECRET_KEY and never shown again.</small
                ></label
            >
            <div class="form-submit" style="align-items: flex-end">
                <button type="submit">
                    {{ \App\Services\Korapay::configured() ? 'Replace Korapay key' : 'Save Korapay key' }}
                </button>
            </div>
        </form>
    </section>
@endsection
