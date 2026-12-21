@extends ('layout', ['title'=>$store->name])
@section ('content')
    <div class="page-head">
        <div>
            <div class="eyebrow">YOUR STORE</div>
            <h1>{{ $store->name }}</h1>
            <p>Products, orders, and fulfillment in one workspace.</p>
        </div>
        <a class="button" href="/merchant/products">+ Add product</a>
    </div>
    @include ('merchant._notices')
    @if (\App\Services\SetupProgress::incomplete($steps))
        @include ('_setup-progress')
    @endif
    <div class="stats">
        <div>
            <span>Store access</span
            ><strong class="word">{{ $store->status }}</strong
            ><small
                >{{ $store->billing_model==='commission' ? '3% per-order plan' : 'Subscription plan' }}</small
            >
        </div>
        <div><span>Products</span><strong>{{ $productTotal }}</strong></div>
        <div><span>Paid orders</span><strong>{{ $paidCount }}</strong></div>
        <div>
            <span>Paid sales</span
            ><strong
                class="word"
                >{{ \App\Services\Money::format((int)$paidTotal,$store->currency) }}</strong
            ><small>Total from paid orders</small>
        </div>
        <div>
            <span>SabiCart commission</span
            ><strong
                class="word"
                >{{ \App\Services\Money::format((int)$commissionTotal,$store->currency) }}</strong
            ><small
                >{{ $store->billing_model==='commission' ? '3% of paid orders' : 'No per-order commission on subscription' }}</small
            >
        </div>
        <div>
            <span>Your earnings</span
            ><strong
                class="word"
                >{{ \App\Services\Money::format((int)$netTotal,$store->currency) }}</strong
            ><small
                >Paid sales minus commission · {{ \App\Services\Money::format((int)$outstandingNet,$store->currency) }} awaiting
                payout</small
            >
        </div>
    </div>
    <section id="storefront">
        <div class="section-head">
            <div>
                <h2>Your storefront</h2>
                <p>A mobile shop page customers can open from WhatsApp, Instagram or a shared link. They browse, add to cart, then finish the order in your WhatsApp chat.</p>
            </div>
            <a
                class="button"
                href="{{ \App\Services\Storefront::link($store) }}"
                target="_blank"
                rel="noopener"
                >Open storefront</a
            >
        </div>
        <div class="storefront-link">
            <code
                id="storefront-url"
                >{{ \App\Services\Storefront::link($store) }}</code
            ><button
                class="quiet"
                type="button"
                data-copy="{{ \App\Services\Storefront::link($store) }}"
            >
                Copy link
            </button>
        </div>
        <p class="muted">Put this link in your WhatsApp Business profile, status, bio or product posts. Only visible products with stock (or digital items) appear in the shop. Checkout sends the cart back to your WhatsApp chat automatically.</p>
        <div class="verification-line">
            <span
                class="swatch"
                style="background:{{ \App\Services\StorefrontTheme::color($store) }}"
            ></span
            ><span
                >Storefront colour
                <strong
                    >{{ \App\Services\StorefrontTheme::color($store) }}</strong
                ></span
            ><span>·</span
            ><span
                >Verification
                <span
                    class="badge"
                    >{{ $store->verification_status ?: 'unverified' }}</span
                ></span
            ><a
                href="/merchant/onboarding"
                >{{ $store->onboarded_at ? 'Store setup &amp; verification' : 'Complete store setup' }}</a
            >
        </div>
    </section>
    @if ($ad ?? null)
        <section id="sponsored">
            <div class="section-head">
                <div>
                    <h2>Sponsored</h2>
                    <p>Featured partner offer — manage placement under Advertising.</p>
                </div>
            </div>
            <div class="sponsored-card">
                <div>
                    <span class="badge">Sponsored</span>
                    <strong>{{ $ad['title'] }}</strong>
                    @if ($ad['body'] ?? null)
                        <p>{{ $ad['body'] }}</p>
                    @endif
                </div>
                <a
                    class="button"
                    href="{{ $ad['destination_url'] }}"
                    target="_blank"
                    rel="noopener noreferrer sponsored"
                    >View offer</a
                >
            </div>
        </section>
    @endif
    <section id="orders">
        <div class="section-head">
            <div>
                <h2>Recent orders</h2>
                <p>Payment and fulfillment are tracked separately. Book couriers manually.</p>
            </div>
            <span
                ><a href="/merchant/orders">View all orders</a> ·
                <a href="/merchant/orders/export">Export CSV</a></span
            >
        </div>
        <div class="table-wrap orders-table">
            <table>
                <thead>
                    <tr>
                        <th>Reference</th>
                        <th>Payment</th>
                        <th>Fulfillment</th>
                        <th>Method</th>
                        <th>Total</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($orders as $o)
                        <tr>
                            <td>
                                <strong>{{ $o->reference }}</strong
                                ><small>{{ $o->created_at }}</small>
                            </td>
                            <td>
                                <span
                                    class="badge"
                                    >{{ $o->payment_status }}</span
                                >
                            </td>
                            <td>{{ $o->fulfillment_status }}</td>
                            <td>
                                {{ $o->method }}
                                @if ($o->delivery_state)
                                    <small>{{ $o->delivery_state }}</small>
                                @endif
                            </td>
                            <td>
                                {{ \App\Services\Money::format((int)$o->amount,$o->currency) }}
                                @if ((int)$o->commission_amount>0)
                                    <small
                                        >Commission {{ \App\Services\Money::format((int)$o->commission_amount,$o->currency) }}</small
                                    >
                                @endif
                            </td>
                            <td>
                                <a href="/merchant/orders/{{ $o->id }}">View</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="empty">
                                No orders yet. Connect WhatsApp and add a
                                product to start testing.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="order-cards">
            @forelse ($orders as $o)
                <a class="order-card" href="/merchant/orders/{{ $o->id }}"
                    ><span class="oc-top"
                        ><strong>{{ $o->reference }}</strong
                        ><span
                            class="badge"
                            >{{ $o->payment_status }}</span
                        ></span
                    ><span class="oc-meta"
                        ><span>{{ $o->created_at }}</span
                        ><span
                            >{{ $o->method }}
                            @if ($o->delivery_state) ·{{ $o->delivery_state }}@endif
                            · {{ $o->fulfillment_status }}</span
                        ></span
                    ><span class="oc-bottom"
                        ><span
                            >{{ \App\Services\Money::format((int)$o->amount,$o->currency) }}</span
                        ><span class="oc-link">View →</span></span
                    ></a
                >
            @empty
                <p class="empty">No orders yet. Connect WhatsApp and add a product to start testing.</p>
            @endforelse
        </div>
    </section>
    <script>
        document.addEventListener("click", function (e) {
            var b = e.target.closest("[data-copy]");
            if (!b) return;
            var done = function () {
                var t = b.textContent;
                b.textContent = "Copied";
                setTimeout(function () {
                    b.textContent = t;
                }, 1600);
            };
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard
                    .writeText(b.getAttribute("data-copy"))
                    .then(done, function () {});
            }
        });
    </script>
@endsection
