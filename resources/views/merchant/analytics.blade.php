@extends ('layout', ['title'=>'Analytics · '.$store->name])
@section ('content')
    <div class="page-head">
        <div>
            <div class="eyebrow">{{ strtoupper($store->name) }}</div>
            <h1>Analytics</h1>
            <p>Paid orders only — revenue, best sellers and fulfillment pace.</p>
        </div>
        <div>
            <span class="muted">Period:</span>
            @foreach ([7, 30, 90, 0] as $d)
                <a
                    class="button"
                    style="{{ $periodDays === $d ? 'font-weight:700' : '' }}"
                    href="/merchant/analytics?days={{ $d }}"
                    >{{ $d === 0 ? 'All time' : $d.' days' }}</a
                >
            @endforeach
        </div>
    </div>
    @include ('merchant._notices')
    <section id="analytics">
        <div class="columns">
            <section>
                <h3>Revenue by day <span class="muted">(14 days)</span></h3>
                <div class="bars">
                    @foreach ($analytics['bars'] as $bar)
                        <div
                            class="bar-col"
                            title="{{ $bar['day']->format('D d M') }}: {{ \App\Services\Money::format($bar['total'],$store->currency) }}"
                        >
                            <div
                                class="bar"
                                style="height:{{ $bar['pct'] }}%"
                            ></div>
                            <small>{{ $bar['day']->format('d') }}</small>
                        </div>
                    @endforeach
                </div>
            </section>
            <section>
                <h3>
                    Money in {{ $periodDays === 0 ? 'all time' : 'the last '.$periodDays.' days' }}
                </h3>
                <div class="compact-list">
                    <div>
                        <span>Gross sales (paid orders)</span
                        ><span
                            >{{ \App\Services\Money::format((int) $analytics['breakdown']['gross'], $store->currency) }}</span
                        >
                    </div>
                    <div>
                        <span>Coupon discounts</span
                        ><span
                            >-{{ \App\Services\Money::format((int) $analytics['breakdown']['discounts'], $store->currency) }}</span
                        >
                    </div>
                    <div>
                        <span>Delivery fees collected</span
                        ><span
                            >{{ \App\Services\Money::format((int) $analytics['breakdown']['delivery'], $store->currency) }}</span
                        >
                    </div>
                    <div>
                        <span>Ad-reward credits applied</span
                        ><span
                            >-{{ \App\Services\Money::format((int) $analytics['breakdown']['rewards'], $store->currency) }}</span
                        >
                    </div>
                    <div>
                        <span>SabiCart commission</span
                        ><span
                            >-{{ \App\Services\Money::format((int) $analytics['breakdown']['commission'], $store->currency) }}</span
                        >
                    </div>
                    <div>
                        <span><strong>Your net</strong></span
                        ><span
                            ><strong
                                >{{ \App\Services\Money::format((int) $analytics['breakdown']['net'], $store->currency) }}</strong
                            ></span
                        >
                    </div>
                    <div>
                        <span>Refunded in period</span
                        ><span
                            >{{ \App\Services\Money::format((int) $analytics['breakdown']['refunds'], $store->currency) }}</span
                        >
                    </div>
                    <div>
                        <span>Awaiting payout (all time)</span
                        ><span
                            >{{ \App\Services\Money::format((int) $analytics['breakdown']['outstanding'], $store->currency) }}</span
                        >
                    </div>
                    <div>
                        <span>Already settled (all time)</span
                        ><span
                            >{{ \App\Services\Money::format((int) $analytics['breakdown']['settled'], $store->currency) }}</span
                        >
                    </div>
                </div>
                <p class="muted">Gross is the total customers paid, including delivery. Discounts, delivery fees and ad-reward credits are the components inside it; net is gross minus commission. Settled/awaiting payout are cumulative — settlements are recorded by the platform, not per period.</p>
            </section>
            <section>
                <h3>
                    Top products
                    <span class="muted"
                        >({{ $periodDays === 0 ? 'all time' : 'last '.$periodDays.' days' }},
                        paid orders)</span
                    >
                </h3>
                <div class="compact-list">
                    @forelse ($analytics['top'] as $tp)
                        <div>
                            <span>{{ $tp['name'] }}</span
                            ><span
                                >×{{ $tp['qty'] }} · {{ \App\Services\Money::format((int)$tp['revenue'],$store->currency) }}</span
                            >
                        </div>
                    @empty
                        <p class="muted">No paid orders yet.</p>
                    @endforelse
                </div>
                <h3>Storefront &amp; checkout</h3>
                <div class="compact-list">
                    <div>
                        <span>Storefront visits (7 days)</span
                        ><span>{{ $analytics['storefront7d'] }}</span>
                    </div>
                    <div>
                        <span>Orders awaiting payment</span
                        ><span>{{ $analytics['unpaidOrders'] }}</span>
                    </div>
                </div>
                <p class="muted">Visits count your public shop page and product pages. Unpaid orders are carts that reached checkout but were never paid — a high number vs. paid orders suggests payment-link or pricing friction.</p>
                <h3>Fulfillment</h3>
                @if ($analytics['fulfillment']->isEmpty())
                    <p class="muted">No paid orders yet.</p>
                @else
                    <p class="muted">
                        @foreach ($analytics['fulfillment'] as $f=>$c) {{ ucfirst($f) }}:{{ $c }}@if (!$loop->last) · @endif @endforeach
                    </p>
                    @if ($analytics['staleFulfillment'])
                        <p class="muted">Oldest unfinished paid order: {{ \Illuminate\Support\Carbon::parse($analytics['staleFulfillment'])->diffForHumans() }} ago.</p>
                    @endif
                @endif
            </section>
        </div>
    </section>
@endsection
