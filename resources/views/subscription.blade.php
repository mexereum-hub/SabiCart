@extends ('layout', ['title'=>'Choose how to sell'])
@section ('content')
    <div class="page-head">
        <div>
            <div class="eyebrow">{{ strtoupper($store->name) }}</div>
            <h1>Choose how to sell on SabiCart</h1>
            <p>Pick a subscription plan or agree to SabiCart taking 3% on every order. Your dashboard unlocks as soon as either choice is active.</p>
        </div>
    </div>
    @if ($store->billing_model === 'commission' && $store->commission_agreed_at)
        <section>
            <h2>Current billing</h2>
            <p><strong>3% per order.</strong> You agreed on {{ $store->commission_agreed_at }}. SabiCart automatically takes 3% of each paid order; unpaid, cancelled and refunded orders are not charged. Choose a plan below if you would rather switch to a subscription.</p>
        </section>
    @endif
    @if ($billingPending)
        <section>
            <h2>Checkout pending</h2>
            <p>
                Reference {{ $billingPending->reference }} is awaiting
                confirmation.
                @if ($billingPending->checkout_url)
                    <a href="{{ $billingPending->checkout_url }}"
                        >Continue to Paystack checkout</a
                    >.
                @else
                    Ask the administrator to reconcile it before retrying.
                @endif
                <a
                    href="/merchant/subscription/callback?reference={{ $billingPending->reference }}"
                    >Check payment status</a
                >
            </p>
        </section>
    @endif
    <section>
        <h2>Available subscription plans</h2>
        @forelse ($plans as $plan)
            <form
                method="post"
                action="/merchant/subscription"
                class="plan-row"
            >
                @csrf
                <input
                    type="hidden"
                    name="plan_id"
                    value="{{ $plan->id }}"
                /><span
                    ><strong>{{ $plan->name }}</strong
                    ><small
                        >{{ \App\Services\Money::format((int)$plan->amount,$plan->currency) }} · {{ $plan->duration_months == 12 ? 'Yearly' : ($plan->duration_months == 1 ? 'Monthly' : 'Every '.$plan->duration_months.' months') }}</small
                    ></span
                ><button>Choose plan</button>
            </form>
        @empty
            <p class="empty">No plans are available for {{ $store->currency }}. Contact the platform administrator.</p>
        @endforelse
        @if ($subscription && $subscription->paid_until)
            <p class="muted">
                Current subscription: {{ $subscription->plan_name }} ({{ $subscription->cancel_at_period_end ? 'cancels' : $subscription->status }}),
                paid through {{ $subscription->paid_until }}.
                @if ($subscription->cancel_at_period_end)
                    It ends on that date — choose a plan to keep your store
                    running.
                @endif
            </p>
        @endif
    </section>
    @if ($pinUntil ?? null)
        <section>
            <h2>Free access active</h2>
            <p>
                <strong>Access PIN.</strong> Your store has free access until
                <strong>{{ $pinUntil }}</strong> — no subscription and no
                commission on sales while it lasts. You can still choose a plan
                below to extend access beyond that date.
            </p>
        </section>
    @endif
    <section>
        <h2>Have an access PIN?</h2>
        <p>Redeem a PIN from a campaign or promotion for free access — no subscription and no commission while it lasts. Access stacks on top of any plan or PIN time you already have.</p>
        <form method="post" action="/merchant/subscription/pin" class="stack">
            @csrf
            <label
                >Access PIN<input
                    name="pin"
                    placeholder="XXXX-XXXX-XXXX"
                    autocomplete="off"
                    required
            /></label>
            @error ('pin')
                <p class="error">{{ $message }}</p>
            @enderror
            <button class="quiet">Redeem PIN</button>
        </form>
    </section>
    <section id="commission">
        <h2>Or pay 3% on every order</h2>
        <p>No upfront payment. SabiCart automatically keeps 3% of each paid order and the remaining 97% is yours. Unpaid, cancelled and refunded orders carry no commission. You and the platform both see the commission and your net earnings in your dashboards.</p>
        @if ($subActive)
            <p class="muted">The 3% per-order option is available once your current subscription ends on {{ \Illuminate\Support\Carbon::parse($subscription->paid_until)->toFormattedDateString() }}.</p>
        @else
            <form
                method="post"
                action="/merchant/subscription/commission"
                class="stack"
            >
                @csrf
                <label class="check"
                    ><input type="checkbox" name="agree" value="1" required /> I
                    agree that SabiCart takes 3% commission on every paid
                    order.</label
                ><button>Agree &amp; activate with 3% commission</button>
            </form>
            <p class="muted">Example: on a {{ \App\Services\Money::format(50000, $store->currency) }} order, SabiCart's 3% is {{ \App\Services\Money::format(\App\Services\Billing::commission(50000), $store->currency) }} and you keep {{ \App\Services\Money::format(50000 - \App\Services\Billing::commission(50000), $store->currency) }}.</p>
        @endif
    </section>
@endsection
