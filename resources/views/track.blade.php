@extends ('layout', ['title'=>'Track your order'])
@push ('head')
    <meta name="robots" content="noindex,nofollow" />
    <meta name="referrer" content="no-referrer" />
@endpush
@section ('content')
    <div class="login">
        <div class="eyebrow">ORDER TRACKING</div>
        <h1>Track your order</h1>
        <p>Enter the order number from your payment receipt or the WhatsApp message you received after paying.</p>
        <form method="get" action="/track" class="stack">
            <label
                >Order number<input
                    name="reference"
                    value="{{ $reference }}"
                    maxlength="120"
                    placeholder="ord…"
                    autocomplete="off"
                    spellcheck="false"
                    required
            /></label>
            <button type="submit">Check status</button>
        </form>
        @if ($note)
            <div class="error" role="alert">{{ $note }}</div>
        @endif
        @if ($order)
            <div class="notice" role="status">
                <strong>{{ $store->name }}</strong><br />
                Order {{ $order->reference }} · {{ \App\Services\Money::format((int)$order->amount,$order->currency) }}
            </div>
            <p>Payment: <span class="badge">{{ $order->payment_status }}</span> · Fulfillment: <span class="badge">{{ $order->fulfillment_status }}</span></p>
            @if ($order->payment_status === 'cancelled')
                <p class="muted">This order was cancelled before payment completed. If you think this is a mistake, message the store on WhatsApp.</p>
            @elseif ($order->payment_status === 'refund_due')
                <p class="muted">Your payment was received after this order was cancelled. The store will contact you to arrange a refund or fulfillment.</p>
            @elseif ($order->payment_status !== 'paid')
                <p class="muted">We have not confirmed payment for this order yet. If you just paid, allow a moment and check again, or message the store on WhatsApp.</p>
            @endif
            @if ($order->tracking_url)
                <p>Tracking: <a href="{{ $order->tracking_url }}" target="_blank" rel="noopener noreferrer">Track your delivery</a></p>
            @endif
            @if ($order->proof_path)
                <h2>Delivery proof</h2>
                <p><img src="/track-proof/{{ $order->reference }}" alt="Delivery proof photo" style="max-width: 100%;
                        border-radius: 8px;" /></p>
            @endif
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
                            >{{ \App\Services\Money::format((int)($item['price']*$item['quantity']),$order->currency) }}</span
                        >
                    </div>
                @empty
                    <p class="muted">Item details are not available for this order. Message the store for a breakdown.</p>
                @endforelse
            </div>
            @if ($wa)
                <p class="muted">Need an update on delivery? Message {{ $store->name }} on WhatsApp.</p>
                <p><a class="button" href="{{ $wa }}" rel="noopener">Message the store on WhatsApp</a></p>
            @endif
        @endif
        <p class="muted"><a href="/track">Track another order</a></p>
    </div>
@endsection
