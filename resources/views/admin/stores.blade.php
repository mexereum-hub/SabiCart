@extends ("layout", ["title"=>"Stores"])
@section ("content")
    <div class="page-head">
        <div>
            <div class="eyebrow">PLATFORM</div>
            <h1>Stores</h1>
            <p>Merchant accounts, subscriptions and balances.</p>
        </div>
        <a class="button" href="#onboard">+ Onboard a store</a>
    </div>
    <section id="stores">
        <div class="section-head">
            <div>
                <h2>Stores</h2>
                <p>Access, billing model, platform commission and merchant balance are tracked separately.</p>
            </div>
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Store</th>
                        <th>Access</th>
                        <th>Billing</th>
                        <th>Subscription</th>
                        <th>Paid through</th>
                        <th>Activation</th>
                        <th>Platform earned</th>
                        <th>Merchant balance</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($stores as $s)
                        <tr>
                            <td>
                                <strong>{{ $s->name }}</strong
                                ><small
                                    >{{ $s->currency }} ·
                                    <a href="#store-{{ $s->id }}">Details</a> ·
                                    <a
                                        href="{{ url('/s/'.($s->slug ?: $s->id)) }}"
                                        target="_blank"
                                        rel="noopener"
                                        >Storefront</a
                                    >
                                    ·
                                    <span
                                        class="swatch"
                                        style="background:{{ \App\Services\StorefrontTheme::color($s) }}"
                                    ></span
                                    ><span
                                        class="badge"
                                        >{{ $s->verification_status ?: 'unverified' }}</span
                                    ></small
                                >
                            </td>
                            <td><span class="badge">{{ $s->status }}</span></td>
                            <td>
                                {{ $s->billing_model==='commission' ? '3% per order' : 'Subscription' }}
                                @if ($s->billing_model==='commission' && $s->commission_agreed_at)
                                    <small
                                        >agreed {{ $s->commission_agreed_at }}</small
                                    >
                                @endif
                            </td>
                            <td>
                                {{ $s->plan_name ?? 'No plan' }}<small
                                    >{{ $s->subscription_status ?? 'Not subscribed' }}</small
                                >
                            </td>
                            <td>{{ $s->paid_until ?? '—' }}</td>
                            <td>
                                {{ $s->owner_activated_at ? 'Activated' : 'Pending' }}<small
                                    >{{ $s->owner_email }}</small
                                >
                            </td>
                            <td>
                                {{ \App\Services\Money::format((int)$s->commission_earned,$s->currency) }}<small
                                    >of {{ \App\Services\Money::format((int)$s->gross_paid,$s->currency) }} paid
                                    sales</small
                                >
                            </td>
                            <td>
                                {{ \App\Services\Money::format((int)$s->balance_owed,$s->currency) }}<small
                                    >outstanding · {{ \App\Services\Money::format((int)$s->settled_net,$s->currency) }} settled</small
                                >
                            </td>
                            <td>
                                @if ($s->status==='active')
                                    <a class="quiet" href="#store-{{ $s->id }}"
                                        >Suspend…</a
                                    >
                                @else
                                    <form
                                        method="post"
                                        action="/admin/stores/{{ $s->id }}/status"
                                    >
                                        @csrf
                                        <input
                                            type="hidden"
                                            name="status"
                                            value="active"
                                        /><button class="quiet" type="submit">
                                            Activate
                                        </button>
                                    </form>
                                @endif
                                <form
                                    method="post"
                                    action="/admin/stores/{{ $s->id }}/activation"
                                >
                                    @csrf
                                    <button class="quiet">Resend code</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="empty">
                                No stores yet. Onboard the first merchant below.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="store-cards">
            @forelse ($stores as $s)
                <div class="store-card">
                    <div class="pc-top">
                        <strong
                            ><a
                                href="#store-{{ $s->id }}"
                                >{{ $s->name }}</a
                            ></strong
                        ><span class="badge">{{ $s->status }}</span>
                    </div>
                    <div class="pc-meta">
                        <span
                            >{{ $s->billing_model==='commission' ? '3% per order' : 'Subscription' }} · {{ $s->plan_name ?? 'No plan' }} · {{ $s->subscription_status ?? 'Not subscribed' }}</span
                        >
                    </div>
                    <div class="pc-meta">
                        <span
                            >Platform earned {{ \App\Services\Money::format((int)$s->commission_earned,$s->currency) }}</span
                        ><span
                            >Outstanding {{ \App\Services\Money::format((int)$s->balance_owed,$s->currency) }}</span
                        ><span
                            >Settled {{ \App\Services\Money::format((int)$s->settled_net,$s->currency) }}</span
                        >
                    </div>
                    <small class="pc-sub">{{ $s->owner_email }}</small
                    ><small class="pc-sub"
                        >Verification: {{ $s->verification_status ?: 'unverified' }} ·
                        Store setup: {{ $s->onboarded_at ? 'completed' : (($s->onboarding_required ?? 0) ? 'pending' : 'not required') }}</small
                    >
                    <div class="pc-actions">
                        <a href="#store-{{ $s->id }}">Details</a>
                        @if ($s->status==='active')
                            <a class="quiet" href="#store-{{ $s->id }}"
                                >Suspend…</a
                            >
                        @else
                            <form
                                method="post"
                                action="/admin/stores/{{ $s->id }}/status"
                            >
                                @csrf
                                <input
                                    type="hidden"
                                    name="status"
                                    value="active"
                                /><button class="quiet" type="submit">
                                    Activate
                                </button>
                            </form>
                        @endif
                        <form
                            method="post"
                            action="/admin/stores/{{ $s->id }}/activation"
                        >
                            @csrf
                            <button class="quiet">Resend code</button>
                        </form>
                    </div>
                </div>
            @empty
                <p class="empty">No stores yet. Onboard the first merchant below.</p>
            @endforelse
        </div>
        @if ($stores->hasPages())
            <div class="pager">
                <span
                    >Page {{ $stores->currentPage() }} of {{ $stores->lastPage() }} · {{ $stores->total() }} stores</span
                >
                <nav>
                    @if (!$stores->onFirstPage())
                        <a class="quiet" href="{{ $stores->previousPageUrl() }}"
                            >Previous</a
                        >
                    @endif
                    @if ($stores->hasMorePages())
                        <a class="quiet" href="{{ $stores->nextPageUrl() }}"
                            >Next</a
                        >
                    @endif
                </nav>
            </div>
        @endif
        @foreach ($stores as $s)
            <details id="store-{{ $s->id }}" class="editor">
                <summary>Onboarding details · {{ $s->name }}</summary>
                <form
                    class="form-grid"
                    method="post"
                    action="/admin/stores/{{ $s->id }}"
                >
                    @csrf
                    <label
                        >Store name<input
                            name="name"
                            value="{{ $s->name }}"
                            maxlength="100"
                            required /></label
                    ><label
                        >Currency<select name="currency">
                            <option
                                value="NGN"
                                @selected ($s->currency==='NGN')
                            >
                                NGN
                            </option>
                            <option
                                value="GHS"
                                @selected ($s->currency==='GHS')
                            >
                                GHS
                            </option>
                            <option
                                value="ZAR"
                                @selected ($s->currency==='ZAR')
                            >
                                ZAR
                            </option>
                            <option
                                value="KES"
                                @selected ($s->currency==='KES')
                            >
                                KES
                            </option>
                            <option
                                value="USD"
                                @selected ($s->currency==='USD')
                            >
                                USD
                            </option>
                        </select></label
                    ><label
                        >Owner name<input
                            name="owner_name"
                            value="{{ $s->owner_name }}"
                            maxlength="100" /></label
                    ><label
                        >Owner email<input
                            name="email"
                            type="email"
                            value="{{ $s->owner_email }}"
                            required /></label
                    ><label
                        >Owner WhatsApp number<input
                            name="phone"
                            value="{{ $s->owner_phone }}"
                            placeholder="2348012345678" /></label
                    ><label
                        >WhatsApp phone number ID<input
                            name="phone_number_id"
                            value="{{ $s->phone_number_id }}"
                            placeholder="Not set" /></label
                    ><label
                        >WhatsApp access token<input
                            name="whatsapp_token"
                            type="password"
                            autocomplete="new-password"
                            placeholder="{{ $s->whatsapp_token ? 'Configured - enter a new value to replace' : 'Not set' }}"
                        /><small
                            >{{ $s->whatsapp_token ? 'Configured' : 'Not set' }}</small
                        ></label
                    ><label
                        >Storefront WhatsApp number<input
                            name="whatsapp_number"
                            inputmode="numeric"
                            value="{{ $s->whatsapp_number }}"
                            placeholder="2348012345678"
                        /><small
                            >Public storefront checkout handoff number. Leave
                            blank to resolve from the connected WhatsApp
                            number.</small
                        ></label
                    ><button>Save store</button>
                </form>
                <h3>Billing &amp; earnings</h3>
                <p>
                    <strong
                        >{{ $s->billing_model==='commission' ? '3% per order commission' : 'Subscription plan' }}</strong
                    >
                    @if ($s->billing_model==='commission' && $s->commission_agreed_at) · agreed{{ $s->commission_agreed_at }} @endif
                    · Platform earned {{ \App\Services\Money::format((int)$s->commission_earned,$s->currency) }} ·
                    Outstanding {{ \App\Services\Money::format((int)$s->balance_owed,$s->currency) }} ·
                    Settled {{ \App\Services\Money::format((int)$s->settled_net,$s->currency) }} ·
                    <a href="/admin/settlements">Manage settlements</a>
                </p>
                <p class="muted">Delivery coverage: {{ \App\Services\Shipping::coverageLabel($s) }}.</p>
                <p class="muted">Store address: {{ $s->address ?: 'Not set' }} · Storefront colour: <span class="swatch" style="background:{{ \App\Services\StorefrontTheme::color($s) }}"></span>{{ \App\Services\StorefrontTheme::color($s) }} · Store setup: {{ $s->onboarded_at ? 'completed '.$s->onboarded_at : (($s->onboarding_required ?? 0) ? 'pending merchant onboarding' : 'legacy / not required') }}</p>
                <h3>Business verification</h3>
                <p><span class="badge">{{ $s->verification_status ?: 'unverified' }}</span> {{ $s->verification_type ? strtoupper($s->verification_type).' · '.($s->business_type==='registered' ? 'Registered business (CAC)' : 'Individual (BVN)') : 'Not submitted yet' }}</p>
                @if ($s->business_name)
                    <p>Business name: {{ $s->business_name }}</p>
                @endif
                @if ($s->business_registration_number)
                    <p>CAC number: {{ $s->business_registration_number }}</p>
                @endif
                @if ($s->verification_name)
                    <p>Name on record: {{ $s->verification_name }}</p>
                @endif
                @if ($s->verification_id_masked)
                    <p>ID on record: {{ $s->verification_id_masked }}</p>
                @endif
                @if ($s->verification_reference)
                    <p>Korapay reference: {{ $s->verification_reference }}</p>
                @endif
                @if ($s->verification_message)
                    <p class="muted">{{ $s->verification_message }}</p>
                @endif
                @if ($s->verification_checked_at)
                    <p class="muted">Last checked: {{ $s->verification_checked_at }}</p>
                @endif
                @if (($s->verification_status ?: 'unverified') !== 'verified' && $s->verification_type)
                    <form
                        method="post"
                        action="/admin/stores/{{ $s->id }}/verification/approve"
                        onsubmit="
                            return confirm(
                                'Mark this store verification as verified?',
                            );
                        "
                    >
                        @csrf
                        <button class="quiet">
                            Approve verification manually
                        </button>
                    </form>
                @endif
                <h3>Subscription</h3>
                @if ($s->subscription_id)
                    <p>
                        {{ $s->plan_name }} · {{ $s->subscription_status }}
                        @if ($s->cancel_at_period_end) · cancels at period end @endif
                        · paid through {{ $s->paid_until ?? '—' }}
                    </p>
                    @if ($s->provider_cancel_state && $s->provider_cancel_state !== 'confirmed')
                        <p class="muted">
                            Provider cancellation:
                            <span
                                class="badge"
                                >{{ $s->provider_cancel_state }}</span
                            >
                            @if ($s->cancel_requested_at) requested{{ $s->cancel_requested_at }} @endif
                            — Paystack renewals may still be running.
                        </p>
                        <form
                            method="post"
                            action="/admin/stores/{{ $s->id }}/subscription/sync"
                        >
                            @csrf
                            <button class="quiet">Sync provider</button>
                        </form>
                    @elseif ($s->provider_cancel_state === 'confirmed')
                        <p class="muted">Provider cancellation confirmed — renewals stopped at Paystack.</p>
                    @endif
                    <form
                        method="post"
                        action="/admin/stores/{{ $s->id }}/subscription/cancel"
                        onsubmit="
                            return confirm(
                                'Force-cancel this subscription? The merchant loses dashboard access immediately. Stopping Paystack renewals is tracked as an open task you can sync afterwards.',
                            );
                        "
                    >
                        @csrf
                        <button class="quiet">Force cancel</button>
                    </form>
                    <form
                        method="post"
                        action="/admin/stores/{{ $s->id }}/subscription/comp"
                    >
                        @csrf
                        <button class="quiet">Comp 30 days</button>
                    </form>
                @else
                    <p class="empty">No subscription on file.</p>
                @endif
                <h3>Store status</h3>
                @if ($s->suspension_reason)
                    <p class="muted">Suspension reason on file: {{ $s->suspension_reason }}</p>
                @endif
                <form
                    method="post"
                    action="/admin/stores/{{ $s->id }}/status"
                    class="stack"
                >
                    @csrf
                    <input
                        type="hidden"
                        name="status"
                        value="{{ $s->status==='active' ? 'suspended' : 'active' }}"
                    />
                    @if ($s->status==='active')
                        <label
                            >Suspension reason<textarea
                                name="reason"
                                maxlength="500"
                                required
                                placeholder="Shown to the merchant on their dashboard and sent by email"
                            ></textarea>
                        </label>
                    @endif
                    <button class="quiet">
                        {{ $s->status==='active' ? 'Suspend store' : 'Reactivate store' }}
                    </button>
                </form>
            </details>
        @endforeach
    </section>
    <section id="onboard">
        <h2>Onboard a store</h2>
        <p>Create an owner login and enter the store's WhatsApp connection details. All stores share one platform Paystack live key; point its webhook at <code>{{ url('/webhooks/platform') }}</code>. Share the login securely outside this app.</p>
        <form class="stack" method="post" action="/admin/stores">
            @csrf
            <label
                >Store name<input name="name" required maxlength="100" /></label
            ><label
                >Owner name<input
                    name="owner_name"
                    required
                    maxlength="100" /></label
            ><label
                >Owner email<input name="email" type="email" required /></label
            ><label
                >Owner WhatsApp number<input
                    name="phone"
                    inputmode="numeric"
                    placeholder="2348012345678"
                /><small>Used to deliver the activation code.</small></label
            ><label
                >Temporary password<input
                    name="password"
                    type="password"
                    minlength="12"
                    maxlength="128"
                    autocomplete="new-password"
                    required
                /><small>At least 12 characters.</small></label
            ><label
                >Store currency<select name="currency">
                    <option>NGN</option>
                    <option>GHS</option>
                    <option>ZAR</option>
                    <option>KES</option>
                    <option>USD</option>
                </select></label
            ><label
                >WhatsApp phone number ID<input
                    name="phone_number_id"
                    inputmode="numeric" /></label
            ><label
                >Storefront WhatsApp number<input
                    name="whatsapp_number"
                    inputmode="numeric"
                    placeholder="2348012345678"
                /><small
                    >Optional — customers continue storefront checkouts here.
                    Defaults to the connected number.</small
                ></label
            ><label
                >WhatsApp access token<input
                    name="whatsapp_token"
                    type="password"
                    autocomplete="new-password"
                    placeholder="App-authorized token" /></label
            ><button>Create store</button>
        </form>
    </section>
@endsection
