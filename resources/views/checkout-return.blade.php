@extends ('layout', ['title'=>'Order status'])
@section ('content')
    <div class="login">
        <div class="eyebrow">ORDER STATUS</div>
        @if ($paid)
            <h1>Payment confirmed</h1>
            <div class="notice" role="status">
                Order {{ $order->reference }} is paid. Your receipt is being
                sent to you on WhatsApp.
            </div>
        @elseif ($refundDue ?? false)
            <h1>Payment received — order was cancelled</h1>
            <div class="notice" role="status">
                Your payment for order {{ $order->reference }} was verified, but
                the order had already been cancelled. {{ $store->name }} will
                contact you to arrange a refund or fulfillment.
            </div>
        @else
            <h1>Confirming your payment</h1>
            <div class="error" role="alert">
                We have not confirmed payment for order {{ $order->reference }} yet.
                If you just paid, tap the WhatsApp button below and send the
                order number so the merchant can track it.
            </div>
        @endif
        <p>Order: <strong>{{ $order->reference }}</strong><br />Total: {{ \App\Services\Money::format((int)$order->amount,$order->currency) }}<br />Payment: {{ $order->payment_status }} · Fulfillment: {{ $order->fulfillment_status }}</p>
        @if ($wa)
            <p class="muted">Send this order number on WhatsApp so {{ $store->name }} can track your payment and delivery.</p>
            <p><a class="button" href="{{ $wa }}" rel="noopener">Return to WhatsApp with order number</a></p>
        @else
            <p class="muted">Return to your WhatsApp chat with {{ $store->name }} and send the order number above to track your order.</p>
        @endif
        <p class="muted">You can also <a href="/track?reference={{ urlencode($order->reference) }}">track this order any time</a> — no login needed.</p>
    </div>
@endsection
