@if ($store->status==='suspended')
    <div class="notice" role="alert">
        <strong>Your store is suspended.</strong> Your WhatsApp assistant is
        offline and you cannot start a new subscription.
        @if ($store->suspension_reason) Reason:{{ $store->suspension_reason }} @endif
        Contact the platform administrator if you believe this is a mistake.
    </div>
@endif
@if ($store->status!=='suspended' && !$shippingConfigured)
    <div class="notice" role="status">
        <strong>Delivery regions are not set.</strong> Shoppers from any state
        can currently choose delivery.
        <a href="/merchant/settings">Set your state</a> so checkout only accepts
        delivery orders from your state and the states you ship to. Pickup stays
        available everywhere.
    </div>
@endif
@if ($store->status!=='suspended' && in_array($store->verification_status ?? 'unverified', ['pending','failed'], true))
    <div class="notice" role="status">
        <strong
            >{{ $store->verification_status==='pending' ? 'Verification pending review.' : 'Verification needs attention.' }}</strong
        >
        @if ($store->verification_status==='pending')
            Manual review is asynchronous — you can keep selling, manage
            products and run ad campaigns while we review. The Verified badge
            appears after approval; payouts are checked by the platform before
            settlement either way.
        @else
            Fix your details and retry, or contact the platform team. You can
            keep selling meanwhile, but the Verified badge stays off until a
            check passes.
        @endif
        @if ($store->verification_message) {{ $store->verification_message }} @endif
        <a href="/merchant/onboarding#verification-retry"
            >Review verification</a
        >
    </div>
@endif
@include ('merchant._sponsored')
