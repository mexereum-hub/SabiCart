@extends ('layout', ['title'=>'Analytics · '.$store->name])
@section ('content')
    <div class="page-head">
        <div>
            <div class="eyebrow">{{ strtoupper($store->name) }}</div>
            <h1>Analytics</h1>
            <p>Paid orders only — revenue, best sellers and fulfillment pace.</p>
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
                <h3>Top products</h3>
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
