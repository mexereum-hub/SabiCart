@extends ('storefront.layout', ['title' => 'Your cart'])
@section ('content')
    <a class="sf-back" href="{{ $shopUrl }}">← Continue shopping</a>
    <h1 class="sf-page-title">Your cart</h1>

    @if (! $lines)
        <div class="sf-empty">
            <h2>Your cart is empty</h2>
            <p>Add a few products and come back to check out.</p>
            <a class="sf-btn" href="{{ $shopUrl }}">Browse products</a>
        </div>
    @else
        <div class="sf-lines">
            @foreach ($lines as $line)
                <div class="sf-line">
                    <div class="sf-line-media">
                        @if ($line['image'])
                            <img
                                src="{{ url('/media/'.$line['image']) }}"
                                alt=""
                                loading="lazy"
                            />
                        @else
                            <span
                                class="sf-placeholder"
                                aria-hidden="true"
                                >{{ mb_strtoupper(mb_substr($line['name'], 0, 1)) }}</span
                            >
                        @endif
                    </div>
                    <div class="sf-line-info">
                        <strong>{{ $line['name'] }}</strong>
                        <span class="sf-line-price"
                            >{{ \App\Services\Money::format($line['price'], $store->currency) }} each</span
                        >
                        <div class="sf-line-actions">
                            <form
                                method="post"
                                action="{{ $shopUrl }}/cart/update"
                            >
                                @csrf
                                <input
                                    type="hidden"
                                    name="product_id"
                                    value="{{ $line['id'] }}"
                                />
                                <input
                                    type="hidden"
                                    name="qty"
                                    value="{{ $line['qty'] - 1 }}"
                                />
                                <button
                                    class="sf-step"
                                    type="submit"
                                    aria-label="Decrease quantity"
                                >
                                    −
                                </button>
                            </form>
                            <span
                                class="sf-line-qty"
                                aria-label="Quantity"
                                >{{ $line['qty'] }}</span
                            >
                            <form
                                method="post"
                                action="{{ $shopUrl }}/cart/update"
                            >
                                @csrf
                                <input
                                    type="hidden"
                                    name="product_id"
                                    value="{{ $line['id'] }}"
                                />
                                <input
                                    type="hidden"
                                    name="qty"
                                    value="{{ $line['qty'] + 1 }}"
                                />
                                <button
                                    class="sf-step"
                                    type="submit"
                                    aria-label="Increase quantity"
                                    @disabled ($line['qty'] >= $line['max'])
                                >
                                    +
                                </button>
                            </form>
                            <form
                                method="post"
                                action="{{ $shopUrl }}/cart/remove"
                            >
                                @csrf
                                <input
                                    type="hidden"
                                    name="product_id"
                                    value="{{ $line['id'] }}"
                                />
                                <button class="sf-remove" type="submit">
                                    Remove
                                </button>
                            </form>
                        </div>
                    </div>
                    <strong
                        class="sf-line-total"
                        >{{ \App\Services\Money::format($line['total'], $store->currency) }}</strong
                    >
                </div>
            @endforeach
        </div>

        <div class="sf-summary">
            <div>
                <span>Subtotal</span
                ><strong
                    >{{ \App\Services\Money::format($cartSubtotal, $store->currency) }}</strong
                >
            </div>
            @if ($cartPhysical && (int) $store->delivery_fee > 0)
                <div>
                    <span>Delivery, if chosen</span
                    ><span
                        >{{ \App\Services\Money::format((int) $store->delivery_fee, $store->currency) }}</span
                    >
                </div>
            @endif
            @if ($cartPhysical && \App\Services\Shipping::configured($store))
                <p class="sf-summary-note">Delivery available within {{ \App\Services\Shipping::coverageLabel($store) }}. Pickup is available from every state.</p>
            @endif
            <p class="sf-summary-note">Pickup or delivery and secure payment are confirmed in WhatsApp.</p>
            <form method="post" action="{{ $shopUrl }}/checkout">
                @csrf
                <button class="sf-btn sf-btn-lg sf-btn-wa">
                    <svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" fill="currentColor"><path d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5.1-1.3A10 10 0 1 0 12 2Zm0 18.2a8.2 8.2 0 0 1-4.2-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2Zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8-.2-.1-.4-.1-.6.1l-.8 1c-.1.2-.3.2-.5.1a6.7 6.7 0 0 1-3.3-2.9c-.3-.4 0-.5.1-.7l.4-.5c.1-.2.1-.3 0-.5l-.8-1.8c-.2-.5-.4-.4-.6-.4h-.5a1 1 0 0 0-.7.3c-.2.3-.9.9-.9 2.2s.9 2.5 1.1 2.7c.1.2 1.8 2.8 4.5 3.9 1.6.6 2.2.7 3 .6.5-.1 1.5-.6 1.7-1.2.2-.6.2-1.1.2-1.2 0-.1-.2-.2-.4-.3Z" /></svg>
                    Checkout on WhatsApp
                </button>
            </form>
            <p class="sf-summary-note">You will send a pre-filled cart message to {{ $store->name }}.</p>
        </div>
    @endif
@endsection
