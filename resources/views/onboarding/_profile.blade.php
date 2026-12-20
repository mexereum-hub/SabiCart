<label class="field-wide"
    >Store address<textarea
        name="address"
        minlength="10"
        maxlength="500"
        required
        placeholder="e.g. Shop 12, Admiralty Way, Lekki Phase 1, Lagos"
        >{{ old('address', $store->address) }}</textarea
    ><small>The full address of your store location.</small></label
>
<label
    >Store state<select name="state" id="onboarding-state" required>
        <option value="">Choose your state</option>
        @foreach ($statesList as $st)
            <option value="{{ $st }}" @selected ($currentState === $st)>
                {{ $st }}
            </option>
        @endforeach</select
    ><small
        >Delivery orders are only accepted from your state and the states you
        ship to. Pickup stays available everywhere.</small
    ></label
>
<div class="field-wide">
    <span class="field-label"
        >Where can you ship to?
        <small
            >Your state is always included. Tick any other states you can
            deliver to.</small
        ></span
    >
    <div class="check-grid" id="ship-states-grid">
        @foreach ($statesList as $st)
            <label class="check @if($currentState === $st) is-home @endif"
                ><input
                    type="checkbox"
                    name="ship_states[]"
                    value="{{ $st }}"
                    @checked (in_array($st, $selectedShip, true))
                    @disabled ($currentState === $st)
                    data-state="{{ $st }}"
                />
                {{ $st }}</label
            >
        @endforeach
    </div>
</div>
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
            id="storefront-color"
            value="{{ $currentColor }}"
            aria-label="Storefront colour"
        />
        <div class="color-presets" role="group" aria-label="Colour presets">
            @foreach ($presets as $preset)
                <button
                    type="button"
                    class="color-preset @if(strtolower($preset['hex']) === strtolower($currentColor)) is-active @endif"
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
        id="sf-theme-preview"
        style="--sf-brand:{{ $palette['brand'] }};--sf-brand-dark:{{ $palette['brand_dark'] }};--sf-brand-soft:{{ $palette['brand_soft'] }};--sf-brand-ink:{{ $palette['brand_ink'] }};--sf-on-brand:{{ $palette['on_brand'] }}"
        aria-hidden="true"
    >
        <span
            class="sf-preview-avatar"
            >{{ mb_strtoupper(mb_substr($store->name, 0, 1)) }}</span
        >
        <span class="sf-preview-copy"
            ><strong>{{ $store->name }}</strong
            ><small>Storefront preview</small></span
        >
        <span class="sf-preview-btn">Checkout</span>
    </div>
</div>
@if (! empty($submitLabel))
    <div class="field-wide form-submit">
        <button type="submit">{{ $submitLabel }}</button>
    </div>
@endif
