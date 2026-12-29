@php ($festive = \App\Services\Festive::workspace())
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="csrf-token" content="{{ csrf_token() }}" />
    <title>{{ $title ?? 'Store workspace' }} · SabiCart</title>
    <link
        rel="icon"
        type="image/svg+xml"
        href="{{ asset('branding/sabicart-icon.svg') }}"
    />
    <link rel="alternate icon" href="{{ asset('favicon.ico') }}" />
    <link
        rel="stylesheet"
        href="{{ asset('app.css') }}?v={{ filemtime(public_path('app.css')) }}"
    />
    @if ($festive)
        <link
            rel="stylesheet"
            href="{{ asset('xmas.css') }}?v={{ filemtime(public_path('xmas.css')) }}"
        />
    @endif
    @stack ('head')
</head>
<body @class (['seasonal-workspace' => $festive])>
    <header class="top">
        <a
            class="brand"
            href="{{ !auth()->check() ? '/' : (auth()->user()->role==='superadmin' ? '/admin' : '/merchant') }}"
            ><img
                class="brand-logo"
                src="{{ asset('branding/sabicart-logo.svg') }}"
                alt="SabiCart"
                width="880"
                height="232"
            /><span class="edition">LIVE</span></a
        >
        @auth
            <form method="post" action="/logout">
                @csrf
                <button class="quiet" type="submit">Sign out</button>
            </form>
        @endauth
    </header>
    <div class="shell">
        @auth
            <nav class="side" aria-label="Workspace navigation">
                <div class="side-label">
                    {{ auth()->user()->role==='superadmin' ? 'PLATFORM' : 'STORE WORKSPACE' }}
                </div>
                <a
                    href="{{ auth()->user()->role==='superadmin' ? '/admin' : '/merchant' }}"
                    >Overview</a
                ><a href="/account">Account security</a>
                @if (auth()->user()->role==='merchant')
                    <a href="/merchant/orders">Orders</a
                    ><a href="/merchant/products">Products</a
                    ><a href="/merchant/coupons">Coupons</a
                    ><a href="/merchant/analytics">Analytics</a
                    ><a href="/merchant/onboarding">Store setup</a
                    ><a href="/merchant/settings">Fulfillment</a
                    ><a href="/merchant/billing">Billing &amp; earnings</a
                    ><a href="/merchant/ads">Ads</a
                    ><a href="/merchant/support">Support</a>
                @else
                    <a href="/admin">Overview</a
                    ><a href="/admin/orders">Orders</a
                    ><a href="/admin/stores">Stores</a
                    ><a href="/admin/plans">Plans</a
                    ><a href="/admin/pins">Access PINs</a
                    ><a href="/admin/verification">Verification (Korapay)</a
                    ><a href="/admin/health">System health</a
                    ><a href="/admin/settlements">Settlements</a
                    ><a href="/admin/deletion-requests">Deletion requests</a
                    ><a href="/admin/audit">Audit trail</a
                    ><a href="/admin/ads">Ads</a
                    ><a href="/admin/support">Support</a>
                @endif
                <div class="side-note">
                    Live environment<br /><span
                        >Real payments are enabled.</span
                    >
                </div>
            </nav>
        @endauth
        <main id="main">
            <div class="content">
                @if (session('message'))
                    <div class="notice" role="status">
                        {{ session('message') }}
                    </div>
                @endif
                @if ($errors->any())
                    <div class="error" role="alert">
                        <strong>Check the following</strong>
                        <ul>
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
                @yield ('content')
            </div>
        </main>
    </div>
    <footer class="foot">
        <div class="foot-inner">
            <nav class="policy-links" aria-label="Policy information">
                <a href="/privacy">Privacy Policy</a>
                @if (config('policies.preview'))
                    <a href="/terms">Terms of Service</a
                    ><a href="/data-deletion">Data deletion instructions</a
                    ><a href="/payouts">Merchant payouts</a>
                @endif
            </nav>
            Design by Kobolabs Limited and Creativemexy Solutions
            @if ($festive)
                <span class="seasonal-greeting"> · Season's greetings</span>
            @endif
        </div>
    </footer>
</body>
</html>
