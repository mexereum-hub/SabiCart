@extends ('storefront.layout', ['title' => $product->name])
@section ('content')
    <div class="sf-product-nav">
        <a class="sf-back" href="{{ $shopUrl }}">← Back to shop</a>
        <a
            class="sf-share"
            href="https://wa.me/?text={{ urlencode($product->name.' — '.\App\Services\Money::format($price, $store->currency).' '.url($shopUrl.'/p/'.$product->id)) }}"
            target="_blank"
            rel="noopener"
            >Share product</a
        >
    </div>

    <article class="sf-product">
        <div class="sf-gallery">
            @if ($images)
                <div
                    class="sf-gallery-main"
                    aria-label="{{ $product->name }} photos"
                >
                    @foreach ($images as $image)
                        <img
                            src="{{ url('/media/'.$image) }}"
                            alt="{{ $product->name }}"
                            loading="{{ $loop->first ? 'eager' : 'lazy' }}"
                        />
                    @endforeach
                </div>
                @if (count($images) > 1)
                    <p class="sf-gallery-hint">Swipe for more photos</p>
                @endif
            @else
                <div class="sf-gallery-main sf-gallery-empty">
                    <span
                        class="sf-placeholder"
                        aria-hidden="true"
                        >{{ mb_strtoupper(mb_substr($product->name, 0, 1)) }}</span
                    >
                </div>
            @endif
        </div>

        <div class="sf-product-info">
            @if ($product->category)
                <p class="sf-eyebrow">{{ $product->category }}</p>
            @endif
            <h1>{{ $product->name }}</h1>
            <div class="sf-product-price">
                @if ($hasVariants)
                    <small>From</small>
                @endif
                {{ \App\Services\Money::format($price, $store->currency) }}
            </div>
            <span
                class="sf-stock {{ $availability === 'Sold out' ? 'is-out' : '' }}"
                >{{ $availability }}</span
            >

            @if ($product->description)
                <p class="sf-desc">{{ $product->description }}</p>
            @endif

            @if ($hasVariants)
                @if ($variants)
                    <div class="sf-options">
                        <h2>Choose an option</h2>
                        @foreach ($variants as $option)
                            <form
                                class="sf-option"
                                method="post"
                                action="{{ $shopUrl }}/cart/add"
                            >
                                @csrf
                                <input
                                    type="hidden"
                                    name="product_id"
                                    value="{{ $option['product']->id }}"
                                />
                                <div class="sf-option-info">
                                    @if ($option['image'])
                                        <img
                                            src="{{ url('/media/'.$option['image']) }}"
                                            alt=""
                                            loading="lazy"
                                        />
                                    @else
                                        <span
                                            class="sf-placeholder sf-placeholder-sm"
                                            aria-hidden="true"
                                            >{{ mb_strtoupper(mb_substr($option['name'], 0, 1)) }}</span
                                        >
                                    @endif
                                    <span
                                        ><strong>{{ $option['name'] }}</strong
                                        ><small
                                            >{{ $option['availability'] }}</small
                                        ></span
                                    >
                                </div>
                                <span
                                    class="sf-option-price"
                                    >{{ \App\Services\Money::format($option['price'], $store->currency) }}</span
                                >
                                <label class="sf-qty-label"
                                    >Qty<input
                                        type="number"
                                        name="qty"
                                        value="1"
                                        min="1"
                                        max="{{ $option['max'] }}"
                                        inputmode="numeric"
                                /></label>
                                <button class="sf-btn" data-seasonal-chime>
                                    Add
                                </button>
                            </form>
                        @endforeach
                    </div>
                @else
                    <p class="sf-empty-inline">This product is sold out. Check back soon.</p>
                @endif
            @elseif ($buyable)
                <form
                    class="sf-add"
                    method="post"
                    action="{{ $shopUrl }}/cart/add"
                >
                    @csrf
                    <input
                        type="hidden"
                        name="product_id"
                        value="{{ $product->id }}"
                    />
                    <label class="sf-qty-label"
                        >Quantity<input
                            type="number"
                            name="qty"
                            value="1"
                            min="1"
                            max="{{ $max }}"
                            inputmode="numeric"
                    /></label>
                    <button class="sf-btn sf-btn-lg" data-seasonal-chime>
                        Add to cart
                    </button>
                </form>
            @else
                <p class="sf-empty-inline">This product is sold out. Check back soon.</p>
            @endif

            <ul class="sf-assurance">
                <li>Secure Paystack payment</li>
                <li>Pickup or delivery confirmed on WhatsApp</li>
            </ul>
        </div>
    </article>
@endsection
