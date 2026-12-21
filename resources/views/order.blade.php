@extends ('layout', ['title'=>'Order'])
@section ('content')
    <a class="back" href="{{ $isAdmin ? '/admin/orders' : '/merchant/orders' }}"
        >← Back to orders</a
    >
    <div class="page-head">
        <div>
            <div class="eyebrow">ORDER DETAIL</div>
            <h1>{{ $o->reference }}</h1>
            <p>{{ $s->name }} · created {{ $o->created_at }} · {{ \App\Services\Money::format((int)$o->amount,$o->currency) }}</p>
        </div>
        <span class="badge">{{ $o->payment_status }}</span>
    </div>
    <div class="columns">
        <section>
            <h2>Items</h2>
            <div class="compact-list">
                @forelse ($items as $item)
                    <div>
                        <span
                            ><strong>{{ $item['name'] }}</strong
                            ><small
                                >{{ $item['type'] }} · Qty {{ $item['quantity'] }}</small
                            ></span
                        ><span
                            >{{ \App\Services\Money::format((int)($item['price']*$item['quantity']),$o->currency) }}</span
                        >
                    </div>
                @empty
                    <p class="muted">No item details were recorded for this order.</p>
                @endforelse
                @if ((int)($o->discount??0)>0)
                    <div>
                        <span>Discount ({{ $o->coupon_code }})</span
                        ><span
                            >-{{ \App\Services\Money::format((int)$o->discount,$o->currency) }}</span
                        >
                    </div>
                @endif
                <div>
                    <span><strong>Total</strong></span
                    ><span
                        ><strong
                            >{{ \App\Services\Money::format((int)$o->amount,$o->currency) }}</strong
                        ></span
                    >
                </div>
                @if ((int)($o->commission_amount ?? 0) > 0)
                    <div>
                        <span
                            >SabiCart commission ({{ \App\Services\Billing::rateLabel((int)($o->commission_bps ?? 0)) }})</span
                        ><span
                            >-{{ \App\Services\Money::format((int)$o->commission_amount,$o->currency) }}</span
                        >
                    </div>
                    <div>
                        <span
                            ><strong
                                >{{ $isAdmin ? 'Merchant net' : 'Your net earnings' }}</strong
                            ></span
                        ><span
                            ><strong
                                >{{ \App\Services\Money::format((int)$o->amount - (int)$o->commission_amount,$o->currency) }}</strong
                            ></span
                        >
                    </div>
                @elseif ($isAdmin)
                    <div>
                        <span>Platform commission</span
                        ><span>None (subscription billing)</span>
                    </div>
                @endif
            </div>
            @if ($isAdmin && $items === [] && $o->items)
                <p class="subtle">Stored item data: {{ $o->items }}</p>
            @endif
        </section>
        <section>
            <h2>Fulfillment</h2>
            <p>{{ ucfirst($o->method) }} · {{ $o->fulfillment_status }}</p>
            <p><strong>Customer</strong><br />{{ $o->phone }}<br />{{ $o->email }}</p>
            @if ($o->address)
                <p><strong>Delivery address</strong><br />{{ $o->address }}</p>
            @endif
            @if ($o->delivery_state)
                <p><strong>Delivery state</strong><br />{{ $o->delivery_state }}</p>
            @endif
            @if ($o->method==='delivery' && $o->shipping_rate !== null)
                <p>
                    <strong>Delivery fee</strong
                    ><br />{{ \App\Services\Money::format((int) $o->shipping_rate, $o->currency) }}
                    @if ($o->shipping_carrier) ·{{ $o->shipping_carrier }} @endif
                    @if ($o->shipping_quoted !== null && (int) $o->shipping_quoted === 0)
                        ·standard rate (courier quote unavailable)
                    @endif
                </p>
            @endif
            @if ($isAdmin)
                <p class="muted">Read-only platform view. The store owner updates fulfillment.</p>
                @if ($o->payment_status==='pending')
                    @php ($expiry = \App\Services\OrderTransitions::reservationExpiry($o))
                    @if ($expiry)
                        <p class="muted">Stock is reserved until {{ $expiry->format('M j, Y H:i') }} — unpaid orders auto-cancel and release it.</p>
                    @endif
                    @if ((int)($o->checkout_attempts ?? 0) >= 5 && ! $o->checkout_url)
                        <p class="muted"><strong>Checkout could not be prepared.</strong> {{ $o->checkout_last_error ?: 'Paystack initialization failed after 5 attempts.' }} The platform can retry checkout for this order.</p>
                        <form
                            method="post"
                            action="/admin/orders/{{ $o->id }}/retry-checkout"
                            class="stack"
                            style="margin-top: 10px"
                            onsubmit="return confirm('Reset checkout attempts for {{ $o->reference }}? The worker will retry Paystack initialization on its next run.')"
                        >
                            @csrf
                            <button class="quiet" type="submit">
                                Retry checkout
                            </button>
                        </form>
                    @endif
                    <form
                        method="post"
                        action="/admin/orders/{{ $o->id }}/cancel"
                        class="stack"
                        onsubmit="
                            return confirm(
                                'Cancel this unpaid order and release its reserved stock? If the customer already paid, use Paystack instead.',
                            );
                        "
                    >
                        @csrf
                        <button class="quiet" type="submit">
                            Cancel order &amp; release stock
                        </button>
                    </form>
                @endif
                @if ($o->payment_status==='paid')
                    <form
                        method="post"
                        action="/admin/orders/{{ $o->id }}/receipt"
                        class="stack"
                        style="margin-top: 10px"
                    >
                        @csrf
                        <button class="quiet" type="submit">
                            Resend receipt via WhatsApp
                        </button>
                    </form>
                    <form
                        method="post"
                        action="/admin/orders/{{ $o->id }}/links"
                        class="stack"
                        style="margin-top: 10px"
                    >
                        @csrf
                        <button class="quiet" type="submit">
                            Resend download links
                        </button>
                    </form>
                @endif
                @if ($o->payment_status==='refund_due')
                    <p class="muted">
                        <strong>Late payment received.</strong> The customer
                        paid after this order was cancelled. Decide: honor the
                        order (back to paid, merchant fulfills) or mark it
                        refunded.
                    </p>
                    <form
                        method="post"
                        action="/admin/orders/{{ $o->id }}/honor"
                        class="stack"
                        style="margin-top: 10px"
                        onsubmit="return confirm('Honor the late payment on {{ $o->reference }}? The order becomes paid and a receipt is queued. Stock released at cancellation is not re-reserved — confirm availability first.')"
                    >
                        @csrf
                        <button class="quiet" type="submit">
                            Honor payment &amp; fulfill
                        </button>
                    </form>
                @endif
                @if (in_array($o->payment_status,['paid','disputed','refund_due'],true))
                    <form
                        method="post"
                        action="/admin/orders/{{ $o->id }}/refund"
                        class="stack"
                        style="margin-top: 10px"
                        onsubmit="return confirm('Mark {{ $o->reference }} as refunded? This is a local record only — issue the actual refund in Paystack. Downloads and WhatsApp updates lock immediately.')"
                    >
                        @csrf
                        <button class="quiet" type="submit">
                            Mark refunded
                        </button>
                    </form>
                @endif
            @elseif ($o->payment_status==='paid')
                <form
                    method="post"
                    action="/merchant/orders/{{ $o->id }}/status"
                    class="stack"
                >
                    @csrf
                    <label
                        >Status<select name="status">
                            @foreach (['new','packing','ready','dispatched','fulfilled'] as $v)
                                <option
                                    value="{{ $v }}"
                                    @selected ($o->fulfillment_status===$v)
                                >
                                    {{ ucfirst($v) }}
                                </option>
                            @endforeach</select
                    ></label>
                    @if ($physical ?? false)
                        <label
                            >Fulfillment code<input
                                name="code"
                                inputmode="numeric"
                                autocomplete="one-time-code"
                                maxlength="20"
                                placeholder="6-digit code from the customer"
                        /></label>
                        <p class="muted">Required to mark this physical order fulfilled. The customer receives the code by email when the order is marked ready.</p>
                    @endif
                    <button>Update status</button>
                </form>
                @if (($physical ?? false) && $o->payment_status==='paid')
                    <form
                        method="post"
                        action="/merchant/orders/{{ $o->id }}/code"
                        class="stack"
                        style="margin-top: 10px"
                    >
                        @csrf
                        <button class="quiet" type="submit">
                            Email fulfillment code to customer
                        </button>
                    </form>
                @endif
                <form
                    method="post"
                    action="/merchant/orders/{{ $o->id }}/notify"
                    class="stack"
                    style="margin-top: 10px"
                    onsubmit="return confirm('Send a WhatsApp order update to {{ $o->phone }} with the current status? Requires an approved template in Settings.')"
                >
                    @csrf
                    <button class="quiet" type="submit">
                        Send WhatsApp update
                    </button>
                </form>
                <form
                    method="post"
                    action="/merchant/orders/{{ $o->id }}/tracking"
                    class="stack"
                    style="margin-top: 10px"
                >
                    @csrf
                    <label
                        >Tracking link (https)<input
                            name="tracking_url"
                            type="url"
                            value="{{ $o->tracking_url }}"
                            placeholder="https://courier.example/track/123"
                            maxlength="500" /></label
                    ><button class="quiet">Save tracking link</button>
                </form>
                <form
                    method="post"
                    action="/merchant/orders/{{ $o->id }}/proof"
                    class="stack"
                    style="margin-top: 10px"
                    enctype="multipart/form-data"
                >
                    @csrf
                    <label
                        >Delivery proof photo<input
                            type="file"
                            name="proof"
                            accept="image/jpeg,image/png,image/webp"
                            required /></label
                    ><button class="quiet" type="submit">
                        {{ $o->proof_path ? 'Replace proof photo' : 'Upload proof photo' }}
                    </button>
                </form>
                @if ($o->proof_path)
                    <p class="muted">Proof photo on file — the customer sees it on the tracking page.</p>
                @endif
            @else
                @if ($o->payment_status==='refund_due')
                    <p class="muted">Payment was received after this order was cancelled. The platform will arrange a refund or contact you about fulfillment.</p>
                @else
                    <p class="muted">Fulfillment is locked until payment is verified.</p>
                @endif
                @if ($o->payment_status==='pending')
                    @php ($expiry = \App\Services\OrderTransitions::reservationExpiry($o))
                    @if ($expiry)
                        <p class="muted">Stock is reserved until {{ $expiry->format('M j, Y H:i') }} — unpaid orders auto-cancel and release it.</p>
                    @endif
                    @if ((int)($o->checkout_attempts ?? 0) >= 5 && ! $o->checkout_url)
                        <p class="muted"><strong>Checkout could not be prepared.</strong> {{ $o->checkout_last_error ?: 'Paystack initialization failed after 5 attempts.' }} Contact support and we will retry it for you.</p>
                    @endif
                    <form
                        method="post"
                        action="/merchant/orders/{{ $o->id }}/payment-link"
                        class="stack"
                        style="margin-top: 10px"
                        onsubmit="return confirm('Resend the Paystack payment link to {{ $o->phone }} on WhatsApp?')"
                    >
                        @csrf
                        <button class="quiet" type="submit">
                            Resend payment link
                        </button>
                    </form>
                @endif
            @endif
            <p class="muted">Courier booking and tracking are handled outside the app.</p>
            @if (! $isAdmin)
                <p
                    class="muted"
                    style="margin-top: 10px"
                >Problem with this order? <a href="/merchant/support?order_ref={{ $o->reference }}">Open a support case</a> — it links straight to {{ $o->reference }}.</p>
            @endif
        </section>
    </div>
@endsection
