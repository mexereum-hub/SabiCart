@extends ('layout', ['title'=>'Orders · '.$store->name])
@section ('content')
    <div class="page-head">
        <div>
            <div class="eyebrow">{{ strtoupper($store->name) }}</div>
            <h1>Orders</h1>
            <p>Payment and fulfillment are tracked separately. Book couriers manually.</p>
        </div>
        <a class="button" href="/merchant/orders/export">Export CSV</a>
    </div>
    @include ('merchant._notices')
    <section id="orders">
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
        @if ($orders->hasPages())
            <div class="pager">
                <span
                    >Page {{ $orders->currentPage() }} of {{ $orders->lastPage() }} &middot; {{ $orders->total() }} orders</span
                >
                <nav>
                    @if (!$orders->onFirstPage())
                        <a class="quiet" href="{{ $orders->previousPageUrl() }}"
                            >Previous</a
                        >
                    @endif
                    @if ($orders->hasMorePages())
                        <a class="quiet" href="{{ $orders->nextPageUrl() }}"
                            >Next</a
                        >
                    @endif
                </nav>
            </div>
        @endif
    </section>
@endsection
