@extends ('layout', ['title'=>'Fulfillment · '.$store->name])
@section ('content')
    <div class="page-head">
        <div>
            <div class="eyebrow">{{ strtoupper($store->name) }}</div>
            <h1>Fulfillment &amp; delivery</h1>
            <p>Pickup instructions, delivery fees and where you deliver. Paystack payments are collected by the platform and settled to you offline.</p>
        </div>
    </div>
    @include ('merchant._notices')
    <section id="settings">
        <p>
            @if ($shippingConfigured)
                Delivery orders are currently accepted from:
                <strong>{{ implode(', ', $deliveryStates) }}</strong
                >.
            @else
                Delivery state is not set — delivery orders are accepted from
                every state until you choose yours.
            @endif
        </p>
        <form method="post" action="/merchant/settings" class="form-grid">
            @csrf
            <label class="field-wide"
                >Store address<textarea
                    name="address"
                    maxlength="500"
                    placeholder="Full store address"
                    >{{ old('address', $store->address) }}</textarea
                ><small
                    >Your full store location. Used for your store setup; not
                    shown publicly.</small
                ></label
            >
            <div class="field-wide">
                <span class="field-label"
                    >Storefront colour
                    <small
                        >Used on your public shop page for buttons, badges and
                        accents.</small
                    ></span
                >
                <div class="color-row">
                    <input
                        type="color"
                        name="storefront_color"
                        id="settings-storefront-color"
                        value="{{ $settingsColor }}"
                        aria-label="Storefront colour"
                    />
                    <div
                        class="color-presets"
                        role="group"
                        aria-label="Colour presets"
                    >
                        @foreach (\App\Services\StorefrontTheme::presets() as $preset)
                            <button
                                type="button"
                                class="color-preset @if(strtolower($preset['hex'])===strtolower($settingsColor)) is-active @endif"
                                data-color="{{ $preset['hex'] }}"
                                title="{{ $preset['name'] }} {{ $preset['hex'] }}"
                                aria-label="{{ $preset['name'] }} {{ $preset['hex'] }}"
                            >
                                <span
                                    class="color-dot"
                                    style="background:{{ $preset['hex'] }}"
                                ></span
                                ><span>{{ $preset['name'] }}</span>
                            </button>
                        @endforeach
                    </div>
                </div>
                <div
                    class="sf-theme-preview"
                    id="settings-theme-preview"
                    style="--sf-brand:{{ $settingsPalette['brand'] }};--sf-brand-dark:{{ $settingsPalette['brand_dark'] }};--sf-brand-soft:{{ $settingsPalette['brand_soft'] }};--sf-brand-ink:{{ $settingsPalette['brand_ink'] }};--sf-on-brand:{{ $settingsPalette['on_brand'] }}"
                    aria-hidden="true"
                >
                    <span
                        class="sf-preview-avatar"
                        >{{ mb_strtoupper(mb_substr($store->name, 0, 1)) }}</span
                    ><span class="sf-preview-copy"
                        ><strong>{{ $store->name }}</strong
                        ><small>Storefront preview</small></span
                    ><span class="sf-preview-btn">Checkout</span>
                </div>
            </div>
            <label
                >Pickup instructions<textarea
                    name="pickup_instructions"
                    maxlength="500"
                    >{{ $store->pickup_instructions }}</textarea
                ></label
            ><label
                >Fixed delivery fee in subunits<input
                    type="number"
                    min="0"
                    name="delivery_fee"
                    value="{{ $store->delivery_fee }}"
                    required /></label
            ><label
                >Free delivery over (subunits)<input
                    type="number"
                    min="0"
                    name="free_shipping_over"
                    value="{{ $store->free_shipping_over ?? '' }}"
                    placeholder="e.g. 1000000 = ₦10,000"
                /><small
                    >Item subtotal at or above this ships free — 0 or blank
                    disables. Applies before coupons, to the items only.</small
                ></label
            >
            <div class="field-wide">
                <span class="field-label"
                    >Sendbox calculated shipping
                    <small
                        >When on, states without a fee above are quoted
                        per-order via Sendbox (cheapest carrier). Requires
                        product weights; uses the platform Sendbox account
                        unless you paste your own token below. If a quote can't
                        be fetched, checkout continues at your flat delivery fee
                        and the order is marked as a standard rate — shoppers
                        see that label too.</small
                    ></span
                ><label class="check"
                    ><input
                        type="checkbox"
                        name="sendbox_enabled"
                        value="1"
                        @checked (old('sendbox_enabled', $store->sendbox_enabled))
                    />
                    Enable Sendbox rate quotes</label
                >
            </div>
            <label class="field-wide"
                >Your Sendbox access token (optional)<input
                    type="text"
                    name="sendbox_key"
                    placeholder="Leave blank to use the platform account"
                    autocomplete="off"
                    value="{{ old('sendbox_key') }}"
                /><small
                    >Only needed to bill quotes to your own Sendbox account —
                    get a token at developers.sendbox.co. Never shown again
                    after saving.</small
                ></label
            ><label class="check"
                ><input
                    type="checkbox"
                    name="ads_enabled"
                    value="1"
                    @checked (old('ads_enabled', $store->ads_enabled))
                />
                Enable ads on my dashboard</label
            >
            <div class="field-wide">
                <input type="hidden" name="festive_enabled" value="0" />
                <label class="check">
                    <input
                        type="checkbox"
                        name="festive_enabled"
                        value="1"
                        @checked (old('festive_enabled', $store->festive_enabled ?? true))
                    />
                    Enable seasonal storefront styling
                </label>
                <small
                    >Shows a seasonal greeting and optional effects during the
                    festive period.</small
                >
            </div>
            <label
                >Your state<select name="state">
                    <option value="">Not set — deliver to every state</option>
                    @foreach ($statesList as $st)
                        <option
                            value="{{ $st }}"
                            @selected (\App\Services\Shipping::merchantState($store)===$st)
                        >
                            {{ $st }}
                        </option>
                    @endforeach</select
                ><small
                    >Delivery orders are only accepted from your state and the
                    states you also ship to below. Pickup remains available to
                    every shopper.</small
                ></label
            ><label
                >Order-update WhatsApp template<input
                    name="whatsapp_template"
                    value="{{ $store->whatsapp_template }}"
                    maxlength="80"
                    placeholder="e.g. order_update"
                /><small
                    >Approved utility template in your WhatsApp Business
                    Account. Body must use {{1}} for order reference and {{2}} for
                    status. Lets you message customers outside the 24-hour
                    window.</small
                ></label
            ><label
                >Storefront WhatsApp number<input
                    name="whatsapp_number"
                    inputmode="numeric"
                    pattern="\d{6,20}"
                    value="{{ $store->whatsapp_number }}"
                    placeholder="2348012345678"
                /><small
                    >Customers tap Checkout on your storefront and continue in
                    this WhatsApp chat. Digits only, with country code. Leave
                    blank to use the number connected to your WhatsApp Business
                    account automatically.</small
                ></label
            >
            <div style="grid-column: 1/-1">
                <details class="editor">
                    <summary>
                        Also deliver to other states{{ count($deliveryStates) > 1 ? ' ('.(count($deliveryStates)-1).' selected)' : '' }}
                    </summary>
                    <p class="muted">Your state is always included. Tick any other states you can deliver to. If no state is chosen above, delivery stays open to every state.</p>
                    <div
                        style="
                            display: grid;
                            grid-template-columns: repeat(
                                auto-fill,
                                minmax(180px, 1fr)
                            );
                            gap: 6px 12px;
                        "
                    >
                        @foreach ($statesList as $st)
                            <label class="check"
                                ><input
                                    type="checkbox"
                                    name="ship_states[]"
                                    value="{{ $st }}"
                                    @checked (in_array($st, $deliveryStates, true))
                                    @disabled (\App\Services\Shipping::merchantState($store)===$st)
                                />
                                {{ $st }}</label
                            >
                        @endforeach
                    </div>
                </details>
            </div>
            <div class="field-wide">
                <span class="field-label"
                    >Delivery fee per state (subunits)<small
                        >Overrides the fixed fee for each destination state —
                        e.g. 500000 = ₦5,000. Your per-state fees always win;
                        Sendbox only quotes states left blank. 0 = free delivery
                        to that state.</small
                    ></span
                >
                <div
                    style="
                        display: grid;
                        grid-template-columns: repeat(
                            auto-fill,
                            minmax(200px, 1fr)
                        );
                        gap: 8px 12px;
                    "
                >
                    @foreach (($deliveryStates !== [] ? $deliveryStates : $statesList) as $st)
                        <label
                            >{{ $st }}<input
                                type="number"
                                min="0"
                                step="1"
                                name="zone_fees[{{ $st }}]"
                                value="{{ $zoneFees[$st] ?? '' }}"
                                placeholder="{{ $store->delivery_fee }}"
                        /></label>
                    @endforeach
                </div>
            </div>
            <button>Save settings</button>
        </form>
    </section>
    <script>
        (function () {
            var color = document.getElementById("settings-storefront-color");
            var preview = document.getElementById("settings-theme-preview");
            if (!color || !preview) return;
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
            document.querySelectorAll(".color-preset").forEach(function (btn) {
                btn.addEventListener("click", function () {
                    color.value = btn.getAttribute("data-color");
                    paint();
                });
            });
            color.addEventListener("input", paint);
        })();
    </script>
@endsection
