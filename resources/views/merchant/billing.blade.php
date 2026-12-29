@extends ('layout', ['title'=>'Billing · '.$store->name])
@section ('content')
    <div class="page-head">
        <div>
            <div class="eyebrow">{{ strtoupper($store->name) }}</div>
            <h1>Billing &amp; earnings</h1>
            <p>Choose a subscription plan or the 3% per-order commission plan. SabiCart collects customer payments and settles your net earnings offline.</p>
        </div>
    </div>
    @include ('merchant._notices')
    <section id="billing">
        <div class="columns">
            <section>
                <h3>Current plan</h3>
                @if ($store->billing_model==='commission' && $store->commission_agreed_at)
                    <p><strong>3% per order.</strong> Agreed {{ $store->commission_agreed_at }}. SabiCart takes 3% of each paid order; unpaid, cancelled and refunded orders are not charged.</p>
                @else
                    <p><strong>Subscription.</strong> Your plan unlocks the dashboard and carries no per-order commission.</p>
                @endif
                @if ($subscription)
                    <div class="subscription">
                        <strong>{{ $subscription->plan_name }}</strong
                        ><span class="badge">{{ $subscription->status }}</span
                        ><small
                            >Paid through {{ $subscription->paid_until ?? '—' }}</small
                        >
                    </div>
                    @if (in_array($subscription->provider_cancel_state ?? null, ['pending', 'unknown', 'failed', 'manual'], true))
                        <p class="muted">
                            @if ($subscription->provider_cancel_state === 'manual')
                                Cancellation is recorded locally, but no
                                provider subscription is linked yet — the
                                platform administrator must stop billing in
                                Paystack.
                            @else
                                Cancellation is recorded, but Paystack
                                {{ $subscription->provider_cancel_state === 'unknown' ? 'could not be reached to confirm it' : ($subscription->provider_cancel_state === 'failed' ? 'rejected the disable request' : 'has not confirmed it yet') }}.
                                We keep checking automatically.
                            @endif
                        </p>
                        @if ($subscription->provider_cancel_state !== 'manual')
                            <form
                                method="post"
                                action="/merchant/subscription/cancel-status"
                            >
                                @csrf
                                <button class="quiet">
                                    Check cancellation status
                                </button>
                            </form>
                        @endif
                    @elseif ($subscription->cancel_at_period_end)
                        <p class="muted">This subscription ends on {{ \Illuminate\Support\Carbon::parse($subscription->paid_until)->toFormattedDateString() }}. You keep full access until then.</p>
                    @elseif ($subscription->status==='active'&&$subscription->paid_until&&strtotime($subscription->paid_until)>time())
                        <form
                            method="post"
                            action="/merchant/subscription/cancel"
                            onsubmit="return confirm('End your subscription? You keep access until {{ \Illuminate\Support\Carbon::parse($subscription->paid_until)->toFormattedDateString() }} and will not be charged again.')"
                        >
                            @csrf
                            <button class="quiet">Cancel subscription</button>
                        </form>
                    @endif
                @elseif ($store->billing_model!=='commission')
                    <p class="empty">No subscription yet.</p>
                @endif
                @if ($pinUntil)
                    <p>
                        <strong>Access PIN.</strong> Free access until
                        <strong>{{ $pinUntil }}</strong> — no subscription and
                        no commission on sales while it lasts.
                    </p>
                @endif
                @if ($pinAccess->isNotEmpty())
                    <h3>PIN access history</h3>
                    <div class="compact-list">
                        @foreach ($pinAccess as $pa)
                            <div>
                                <span
                                    ><strong
                                        >{{ $pa->pin_label ?: 'Access PIN '.$pa->code_prefix }}</strong
                                    ><small
                                        >Redeemed {{ \Illuminate\Support\Carbon::parse($pa->created_at)->toFormattedDateString() }} · {{ \App\Services\AccessPins::durationLabel((int)$pa->duration_hours) }} access
                                        · {{ \Illuminate\Support\Carbon::parse($pa->access_until)->toFormattedDateString() }}</small
                                    ></span
                                ><span
                                    class="badge"
                                    >{{ strtotime($pa->access_until) > time() ? 'Active' : 'Expired' }}</span
                                >
                            </div>
                        @endforeach
                    </div>
                @endif
                <h3>Withdraw funds</h3>
                @php
                    $wd = $withdrawal;
                    $el = $wd['eligible'];
                    $payable = $el['net'] - $el['fee'];
                @endphp
                <p class="muted">Paid orders become withdrawable {{ \App\Services\Withdrawal::clearingHours() }} hours after payment. Each withdrawal carries a flat {{ \App\Services\Money::format($el['fee'], $store->currency) }} transfer fee; the minimum payout after the fee is {{ \App\Services\Money::format($el['min'], $store->currency) }}.</p>
                @if ($wd['open'])
                    <div class="subscription">
                        <strong>Payout request #{{ $wd['open']->id }}</strong
                        ><span class="badge">Pending</span
                        ><small
                            >{{ \App\Services\Money::format((int) $wd['open']->net_kobo, $wd['open']->currency) }} · {{ $wd['open']->order_count }} orders
                            · requested {{ $wd['open']->created_at }}</small
                        >
                    </div>
                    <form
                        method="post"
                        action="/merchant/payouts/{{ $wd['open']->id }}/cancel"
                        onsubmit="
                            return confirm(
                                'Cancel this payout request? Its orders become withdrawable again.',
                            );
                        "
                    >
                        @csrf
                        <button class="quiet">Cancel request</button>
                    </form>
                @else
                    <div class="compact-list">
                        <div>
                            <span>Withdrawable now</span
                            ><span
                                ><strong
                                    >{{ \App\Services\Money::format($el['net'], $store->currency) }}</strong
                                >
                                <small
                                    >{{ $el['count'] }} order{{ $el['count'] === 1 ? '' : 's' }} ·
                                    fee {{ \App\Services\Money::format($el['fee'], $store->currency) }}</small
                                ></span
                            >
                        </div>
                        @if ($el['clearing_count'] > 0)
                            <div>
                                <span
                                    >Still in clearing ({{ \App\Services\Withdrawal::clearingHours() }}h)</span
                                ><span
                                    >{{ \App\Services\Money::format($el['clearing_net'], $store->currency) }} · {{ $el['clearing_count'] }} order{{ $el['clearing_count'] === 1 ? '' : 's' }}</span
                                >
                            </div>
                        @endif
                    </div>
                    @error ('payout')
                        <p class="error">{{ $message }}</p>
                    @enderror
                    @if ($el['count'] > 0 && $payable >= $el['min'])
                        <form method="post" action="/merchant/payouts/request">
                            @csrf
                            <button>
                                Request payout of {{ \App\Services\Money::format($payable, $store->currency) }}
                            </button>
                        </form>
                    @elseif ($el['count'] > 0)
                        <p class="muted">Your withdrawable balance is below the minimum payout after the transfer fee — keep selling to reach it.</p>
                    @else
                        <p class="empty">Nothing withdrawable yet.</p>
                    @endif
                @endif
                @if ($wd['history']->isNotEmpty())
                    <h3>Payout requests</h3>
                    <div class="compact-list">
                        @foreach ($wd['history'] as $wr)
                            <div>
                                <span
                                    ><strong>#{{ $wr->id }}</strong
                                    ><small
                                        >{{ $wr->created_at }} · {{ $wr->order_count }} orders
                                        · fee {{ \App\Services\Money::format((int) $wr->fee_kobo, $wr->currency) }}</small
                                    ></span
                                ><span
                                    >{{ \App\Services\Money::format((int) $wr->net_kobo, $wr->currency) }}
                                    <span
                                        class="badge"
                                        >{{ ucfirst($wr->status) }}</span
                                    ></span
                                >
                            </div>
                        @endforeach
                    </div>
                @endif
            </section>
            <section>
                <h3>Earnings</h3>
                <div class="compact-list">
                    <div>
                        <span>Gross sales (paid orders)</span
                        ><span
                            >{{ \App\Services\Money::format((int)$report['gross'],$store->currency) }}</span
                        >
                    </div>
                    <div>
                        <span>Coupon discounts</span
                        ><span
                            >-{{ \App\Services\Money::format((int)$report['discounts'],$store->currency) }}</span
                        >
                    </div>
                    <div>
                        <span>Delivery fees collected</span
                        ><span
                            >{{ \App\Services\Money::format((int)$report['delivery'],$store->currency) }}</span
                        >
                    </div>
                    <div>
                        <span>Ad-reward credits applied</span
                        ><span
                            >-{{ \App\Services\Money::format((int)$report['rewards'],$store->currency) }}</span
                        >
                    </div>
                    <div>
                        <span>Paid orders</span
                        ><span>{{ $report['orders'] }}</span>
                    </div>
                    <div>
                        <span>SabiCart commission (3%)</span
                        ><span
                            >-{{ \App\Services\Money::format((int)$commissionTotal,$store->currency) }}</span
                        >
                    </div>
                    <div>
                        <span>Refunded orders</span
                        ><span
                            >{{ \App\Services\Money::format((int)$report['refunds'],$store->currency) }}</span
                        >
                    </div>
                    <div>
                        <span><strong>Your net earnings</strong></span
                        ><span
                            ><strong
                                >{{ \App\Services\Money::format((int)$netTotal,$store->currency) }}</strong
                            ></span
                        >
                    </div>
                    <div>
                        <span>Awaiting payout</span
                        ><span
                            >{{ \App\Services\Money::format((int)$outstandingNet,$store->currency) }}</span
                        >
                    </div>
                    <div>
                        <span>Already settled</span
                        ><span
                            >{{ \App\Services\Money::format((int)$settledNet,$store->currency) }}</span
                        >
                    </div>
                </div>
                <p class="muted">Only paid orders count toward gross and net. Discounts, delivery fees and ad-reward credits are components inside the gross total. Refunded orders are listed separately and excluded from net. Commission is 3% of the order total, rounded to the nearest kobo. Payouts are made offline by the platform and recorded below — see the <a href="/payouts">Merchant Payouts &amp; Withdrawals</a> policy.</p>
                @if ($payouts->isNotEmpty())
                    <h3>Payout history</h3>
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Reference</th>
                                    <th>Kind</th>
                                    <th>Amount</th>
                                    <th>Orders</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($payouts as $p)
                                    <tr>
                                        <td>{{ $p->settled_at }}</td>
                                        <td>
                                            <code>{{ $p->reference }}</code>
                                        </td>
                                        <td>
                                            {{ $p->kind === 'adjustment' ? 'Adjustment' : 'Payout' }}
                                        </td>
                                        <td>
                                            {{ \App\Services\Money::format((int) $p->net_kobo, $p->currency) }}
                                        </td>
                                        <td>{{ $p->order_count ?: '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        </div>
        @if ($billingPending)
            <p>A previous subscription checkout is pending. Reference: {{ $billingPending->reference }}</p>
            @if ($billingPending->checkout_url)
                <p><a href="{{ $billingPending->checkout_url }}">Continue to Paystack checkout</a></p>
            @else
                <p>Ask the administrator to reconcile this reference before trying again.</p>
            @endif
        @endif
        @foreach ($plans as $plan)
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
                ><button class="quiet">
                    {{ $store->billing_model==='commission' ? 'Switch to plan' : 'Choose plan' }}
                </button>
            </form>
        @endforeach
        <p class="muted">Plan changes and cancellation require the platform administrator to reconcile with Paystack. Paying for a plan switches a commission store back to subscription billing.</p>
    </section>
@endsection
