@extends ('layout', ['title'=>'Platform overview'])
@section ('content')
    <div class="page-head">
        <div>
            <div class="eyebrow">PLATFORM OPERATIONS</div>
            <h1>Store overview</h1>
            <p>Onboard merchants and keep an eye on activity.</p>
        </div>
        <a class="button" href="#onboard">+ Onboard a store</a>
    </div>
    <div class="stats">
        <div><span>Stores</span><strong>{{ $stores->total() }}</strong></div>
        <div><span>Orders</span><strong>{{ $orders }}</strong></div>
        <div><span>Paid orders</span><strong>{{ $paid }}</strong></div>
        <div>
            <span>Subscription revenue</span
            ><strong class="word">
                @forelse ($subscriptionRevenue as $c)
                    {{ \App\Services\Money::format((int)$c->total,$c->currency) }}
                    @if (!$loop->last) · @endif
                @empty
                    None yet
                @endforelse</strong
            ><small>Verified subscription charges</small>
        </div>
        <div>
            <span>Commission earned</span
            ><strong class="word">
                @forelse ($commissionRevenue as $c)
                    {{ \App\Services\Money::format((int)$c->total,$c->currency) }}
                    @if (!$loop->last) · @endif
                @empty
                    None yet
                @endforelse</strong
            ><small>3% of paid commission-plan orders</small>
        </div>
        <div>
            <span>Total platform earnings</span
            ><strong class="word">
                @forelse ($totalEarnings as $c)
                    {{ \App\Services\Money::format((int)$c->total,$c->currency) }}
                    @if (!$loop->last) · @endif
                @empty
                    None yet
                @endforelse</strong
            ><small>Subscriptions + order commission</small>
        </div>
        <div>
            <span>Webhook queue</span><strong>{{ $pendingEvents }}</strong
            ><small
                >{{ $failedEvents }} failed events · {{ $failedMessages->total() }} failed
                messages</small
            >
        </div>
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
                                    >after commission</small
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
                            >Merchant net {{ \App\Services\Money::format((int)$s->balance_owed,$s->currency) }}</span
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
                        <a
                            class="quiet"
                            href="{{ $stores->previousPageUrl() }}#stores"
                            >Previous</a
                        >
                    @endif
                    @if ($stores->hasMorePages())
                        <a
                            class="quiet"
                            href="{{ $stores->nextPageUrl() }}#stores"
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
                    Merchant net {{ \App\Services\Money::format((int)$s->balance_owed,$s->currency) }}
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
                    <form
                        method="post"
                        action="/admin/stores/{{ $s->id }}/subscription/cancel"
                        onsubmit="
                            return confirm(
                                'Force-cancel this subscription? The merchant loses dashboard access immediately. Disable it in Paystack too if it is still billing.',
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
    <section id="verification-settings">
        <div class="section-head">
            <div>
                <h2>Verification (Korapay)</h2>
                <p>Used for merchant KYB (CAC) and KYC (BVN) checks. Customer and subscription payments stay on Paystack.</p>
            </div>
            <span
                class="badge"
                >{{ \App\Services\Korapay::configured() ? 'Configured' : 'Not configured' }}</span
            >
        </div>
        <p>
            @if (\App\Services\Korapay::configured())
                Korapay is connected. If the service is unavailable, onboarding
                saves the merchant's details and marks verification as
                <strong>pending</strong>
                for manual review in the store details below.
            @else
                Add a live Korapay secret key to run automatic checks. Until
                then, new verifications are saved as
                <strong>pending</strong>
                and can be approved manually in each store's details below.
            @endif
        </p>
        <form method="post" action="/admin/settings/korapay" class="form-grid">
            @csrf
            <label
                >Korapay live secret key<input
                    type="password"
                    name="korapay_key"
                    placeholder="{{ \App\Services\Korapay::configured() ? 'Enter a new key to replace the saved one' : 'sk_live_...' }}"
                    autocomplete="off"
                /><small
                    >Must start with sk_live_. Stored in .env as
                    KORAPAY_SECRET_KEY and never shown again.</small
                ></label
            >
            <div class="form-submit" style="align-items: flex-end">
                <button type="submit">
                    {{ \App\Services\Korapay::configured() ? 'Replace Korapay key' : 'Save Korapay key' }}
                </button>
            </div>
        </form>
    </section>
    <div class="columns">
        <section id="onboard">
            <h2>Onboard a store</h2>
            <p>Create an owner login and enter the store's WhatsApp connection details. All stores share one platform Paystack live key; point its webhook at <code>{{ url('/webhooks/platform') }}</code>. Share the login securely outside this app.</p>
            <form class="stack" method="post" action="/admin/stores">
                @csrf
                <label
                    >Store name<input
                        name="name"
                        required
                        maxlength="100" /></label
                ><label
                    >Owner name<input
                        name="owner_name"
                        required
                        maxlength="100" /></label
                ><label
                    >Owner email<input
                        name="email"
                        type="email"
                        required /></label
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
                        >Optional — customers continue storefront checkouts
                        here. Defaults to the connected number.</small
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
        <section id="plans">
            <h2>Subscription plans</h2>
            <p>Create the matching plan in Paystack live mode first. Amount is in subunits. Set the Paystack plan's interval to the same duration.</p>
            <form class="stack" method="post" action="/admin/plans">
                @csrf
                <label
                    >Plan name<input
                        name="name"
                        maxlength="80"
                        required /></label
                ><label
                    >Price in subunits<input
                        name="amount"
                        type="number"
                        min="1"
                        required /></label
                ><label
                    >Currency<select name="currency">
                        <option>NGN</option>
                        <option>GHS</option>
                        <option>ZAR</option>
                        <option>KES</option>
                        <option>USD</option>
                    </select></label
                ><label
                    >Duration<select name="duration">
                        <option value="1">Monthly (1 month)</option>
                        <option value="3">Every 3 months</option>
                        <option value="6">Every 6 months</option>
                        <option value="12">Yearly (12 months)</option>
                    </select></label
                ><label
                    >Paystack plan code<input
                        name="paystack_plan"
                        placeholder="PLN_..."
                        required /></label
                ><button>Add plan</button>
            </form>
            <div class="compact-list">
                @forelse ($plans as $p)
                    <div>
                        <span
                            ><strong>{{ $p->name }}</strong
                            ><small
                                >{{ \App\Services\Money::format((int)$p->amount,$p->currency) }} · {{ $p->duration_months == 12 ? 'Yearly' : ($p->duration_months == 1 ? 'Monthly' : 'Every '.$p->duration_months.' months') }} · {{ $p->active ? 'Available' : 'Hidden' }} ·
                                <a href="#plan-{{ $p->id }}">Edit</a></small
                            ></span
                        >
                        <form
                            method="post"
                            action="/admin/plans/{{ $p->id }}/status"
                        >
                            @csrf
                            <input
                                type="hidden"
                                name="active"
                                value="{{ $p->active ? 0 : 1 }}"
                            /><button class="quiet">
                                {{ $p->active ? 'Hide' : 'Show' }}
                            </button>
                        </form>
                    </div>
                @empty
                    <p>No plans configured.</p>
                @endforelse
            </div>
            @foreach ($plans as $p)
                <details id="plan-{{ $p->id }}" class="editor">
                    <summary>Edit {{ $p->name }}</summary>
                    <form
                        class="form-grid"
                        method="post"
                        action="/admin/plans/{{ $p->id }}"
                    >
                        @csrf
                        <label
                            >Plan name<input
                                name="name"
                                value="{{ $p->name }}"
                                maxlength="80"
                                required /></label
                        ><label
                            >Price in subunits<input
                                name="amount"
                                value="{{ $p->amount }}"
                                type="number"
                                min="1"
                                required /></label
                        ><label
                            >Currency<select name="currency">
                                <option
                                    value="NGN"
                                    @selected ($p->currency==='NGN')
                                >
                                    NGN
                                </option>
                                <option
                                    value="GHS"
                                    @selected ($p->currency==='GHS')
                                >
                                    GHS
                                </option>
                                <option
                                    value="ZAR"
                                    @selected ($p->currency==='ZAR')
                                >
                                    ZAR
                                </option>
                                <option
                                    value="KES"
                                    @selected ($p->currency==='KES')
                                >
                                    KES
                                </option>
                                <option
                                    value="USD"
                                    @selected ($p->currency==='USD')
                                >
                                    USD
                                </option>
                            </select></label
                        ><label
                            >Duration<select name="duration">
                                <option
                                    value="1"
                                    @selected ((int)$p->duration_months===1)
                                >
                                    Monthly (1 month)
                                </option>
                                <option
                                    value="3"
                                    @selected ((int)$p->duration_months===3)
                                >
                                    Every 3 months
                                </option>
                                <option
                                    value="6"
                                    @selected ((int)$p->duration_months===6)
                                >
                                    Every 6 months
                                </option>
                                <option
                                    value="12"
                                    @selected ((int)$p->duration_months===12)
                                >
                                    Yearly (12 months)
                                </option>
                            </select></label
                        ><label
                            >Paystack plan code<input
                                name="paystack_plan"
                                value="{{ $p->paystack_plan }}"
                                required /></label
                        ><button>Save plan</button>
                    </form>
                </details>
            @endforeach
        </section>
    </div>
    <section id="orders">
        <h2>Recent orders across stores</h2>
        <p>Payment and fulfillment states; totals are not combined across currencies. <a href="/admin/orders">View all orders</a>.</p>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Store</th>
                        <th>Reference</th>
                        <th>Payment</th>
                        <th>Fulfillment</th>
                        <th>Total</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($recentOrders as $o)
                        <tr>
                            <td>{{ $o->store_name }}</td>
                            <td>
                                <a
                                    href="/admin/orders/{{ $o->id }}"
                                    >{{ $o->reference }}</a
                                >
                            </td>
                            <td>{{ $o->payment_status }}</td>
                            <td>{{ $o->fulfillment_status }}</td>
                            <td>
                                {{ \App\Services\Money::format((int)$o->amount,$o->currency) }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="empty">No orders yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($recentOrders->hasPages())
            <div class="pager">
                <span
                    >Page {{ $recentOrders->currentPage() }} of {{ $recentOrders->lastPage() }} · {{ $recentOrders->total() }} orders</span
                >
                <nav>
                    @if (!$recentOrders->onFirstPage())
                        <a
                            class="quiet"
                            href="{{ $recentOrders->previousPageUrl() }}#orders"
                            >Previous</a
                        >
                    @endif
                    @if ($recentOrders->hasMorePages())
                        <a
                            class="quiet"
                            href="{{ $recentOrders->nextPageUrl() }}#orders"
                            >Next</a
                        >
                    @endif
                </nav>
            </div>
        @endif
    </section>
    <section id="checkouts">
        <h2>Pending subscription checkouts</h2>
        <p>A pending checkout blocks that store's next subscription payment. Verify asks Paystack for the live status; mark failed only when the customer abandoned checkout.</p>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Store</th>
                        <th>Plan</th>
                        <th>Reference</th>
                        <th>Amount</th>
                        <th>Started</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($pendingCheckouts as $c)
                        <tr>
                            <td>{{ $c->id }}</td>
                            <td>{{ $c->store_name }}</td>
                            <td>{{ $c->plan_name }}</td>
                            <td>
                                <small>{{ $c->reference }}</small>
                                @if ($c->checkout_url)
                                    <br
                                    /><a
                                        href="{{ $c->checkout_url }}"
                                        target="_blank"
                                        rel="noopener"
                                        >checkout link</a
                                    >
                                @endif
                            </td>
                            <td>
                                {{ \App\Services\Money::format((int)$c->amount,$c->currency) }}
                            </td>
                            <td>{{ $c->created_at }}</td>
                            <td>
                                <form
                                    method="post"
                                    action="/admin/billing/{{ $c->id }}/verify"
                                    style="display: inline"
                                >
                                    @csrf
                                    <button class="quiet">Verify</button>
                                </form>
                                <form
                                    method="post"
                                    action="/admin/billing/{{ $c->id }}/fail"
                                    style="display: inline"
                                    onsubmit="
                                        return confirm(
                                            'Mark this checkout failed? Only do this if the customer did not pay — a real payment still activates on verify.',
                                        );
                                    "
                                >
                                    @csrf
                                    <button class="quiet">Mark failed</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="empty">
                                No pending checkouts.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($pendingCheckouts->hasPages())
            <div class="pager">
                <span
                    >Page {{ $pendingCheckouts->currentPage() }} of {{ $pendingCheckouts->lastPage() }} · {{ $pendingCheckouts->total() }} checkouts</span
                >
                <nav>
                    @if (!$pendingCheckouts->onFirstPage())
                        <a
                            class="quiet"
                            href="{{ $pendingCheckouts->previousPageUrl() }}#checkouts"
                            >Previous</a
                        >
                    @endif
                    @if ($pendingCheckouts->hasMorePages())
                        <a
                            class="quiet"
                            href="{{ $pendingCheckouts->nextPageUrl() }}#checkouts"
                            >Next</a
                        >
                    @endif
                </nav>
            </div>
        @endif
    </section>
    <section id="failed">
        <h2>Failed webhook events</h2>
        <p>Resolve the provider or configuration issue before retrying. No message contents are shown here.</p>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Type</th>
                        <th>Store</th>
                        <th>Attempts</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($failedList as $e)
                        <tr>
                            <td>{{ $e->id }}</td>
                            <td>{{ $e->kind }}</td>
                            <td>{{ $e->store_id ?? 'Platform' }}</td>
                            <td>{{ $e->attempts }}</td>
                            <td>
                                <form
                                    method="post"
                                    action="/admin/events/{{ $e->id }}/retry"
                                >
                                    @csrf
                                    <button class="quiet">Retry</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="empty">No failed events.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($failedList->hasPages())
            <div class="pager">
                <span
                    >Page {{ $failedList->currentPage() }} of {{ $failedList->lastPage() }} · {{ $failedList->total() }} events</span
                >
                <nav>
                    @if (!$failedList->onFirstPage())
                        <a
                            class="quiet"
                            href="{{ $failedList->previousPageUrl() }}#failed"
                            >Previous</a
                        >
                    @endif
                    @if ($failedList->hasMorePages())
                        <a
                            class="quiet"
                            href="{{ $failedList->nextPageUrl() }}#failed"
                            >Next</a
                        >
                    @endif
                </nav>
            </div>
        @endif
    </section>
    <section id="messages">
        <h2>Failed WhatsApp messages</h2>
        <p>Messages the worker could not deliver after 10 attempts. Requeue resets the attempt counter; messages outside the customer's 24-hour window expire instead of sending.</p>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Store</th>
                        <th>Customer</th>
                        <th>Attempts</th>
                        <th>Last tried</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($failedMessages as $m)
                        <tr>
                            <td>{{ $m->id }}</td>
                            <td>{{ $m->store_name }}</td>
                            <td>{{ $m->phone }}</td>
                            <td>{{ $m->attempts }}</td>
                            <td>{{ $m->updated_at }}</td>
                            <td>
                                <form
                                    method="post"
                                    action="/admin/messages/{{ $m->id }}/retry"
                                >
                                    @csrf
                                    <button class="quiet">Requeue</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="empty">
                                No failed messages.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($failedMessages->hasPages())
            <div class="pager">
                <span
                    >Page {{ $failedMessages->currentPage() }} of {{ $failedMessages->lastPage() }} · {{ $failedMessages->total() }} messages</span
                >
                <nav>
                    @if (!$failedMessages->onFirstPage())
                        <a
                            class="quiet"
                            href="{{ $failedMessages->previousPageUrl() }}#messages"
                            >Previous</a
                        >
                    @endif
                    @if ($failedMessages->hasMorePages())
                        <a
                            class="quiet"
                            href="{{ $failedMessages->nextPageUrl() }}#messages"
                            >Next</a
                        >
                    @endif
                </nav>
            </div>
        @endif
    </section>
    <section id="audit">
        <h2>Audit activity</h2>
        <p>Administrative and merchant changes, newest first; secrets are never shown here.</p>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Time</th>
                        <th>Actor</th>
                        <th>Action</th>
                        <th>Store ID</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($audit as $a)
                        <tr>
                            <td>{{ $a->created_at }}</td>
                            <td>{{ $a->actor ?? 'System' }}</td>
                            <td>{{ $a->action }}</td>
                            <td>{{ $a->store_id ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="empty">No activity yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($audit->hasPages())
            <div class="pager">
                <span
                    >Page {{ $audit->currentPage() }} of {{ $audit->lastPage() }} · {{ $audit->total() }} entries</span
                >
                <nav>
                    @if (!$audit->onFirstPage())
                        <a
                            class="quiet"
                            href="{{ $audit->previousPageUrl() }}#audit"
                            >Previous</a
                        >
                    @endif
                    @if ($audit->hasMorePages())
                        <a
                            class="quiet"
                            href="{{ $audit->nextPageUrl() }}#audit"
                            >Next</a
                        >
                    @endif
                </nav>
            </div>
        @endif
    </section>
@endsection
