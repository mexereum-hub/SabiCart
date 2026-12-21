@extends ("layout", ["title"=>"Platform overview"])
@section ("content")
    <div class="page-head">
        <div>
            <div class="eyebrow">PLATFORM OPERATIONS</div>
            <h1>Platform overview</h1>
            <p>Onboard merchants and keep an eye on activity.</p>
        </div>
        <a class="button" href="/admin/stores#onboard">+ Onboard a store</a>
    </div>
    <div class="stats">
        <div><span>Stores</span><strong>{{ $storeCount }}</strong></div>
        <div><span>Orders</span><strong>{{ $orders }}</strong></div>
        <div><span>Paid orders</span><strong>{{ $paid }}</strong></div>
        <div>
            <span>Subscription revenue</span
            ><strong class="word">
                @forelse ($subscriptionRevenue as $c)
                    {{ \App\Services\Money::format((int)$c->total,$c->currency) }}
                    @if (!$loop->last) · @endif
                @empty
                    None yet
                @endforelse</strong
            ><small>Verified subscription charges</small>
        </div>
        <div>
            <span>Commission earned</span
            ><strong class="word">
                @forelse ($commissionRevenue as $c)
                    {{ \App\Services\Money::format((int)$c->total,$c->currency) }}
                    @if (!$loop->last) · @endif
                @empty
                    None yet
                @endforelse</strong
            ><small>3% of paid commission-plan orders</small>
        </div>
        <div>
            <span>Total platform earnings</span
            ><strong class="word">
                @forelse ($totalEarnings as $c)
                    {{ \App\Services\Money::format((int)$c->total,$c->currency) }}
                    @if (!$loop->last) · @endif
                @empty
                    None yet
                @endforelse</strong
            ><small>Subscriptions + order commission</small>
        </div>
        <div>
            <span>Webhook queue</span><strong>{{ $pendingEvents }}</strong
            ><small
                >{{ $failedEvents }} failed events · {{ $failedMessages->total() }} failed
                messages</small
            >
        </div>
    </div>
    <section id="orders">
        <h2>Recent orders across stores</h2>
        <p>Payment and fulfillment states; totals are not combined across currencies. <a href="/admin/orders">View all orders</a>.</p>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Store</th>
                        <th>Reference</th>
                        <th>Payment</th>
                        <th>Fulfillment</th>
                        <th>Total</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($recentOrders as $o)
                        <tr>
                            <td>{{ $o->store_name }}</td>
                            <td>
                                <a
                                    href="/admin/orders/{{ $o->id }}"
                                    >{{ $o->reference }}</a
                                >
                            </td>
                            <td>{{ $o->payment_status }}</td>
                            <td>{{ $o->fulfillment_status }}</td>
                            <td>
                                {{ \App\Services\Money::format((int)$o->amount,$o->currency) }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="empty">No orders yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($recentOrders->hasPages())
            <div class="pager">
                <span
                    >Page {{ $recentOrders->currentPage() }} of {{ $recentOrders->lastPage() }} · {{ $recentOrders->total() }} orders</span
                >
                <nav>
                    @if (!$recentOrders->onFirstPage())
                        <a
                            class="quiet"
                            href="{{ $recentOrders->previousPageUrl() }}"
                            >Previous</a
                        >
                    @endif
                    @if ($recentOrders->hasMorePages())
                        <a
                            class="quiet"
                            href="{{ $recentOrders->nextPageUrl() }}"
                            >Next</a
                        >
                    @endif
                </nav>
            </div>
        @endif
    </section>
    <section id="checkouts">
        <h2>Pending subscription checkouts</h2>
        <p>A pending checkout blocks that store's next subscription payment. Verify asks Paystack for the live status; mark failed only when the customer abandoned checkout.</p>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Store</th>
                        <th>Plan</th>
                        <th>Reference</th>
                        <th>Amount</th>
                        <th>Started</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($pendingCheckouts as $c)
                        <tr>
                            <td>{{ $c->id }}</td>
                            <td>{{ $c->store_name }}</td>
                            <td>{{ $c->plan_name }}</td>
                            <td>
                                <small>{{ $c->reference }}</small>
                                @if ($c->checkout_url)
                                    <br
                                    /><a
                                        href="{{ $c->checkout_url }}"
                                        target="_blank"
                                        rel="noopener"
                                        >checkout link</a
                                    >
                                @endif
                            </td>
                            <td>
                                {{ \App\Services\Money::format((int)$c->amount,$c->currency) }}
                            </td>
                            <td>{{ $c->created_at }}</td>
                            <td>
                                <form
                                    method="post"
                                    action="/admin/billing/{{ $c->id }}/verify"
                                    style="display: inline"
                                >
                                    @csrf
                                    <button class="quiet">Verify</button>
                                </form>
                                <form
                                    method="post"
                                    action="/admin/billing/{{ $c->id }}/fail"
                                    style="display: inline"
                                    onsubmit="
                                        return confirm(
                                            'Mark this checkout failed? Only do this if the customer did not pay — a real payment still activates on verify.',
                                        );
                                    "
                                >
                                    @csrf
                                    <button class="quiet">Mark failed</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="empty">
                                No pending checkouts.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($pendingCheckouts->hasPages())
            <div class="pager">
                <span
                    >Page {{ $pendingCheckouts->currentPage() }} of {{ $pendingCheckouts->lastPage() }} · {{ $pendingCheckouts->total() }} checkouts</span
                >
                <nav>
                    @if (!$pendingCheckouts->onFirstPage())
                        <a
                            class="quiet"
                            href="{{ $pendingCheckouts->previousPageUrl() }}"
                            >Previous</a
                        >
                    @endif
                    @if ($pendingCheckouts->hasMorePages())
                        <a
                            class="quiet"
                            href="{{ $pendingCheckouts->nextPageUrl() }}"
                            >Next</a
                        >
                    @endif
                </nav>
            </div>
        @endif
    </section>
    <section id="failed">
        <h2>Failed webhook events</h2>
        <p>Resolve the provider or configuration issue before retrying. No message contents are shown here.</p>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Type</th>
                        <th>Store</th>
                        <th>Attempts</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($failedList as $e)
                        <tr>
                            <td>{{ $e->id }}</td>
                            <td>{{ $e->kind }}</td>
                            <td>{{ $e->store_id ?? 'Platform' }}</td>
                            <td>{{ $e->attempts }}</td>
                            <td>
                                <form
                                    method="post"
                                    action="/admin/events/{{ $e->id }}/retry"
                                >
                                    @csrf
                                    <button class="quiet">Retry</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="empty">No failed events.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($failedList->hasPages())
            <div class="pager">
                <span
                    >Page {{ $failedList->currentPage() }} of {{ $failedList->lastPage() }} · {{ $failedList->total() }} events</span
                >
                <nav>
                    @if (!$failedList->onFirstPage())
                        <a
                            class="quiet"
                            href="{{ $failedList->previousPageUrl() }}"
                            >Previous</a
                        >
                    @endif
                    @if ($failedList->hasMorePages())
                        <a class="quiet" href="{{ $failedList->nextPageUrl() }}"
                            >Next</a
                        >
                    @endif
                </nav>
            </div>
        @endif
    </section>
    <section id="messages">
        <h2>Failed WhatsApp messages</h2>
        <p>Messages the worker could not deliver after 10 attempts. Requeue resets the attempt counter; messages outside the customer's 24-hour window expire instead of sending.</p>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Store</th>
                        <th>Customer</th>
                        <th>Attempts</th>
                        <th>Last tried</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($failedMessages as $m)
                        <tr>
                            <td>{{ $m->id }}</td>
                            <td>{{ $m->store_name }}</td>
                            <td>{{ $m->phone }}</td>
                            <td>{{ $m->attempts }}</td>
                            <td>{{ $m->updated_at }}</td>
                            <td>
                                <form
                                    method="post"
                                    action="/admin/messages/{{ $m->id }}/retry"
                                >
                                    @csrf
                                    <button class="quiet">Requeue</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="empty">
                                No failed messages.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($failedMessages->hasPages())
            <div class="pager">
                <span
                    >Page {{ $failedMessages->currentPage() }} of {{ $failedMessages->lastPage() }} · {{ $failedMessages->total() }} messages</span
                >
                <nav>
                    @if (!$failedMessages->onFirstPage())
                        <a
                            class="quiet"
                            href="{{ $failedMessages->previousPageUrl() }}"
                            >Previous</a
                        >
                    @endif
                    @if ($failedMessages->hasMorePages())
                        <a
                            class="quiet"
                            href="{{ $failedMessages->nextPageUrl() }}"
                            >Next</a
                        >
                    @endif
                </nav>
            </div>
        @endif
    </section>
@endsection
