<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <meta
        name="viewport"
        content="width=device-width, initial-scale=1, viewport-fit=cover"
    />
    <title>
        @yield ('title', $store->name)
        · {{ $store->name }}
    </title>
    <meta
        name="description"
        content="Shop {{ $store->name }} online, build a cart and finish your order on WhatsApp."
    />
    <meta name="theme-color" content="{{ $sfTheme['brand'] }}" />
    <meta name="mobile-web-app-capable" content="yes" />
    <link rel="manifest" href="{{ $shopUrl }}/manifest.webmanifest" />
    <link
        rel="icon"
        type="image/svg+xml"
        href="{{ asset('branding/sabicart-icon.svg') }}"
    />
    <link rel="alternate icon" href="{{ asset('favicon.ico') }}" />
    <link
        rel="stylesheet"
        href="{{ asset('storefront.css') }}?v={{ filemtime(public_path('storefront.css')) }}"
    />
    <link
        rel="stylesheet"
        href="{{ asset('xmas.css') }}?v={{ filemtime(public_path('xmas.css')) }}"
    />
    <style>
        :root {
            --sf-brand: {{ $sfTheme['brand'] }};
            --sf-brand-dark: {{ $sfTheme['brand_dark'] }};
            --sf-brand-soft: {{ $sfTheme['brand_soft'] }};
            --sf-brand-ink: {{ $sfTheme['brand_ink'] }};
            --sf-on-brand: {{ $sfTheme['on_brand'] }};
        }
    </style>
    @stack ('head')
</head>
<body>
    <header class="sf-header">
        <div class="sf-header-in">
            <a class="sf-brand" href="{{ $shopUrl }}">
                <span
                    class="sf-avatar"
                    aria-hidden="true"
                    >{{ mb_strtoupper(mb_substr($store->name, 0, 1)) }}</span
                >
                <span class="sf-brand-text"
                    ><strong>{{ $store->name }}</strong
                    ><small>Shop · pay on WhatsApp</small></span
                >
            </a>
            <a
                class="sf-cart-link"
                href="{{ $shopUrl }}/cart"
                aria-label="Cart, {{ $cartCount ?? 0 }} item{{ ($cartCount ?? 0) === 1 ? '' : 's' }}"
            >
                <svg viewBox="0 0 24 24" width="24" height="24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M6 7h12l-1.2 10.2a2 2 0 0 1-2 1.8H9.2a2 2 0 0 1-2-1.8L6 7Z" />
                    <path d="M9 7V5.5a3 3 0 0 1 6 0V7" />
                </svg>
                @if (($cartCount ?? 0) > 0)
                    <span class="sf-cart-count">{{ $cartCount }}</span>
                @endif
            </a>
        </div>
    </header>

    <main class="sf-main">
        @if (session('message'))
            <div class="sf-flash" role="status">{{ session('message') }}</div>
        @endif
        @if ($errors->any())
            <div class="sf-alert" role="alert">
                @foreach ($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif
        @yield ('content')
    </main>

    @if (($cartCount ?? 0) > 0 && empty($hideCartBar))
        <div class="sf-cart-bar">
            <a href="{{ $shopUrl }}/cart">
                <span class="sf-cart-bar-count"
                    >{{ $cartCount }} item{{ $cartCount === 1 ? '' : 's' }}</span
                >
                <strong
                    >{{ \App\Services\Money::format((int) $cartSubtotal, $store->currency) }}</strong
                >
                <span class="sf-cart-bar-go">View cart</span>
            </a>
        </div>
    @endif

    <!-- Festive baubles around the storefront edges -->
    <div class="xmas-baubles" aria-hidden="true">
        <div class="bauble bauble-red bauble-top-left"></div>
        <div class="bauble bauble-green bauble-top-right"></div>
        <div class="bauble bauble-gold bauble-top"></div>
        <div class="bauble bauble-red bauble-left"></div>
        <div class="bauble bauble-green bauble-right"></div>
        <div class="bauble bauble-gold bauble-bottom-left"></div>
        <div class="bauble bauble-red bauble-bottom-right"></div>
        <div class="bauble bauble-green bauble-bottom"></div>
    </div>
    <footer class="sf-footer">
        <span>{{ $store->name }}</span> · Powered by SabiCart
        <span class="xmas-greeting" aria-hidden="true"
            >❄ Season's greetings</span
        >
    </footer>
    <canvas class="xmas-snow" aria-hidden="true"></canvas>
    <script
        src="{{ asset('xmas.js') }}?v={{ filemtime(public_path('xmas.js')) }}"
        defer
    ></script>
    <script>
        if ("serviceWorker" in navigator) {
            window.addEventListener("load", function () {
                navigator.serviceWorker
                    .register(@json ($shopUrl.'/sw.js'))
                    .catch(function () {});
            });
        }
    </script>
</body>
</html>
