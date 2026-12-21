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
                for manual review below or in
                <a href="/admin/stores">store details</a
                >.
            @else
                Add a live Korapay secret key to run automatic checks. Until
                then, new verifications are saved as
                <strong>pending</strong>
                and can be approved manually below or in each store's details on
                the
                <a href="/admin/stores">Stores</a>
                page.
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
    <section>
        <div class="section-head">
            <div>
                <h2>Awaiting review</h2>
                <p>Stores with a pending or failed Korapay check. Approve once you have verified the business details — full submission data is in each store's details.</p>
            </div>
            <span class="badge"
                >{{ $pendingVerifications->count() }} store(s)</span
            >
        </div>
        @forelse ($pendingVerifications as $vs)
            <div class="card" style="margin-bottom: 10px">
                <div
                    class="row"
                    style="
                        justify-content: space-between;
                        align-items: center;
                        gap: 10px;
                        flex-wrap: wrap;
                    "
                >
                    <div>
                        <strong>{{ $vs->name }}</strong>
                        <span
                            class="badge"
                            >{{ $vs->verification_status }}</span
                        >
                        <p class="muted" style="margin: 4px 0 0">
                            {{ $vs->verification_type ? strtoupper($vs->verification_type) : 'No check submitted' }}
                            @if ($vs->business_name) ·{{ $vs->business_name }} @endif
                            @if ($vs->business_registration_number) · Reg:{{ $vs->business_registration_number }} @endif
                            @if ($vs->verification_checked_at) · checked{{ $vs->verification_checked_at }} @endif
                        </p>
                        @if ($vs->verification_message)
                            <p
                                class="muted"
                                style="margin: 4px 0 0"
                            >{{ $vs->verification_message }}</p>
                        @endif
                    </div>
                    <div style="display: flex; gap: 8px; align-items: center">
                        <a
                            class="quiet"
                            href="/admin/stores#store-{{ $vs->id }}"
                            >Details</a
                        >
                        <form
                            method="post"
                            action="/admin/stores/{{ $vs->id }}/verification/approve"
                            onsubmit="return confirm('Mark {{ $vs->name }} verification as verified?')"
                        >
                            @csrf
                            <button class="quiet">Approve</button>
                        </form>
                    </div>
                </div>
            </div>
        @empty
            <p class="muted">Nothing awaiting review — all submitted verifications are verified or unsubmitted.</p>
        @endforelse
    </section>
@endsection
