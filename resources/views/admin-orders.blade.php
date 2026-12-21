@extends ('layout', ['title'=>'All orders'])
@section ('content')
    <div class="page-head">
        <div>
            <div class="eyebrow">PLATFORM</div>
            <h1>All orders</h1>
            <p>Every order across every store, newest first. Payment and fulfillment are tracked separately.</p>
        </div>
        <span
            ><a class="quiet" href="/admin/orders/export">Export CSV</a> ·
            <a class="quiet" href="/admin">Back to admin</a></span
        >
    </div>
    <form method="get" action="/admin/orders" class="stack">
        <div class="form-grid">
            <label
                >Search reference, phone or store<input
                    name="q"
                    value="{{ $q }}"
                    maxlength="80"
                    placeholder="ORD… or 234…" /></label
            ><label
                >Payment<select name="payment">
                    <option value="">Any</option>
                    <option value="pending" @selected ($payment==='pending')>
                        Pending
                    </option>
                    <option value="paid" @selected ($payment==='paid')>
                        Paid
                    </option>
                    <option value="disputed" @selected ($payment==='disputed')>
                        Disputed
                    </option>
                    <option value="refunded" @selected ($payment==='refunded')>
                        Refunded
                    </option>
                    <option
                        value="cancelled"
                        @selected ($payment==='cancelled')
                    >
                        Cancelled
                    </option>
                    <option
                        value="refund_due"
                        @selected ($payment==='refund_due')
                    >
                        Late payment
                    </option>
                </select></label
            ><label
                >Fulfillment<select name="fulfillment">
                    <option value="">Any</option>
                    @foreach (['new','packing','ready','dispatched','fulfilled'] as $f)
                        <option value="{{ $f }}" @selected ($fulfillment===$f)>
                            {{ ucfirst($f) }}
                        </option>
                    @endforeach</select></label
            ><label
                ><input
                    type="checkbox"
                    name="stale"
                    value="1"
                    @checked ($stale??false)
                />
                Pending older than 24h</label
            >
        </div>
        <div>
            <button type="submit">Filter</button>
            <a class="quiet" href="/admin/orders">Reset</a>
            @if ($staleCount>0)
                <a class="quiet" href="/admin/orders?stale=1"
                    >{{ $staleCount }} stale pending</a
                >
            @endif
        </div>
    </form>
    <section id="orders">
        <div class="table-wrap orders-table">
            <table>
                <thead>
                    <tr>
                        <th>Store</th>
                        <th>Reference</th>
                        <th>Customer</th>
                        <th>Payment</th>
                        <th>Fulfillment</th>
                        <th>Total</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($orders as $o)
                        <tr>
                            <td>{{ $o->store_name }}</td>
                            <td>
                                <strong>{{ $o->reference }}</strong
                                ><small>{{ $o->created_at }}</small>
                            </td>
                            <td>{{ $o->phone }}</td>
                            <td>
                                <span
                                    class="badge"
                                    >{{ $o->payment_status }}</span
                                >
                                @if ($o->payment_status==='pending'&&strtotime($o->created_at)<strtotime('-24 hours'))
                                    <span class="badge">stale</span>
                                @endif
                            </td>
                            <td>{{ $o->fulfillment_status }}</td>
                            <td>
                                {{ \App\Services\Money::format((int)$o->amount,$o->currency) }}
                                @if ((int)$o->commission_amount>0)
                                    <small
                                        >Commission {{ \App\Services\Money::format((int)$o->commission_amount,$o->currency) }} ·
                                        Net {{ \App\Services\Money::format((int)$o->amount-(int)$o->commission_amount,$o->currency) }}</small
                                    >
                                @endif
                            </td>
                            <td>
                                <a href="/admin/orders/{{ $o->id }}">View</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="empty">
                                No orders match this filter.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="order-cards">
            @forelse ($orders as $o)
                <a class="order-card" href="/admin/orders/{{ $o->id }}"
                    ><span class="oc-top"
                        ><strong>{{ $o->reference }}</strong
                        ><span class="badge">{{ $o->payment_status }}</span>
                        @if ($o->payment_status==='pending'&&strtotime($o->created_at)<strtotime('-24 hours'))
                            <span class="badge">stale</span>
                        @endif</span
                    ><span class="oc-meta"
                        ><span>{{ $o->store_name }}</span
                        ><span>{{ $o->fulfillment_status }}</span></span
                    ><span class="oc-meta"
                        ><span>{{ $o->phone }}</span
                        ><span>{{ $o->created_at }}</span></span
                    ><span class="oc-bottom"
                        ><span
                            >{{ \App\Services\Money::format((int)$o->amount,$o->currency) }}
                            @if ((int)$o->commission_amount>0) · commission{{ \App\Services\Money::format((int)$o->commission_amount,$o->currency) }}@endif</span
                        ><span class="oc-link">View →</span></span
                    ></a
                >
            @empty
                <p class="empty">No orders match this filter.</p>
            @endforelse
        </div>
        @if ($orders->hasPages())
            <div class="pager">
                <span
                    >Page {{ $orders->currentPage() }} of {{ $orders->lastPage() }} · {{ $orders->total() }} orders</span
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
