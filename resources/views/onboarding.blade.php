@extends ('layout', ['title' => 'Store setup'])
@section ('content')
    <div class="page-head">
        <div>
            <div class="eyebrow">STORE SETUP</div>
            <h1>
                {{ $onboarded ? 'Store setup & verification' : 'Finish setting up '.$store->name }}
            </h1>
            <p>{{ $onboarded ? 'Keep your store location, delivery regions and storefront colour up to date.' : 'Add your store location, choose where you ship, pick a storefront colour and verify your business or identity. Verification can go to manual review — your store can still go live while it is pending.' }}</p>
        </div>
        @if ($onboarded)
            <a class="button" href="/merchant">Go to dashboard</a>
        @endif
    </div>

    @if (\App\Services\SetupProgress::incomplete($steps))
        @include ('_setup-progress')
    @endif

    @if ($onboarded)
        <section id="setup-summary" aria-labelledby="setup-summary-title">
            <div class="section-head">
                <div>
                    <h2 id="setup-summary-title">Setup summary</h2>
                    <p>Store setup completed {{ $store->onboarded_at }}.</p>
                </div>
                <span class="badge">{{ $statusLabel }}</span>
            </div>
            <div class="compact-list">
                <div>
                    <span>Store address</span
                    ><span
                        class="summary-value"
                        >{{ $store->address ?: 'Not set' }}</span
                    >
                </div>
                <div>
                    <span>Ships from</span
                    ><span>{{ $homeState ?: 'Not set' }}</span>
                </div>
                <div>
                    <span>Ships to</span
                    ><span
                        class="summary-value"
                        >{{ $coverage ? implode(', ', $coverage) : 'Not set' }}</span
                    >
                </div>
                <div>
                    <span>Storefront colour</span
                    ><span
                        ><span
                            class="swatch"
                            style="background:{{ $color }}"
                        ></span
                        >{{ $color }}</span
                    >
                </div>
                <div>
                    <span>Public storefront</span
                    ><span
                        ><a
                            href="{{ \App\Services\Storefront::link($store) }}"
                            target="_blank"
                            rel="noopener"
                            >Open shop</a
                        ></span
                    >
                </div>
            </div>
        </section>
    @endif

    @if ($onboarded && $verified)
        <section id="verification" aria-labelledby="verification-title">
            <div class="section-head">
                <div>
                    <h2 id="verification-title">Verification</h2>
                    <p>Your business or identity has been verified with Korapay.</p>
                </div>
                <span class="badge">Verified</span>
            </div>
            <div class="compact-list">
                <div>
                    <span>Verification type</span
                    ><span
                        >{{ $store->verification_type === 'kyb' ? 'Registered business — KYB (CAC)' : 'Individual — KYC (BVN)' }}</span
                    >
                </div>
                @if ($store->business_name && $store->business_type === 'registered')
                    <div>
                        <span>Business name</span
                        ><span>{{ $store->business_name }}</span>
                    </div>
                @endif
                @if ($store->verification_name)
                    <div>
                        <span>Verified name</span
                        ><span>{{ $store->verification_name }}</span>
                    </div>
                @endif
                @if ($store->verification_id_masked)
                    <div>
                        <span
                            >{{ $store->verification_type === 'kyb' ? 'CAC number' : 'BVN on record' }}</span
                        ><span>{{ $store->verification_id_masked }}</span>
                    </div>
                @endif
                @if ($store->verification_reference)
                    <div>
                        <span>Korapay reference</span
                        ><span>{{ $store->verification_reference }}</span>
                    </div>
                @endif
                @if ($store->verification_checked_at)
                    <div>
                        <span>Verified at</span
                        ><span>{{ $store->verification_checked_at }}</span>
                    </div>
                @endif
            </div>
            <p class="muted">Verified business and identity details are read-only. Contact the platform administrator if anything needs to change.</p>
        </section>
    @endif

    @if ($onboarded)
        <section id="store-profile" aria-labelledby="store-profile-title">
            <div class="section-head">
                <div>
                    <h2 id="store-profile-title">Store profile</h2>
                    <p>Update your full address, delivery regions and storefront colour at any time.</p>
                </div>
            </div>
            <form method="post" action="/merchant/onboarding" class="form-grid">
                @csrf
                @include ('onboarding._profile', ['submitLabel' => 'Save store profile'])
            </form>
        </section>

        @if (! $verified)
            <section
                id="verification-retry"
                aria-labelledby="verification-retry-title"
            >
                <div class="section-head">
                    <div>
                        <h2 id="verification-retry-title">
                            Business verification
                        </h2>
                        <p>{{ $status === 'pending' ? 'Your verification is pending manual review — this is normal when the automated check is inconclusive. You can keep selling while we review; the Verified badge appears after approval. You can also retry the check now.' : 'Fix the details below and retry the Korapay check.' }}</p>
                    </div>
                    <span class="badge">{{ $statusLabel }}</span>
                </div>
                @if ($store->verification_message)
                    <div class="notice" role="status">
                        {{ $store->verification_message }}
                    </div>
                @endif
                @if ($store->verification_name || $store->verification_id_masked)
                    <div class="compact-list">
                        @if ($store->business_type === 'registered' && $store->business_name)
                            <div>
                                <span>Business name</span
                                ><span>{{ $store->business_name }}</span>
                            </div>
                        @endif
                        @if ($store->verification_name)
                            <div>
                                <span>Name submitted</span
                                ><span>{{ $store->verification_name }}</span>
                            </div>
                        @endif
                        @if ($store->verification_id_masked)
                            <div>
                                <span
                                    >{{ $store->verification_type === 'kyb' ? 'CAC number' : 'BVN on record' }}</span
                                ><span
                                    >{{ $store->verification_id_masked }}</span
                                >
                            </div>
                        @endif
                    </div>
                @endif
                <form
                    method="post"
                    action="/merchant/onboarding/verification"
                    class="stack"
                >
                    @csrf
                    @include ('onboarding._verification')
                    <div class="form-submit">
                        <button type="submit">Retry verification</button>
                    </div>
                </form>
            </section>
        @endif
    @else
        <form method="post" action="/merchant/onboarding" class="stack">
            @csrf
            <section id="store-location" aria-labelledby="store-location-title">
                <div class="section-head">
                    <div>
                        <h2 id="store-location-title">
                            Store location &amp; delivery
                        </h2>
                        <p>Enter your full store address and the states you can ship to.</p>
                    </div>
                </div>
                <div class="form-grid">
                    @include ('onboarding._profile', ['submitLabel' => null])
                </div>
            </section>
            <section
                id="business-verification"
                aria-labelledby="business-verification-title"
            >
                <div class="section-head">
                    <div>
                        <h2 id="business-verification-title">
                            Business or identity verification
                        </h2>
                        <p>Registered a business with CAC? Use KYB. No CAC? Verify as an individual with KYC (BVN). Powered by Korapay.</p>
                    </div>
                </div>
                @include ('onboarding._verification')
            </section>
            <div class="form-submit">
                <button type="submit">Save and verify</button>
            </div>
        </form>
    @endif

    <script>
        (function () {
            var state = document.getElementById("onboarding-state");
            var grid = document.getElementById("ship-states-grid");
            if (state && grid) {
                var syncHome = function () {
                    grid.querySelectorAll('input[type="checkbox"]').forEach(
                        function (cb) {
                            var home = cb.value === state.value;
                            cb.closest("label").classList.toggle(
                                "is-home",
                                home,
                            );
                            if (home) {
                                cb.checked = true;
                                cb.disabled = true;
                            } else {
                                cb.disabled = false;
                            }
                        },
                    );
                };
                state.addEventListener("change", syncHome);
                syncHome();
            }
            document
                .querySelectorAll('input[name="business_type"]')
                .forEach(function (radio) {
                    radio.addEventListener("change", function () {
                        var checked = document.querySelector(
                            'input[name="business_type"]:checked',
                        );
                        var type = checked ? checked.value : "registered";
                        document
                            .querySelectorAll("[data-biz]")
                            .forEach(function (box) {
                                var active =
                                    box.getAttribute("data-biz") === type;
                                box.hidden = !active;
                                box.querySelectorAll(
                                    "input, select, textarea",
                                ).forEach(function (el) {
                                    el.disabled = !active;
                                });
                            });
                    });
                });
            var color = document.getElementById("storefront-color");
            var preview = document.getElementById("sf-theme-preview");
            if (color && preview) {
                var rgb = function (hex) {
                    return [
                        parseInt(hex.slice(1, 3), 16),
                        parseInt(hex.slice(3, 5), 16),
                        parseInt(hex.slice(5, 7), 16),
                    ];
                };
                var hex = function (v) {
                    return (
                        "#" +
                        v
                            .map(function (c) {
                                return (
                                    "0" +
                                    Math.max(
                                        0,
                                        Math.min(255, Math.round(c)),
                                    ).toString(16)
                                ).slice(-2);
                            })
                            .join("")
                    );
                };
                var mix = function (a, b, r) {
                    return [
                        a[0] + (b[0] - a[0]) * r,
                        a[1] + (b[1] - a[1]) * r,
                        a[2] + (b[2] - a[2]) * r,
                    ];
                };
                var lum = function (c) {
                    var v = c.map(function (x) {
                        x = x / 255;
                        return x <= 0.03928
                            ? x / 12.92
                            : Math.pow((x + 0.055) / 1.055, 2.4);
                    });
                    return 0.2126 * v[0] + 0.7152 * v[1] + 0.0722 * v[2];
                };
                var ratio = function (a, b) {
                    var l1 = lum(a),
                        l2 = lum(b),
                        hi = Math.max(l1, l2),
                        lo = Math.min(l1, l2);
                    return (hi + 0.05) / (lo + 0.05);
                };
                var paint = function () {
                    var value = color.value.toLowerCase();
                    if (!/^#[0-9a-f]{6}$/.test(value)) return;
                    var c = rgb(value),
                        dark,
                        soft;
                    if (value === "#0f5a43") {
                        dark = "#0a4533";
                        soft = "#e7f2ec";
                    } else {
                        dark = hex(mix(c, [0, 0, 0], 0.26));
                        soft = hex(mix(c, [255, 255, 255], 0.9));
                    }
                    var ink = c,
                        inkRgb = c;
                    if (ratio(inkRgb, [255, 255, 255]) < 4.5) {
                        [0.25, 0.4, 0.55, 0.7].some(function (r) {
                            inkRgb = mix(c, [0, 0, 0], r);
                            return ratio(inkRgb, [255, 255, 255]) >= 4.5;
                        });
                        ink = hex(inkRgb);
                    }
                    var onBrand =
                        ratio(c, [255, 255, 255]) >= ratio(c, [16, 24, 21])
                            ? "#ffffff"
                            : "#101815";
                    preview.style.setProperty("--sf-brand", value);
                    preview.style.setProperty("--sf-brand-dark", dark);
                    preview.style.setProperty("--sf-brand-soft", soft);
                    preview.style.setProperty(
                        "--sf-brand-ink",
                        value === "#0f5a43" ? value : ink,
                    );
                    preview.style.setProperty("--sf-on-brand", onBrand);
                    document
                        .querySelectorAll(".color-preset")
                        .forEach(function (btn) {
                            btn.classList.toggle(
                                "is-active",
                                btn.getAttribute("data-color").toLowerCase() ===
                                    value,
                            );
                        });
                };
                document
                    .querySelectorAll(".color-preset")
                    .forEach(function (btn) {
                        btn.addEventListener("click", function () {
                            color.value = btn.getAttribute("data-color");
                            paint();
                        });
                    });
                color.addEventListener("input", paint);
            }
        })();
    </script>
@endsection
