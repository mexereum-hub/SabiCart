<div class="choice-grid" role="radiogroup" aria-label="Business type">
    <label class="choice"
        ><input
            type="radio"
            name="business_type"
            value="registered"
            @checked ($isRegistered)
        />
        <span
            ><strong>Registered business (CAC)</strong
            ><small
                >KYB — verify your CAC registration number and registered
                name.</small
            ></span
        ></label
    >
    <label class="choice"
        ><input
            type="radio"
            name="business_type"
            value="individual"
            @checked (! $isRegistered)
        />
        <span
            ><strong>Individual / sole proprietor</strong
            ><small>KYC — verify your BVN, name and date of birth.</small></span
        ></label
    >
</div>
<div data-biz="registered" @if (! $isRegistered) hidden @endif>
    <div class="form-grid">
        <label
            >CAC registration number<input
                name="cac_number"
                value="{{ $cacValue }}"
                maxlength="20"
                placeholder="RC123456"
                autocomplete="off"
                @disabled (! $isRegistered)
            /><small
                >Starts with RC, BN or IT — for example RC123456 or
                BN123456.</small
            ></label
        >
        <label
            >Registered business name
            <span class="muted-inline">(optional)</span
            ><input
                name="business_name"
                value="{{ old('business_name', $store->business_name) }}"
                maxlength="150"
                placeholder="As registered with CAC"
                @disabled (! $isRegistered)
            /><small
                >If entered, Korapay checks it against the CAC record. The CAC
                record name becomes your verified name.</small
            ></label
        >
    </div>
</div>
<div data-biz="individual" @if ($isRegistered) hidden @endif>
    <div class="form-grid">
        <label
            >First name<input
                name="first_name"
                value="{{ old('first_name') }}"
                maxlength="80"
                autocomplete="given-name"
                @disabled ($isRegistered)
        /></label>
        <label
            >Last name<input
                name="last_name"
                value="{{ old('last_name') }}"
                maxlength="80"
                autocomplete="family-name"
                @disabled ($isRegistered)
        /></label>
        <label
            >Date of birth<input
                type="date"
                name="date_of_birth"
                value="{{ old('date_of_birth') }}"
                @disabled ($isRegistered)
            /><small>As it appears on your BVN record.</small></label
        >
        <label
            >BVN<input
                name="bvn"
                inputmode="numeric"
                pattern="\d{11}"
                minlength="11"
                maxlength="11"
                autocomplete="off"
                placeholder="11 digits"
                @disabled ($isRegistered)
            /><small
                >11 digits. We never store your full BVN — only the last 4
                digits are kept for reference.</small
            ></label
        >
    </div>
</div>
<label class="check consent-check"
    ><input
        type="checkbox"
        name="consent"
        value="1"
        @checked (old('consent'))
        required
    />
    <span
        >I confirm I am authorised to submit these details and consent to a
        Korapay verification check.</span
    ></label
>
