@extends ('storefront.layout', ['title' => $store->name])
@section ('content')
    <section class="sf-profile" aria-labelledby="sf-store-name">
        <div class="sf-profile-identity">
            <span
                class="sf-avatar sf-avatar-lg"
                aria-hidden="true"
                >{{ mb_strtoupper(mb_substr($store->name, 0, 1)) }}</span
            >
            <div class="sf-profile-copy">
                <span class="sf-profile-tag">WhatsApp orders</span>
                <h1 id="sf-store-name">{{ $store->name }}</h1>
                <p>Browse the collection and send your order straight to the store.</p>
            </div>
        </div>
        <a class="sf-btn sf-profile-cta" href="#catalog">Browse products</a>
    </section>

    @if (\App\Services\Festive::active($store))
        @include ('storefront._seasonal-banner')
    @endif

    <form class="sf-search" method="get" action="{{ $shopUrl }}" role="search">
        <label class="sf-sr" for="sf-q">Search products</label>
        <input
            id="sf-q"
            type="search"
            name="q"
            value="{{ $q }}"
            placeholder="Search products"
            autocomplete="off"
            enterkeyhint="search"
        />
        @if ($cat !== '')
            <input type="hidden" name="cat" value="{{ $cat }}" />
        @endif
        @if ($sort !== '')
            <input type="hidden" name="sort" value="{{ $sort }}" />
        @endif
        <button type="submit">Search</button>
    </form>

    <nav class="sf-chips sf-sort-chips" aria-label="Sort products">
        <a
            class="{{ $sort === '' ? 'is-on' : '' }}"
            href="{{ $filterUrl(['sort' => '']) }}"
            >All</a
        >
        <a
            class="{{ $sort === 'new' ? 'is-on' : '' }}"
            href="{{ $filterUrl(['sort' => 'new']) }}"
            >New</a
        >
        <a
            class="{{ $sort === 'featured' ? 'is-on' : '' }}"
            href="{{ $filterUrl(['sort' => 'featured']) }}"
            >Featured</a
        >
    </nav>

    @if ($categories->isNotEmpty())
        <nav class="sf-chips" aria-label="Product categories">
            <a
                class="{{ $cat === '' ? 'is-on' : '' }}"
                href="{{ $filterUrl(['cat' => '']) }}"
                >All categories</a
            >
            @foreach ($categories as $category)
                <a
                    class="{{ $cat === $category ? 'is-on' : '' }}"
                    href="{{ $filterUrl(['cat' => $category]) }}"
                    >{{ $category }}</a
                >
            @endforeach
        </nav>
    @endif

    @if (! $cards)
        <div class="sf-empty" id="catalog">
            @if ($catalogEmpty)
                <h2>No products yet</h2>
                <p>This store hasn't added any products to its catalogue.</p>
            @else
                <h2>No products found</h2>
                <p>Try a different search or category.</p>
                @if ($q !== '' || $cat !== '' || $sort !== '')
                    <a class="sf-btn sf-btn-quiet" href="{{ $shopUrl }}"
                        >Clear filters</a
                    >
                @endif
            @endif
        </div>
    @else
        <section
            class="sf-catalog"
            id="catalog"
            aria-labelledby="sf-catalog-title"
        >
            <div class="sf-catalog-heading">
                <h2 id="sf-catalog-title">Products</h2>
                <span
                    >{{ $pagination->firstItem() }}–{{ $pagination->lastItem() }} of {{ $pagination->total() }} {{ $pagination->total() === 1 ? 'item' : 'items' }}</span
                >
            </div>
            <div
                class="sf-grid{{ count($cards) === 1 ? ' sf-grid-single' : '' }}"
            >
                @foreach ($cards as $card)
                    <a class="sf-card" href="{{ $card['url'] }}">
                        <div class="sf-card-media">
                            @if ($card['image'])
                                <img
                                    src="{{ url('/media/'.$card['image']) }}"
                                    alt=""
                                    loading="{{ $loop->first ? 'eager' : 'lazy' }}"
                                    fetchpriority="{{ $loop->first ? 'high' : 'auto' }}"
                                    decoding="async"
                                />
                            @else
                                <span class="sf-placeholder" aria-hidden="true"
                                    >Photo coming soon</span
                                >
                            @endif
                        </div>
                        <div class="sf-card-body">
                            <strong>{{ $card['product']->name }}</strong>
                            @if ($card['product']->featured)
                                <span class="sf-card-featured">Featured</span>
                            @endif
                            <span class="sf-price">
                                @if ($card['from'])
                                    <small>From</small>
                                @endif
                                {{ \App\Services\Money::format($card['price'], $store->currency) }}</span
                            >
                            <span
                                class="sf-meta"
                                >{{ $card['availability'] }}</span
                            >
                        </div>
                    </a>
                @endforeach
            </div>
        </section>
        @if ($pagination->hasPages())
            <nav class="sf-pager" aria-label="Product pages">
                @if ($pagination->onFirstPage())
                    <span class="sf-pager-off">← Newer</span>
                @else
                    <a href="{{ $pagination->previousPageUrl() }}">← Newer</a>
                @endif
                <span
                    >Page {{ $pagination->currentPage() }} of {{ $pagination->lastPage() }}</span
                >
                @if ($pagination->hasMorePages())
                    <a href="{{ $pagination->nextPageUrl() }}">Older →</a>
                @else
                    <span class="sf-pager-off">Older →</span>
                @endif
            </nav>
        @endif
    @endif
@endsection
