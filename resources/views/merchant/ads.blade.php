@extends ('layout', ['title' => 'Advertising'])
@section ('content')
    <div class="page-head">
        <div>
            <div class="eyebrow">ADVERTISING</div>
            <h1>Ad Campaigns</h1>
            <p>Run ads on other SabiCart dashboards. Pay the prepaid fee securely via Paystack — your campaign goes live for its full duration once payment is verified and the platform approves it. Opted-in WhatsApp shoppers who tap "View offer" earn NGN shipping credit from your reward budget.</p>
        </div>
        <a class="button" href="#new-ad">+ New ad</a>
    </div>

    @if (session('message'))
        <div class="notice" role="status">{{ session('message') }}</div>
    @endif
    @if ($errors->any())
        <div class="error" role="alert">
            <ul>
                @foreach ($errors->all() as $e)
                    <li>{{ $e }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <section id="new-ad" class="editor">
        <summary>Create a new ad campaign</summary>
        <form class="form-grid stack" method="post" action="/merchant/ads">
            @csrf
            <label
                >Ad title<input
                    name="title"
                    maxlength="120"
                    required
                    placeholder="e.g. Lagos Shoe Store — Winter Sale"
            /></label>
            <label
                >Ad description<textarea
                    name="body"
                    maxlength="500"
                    placeholder="What shoppers will see. Keep it short and compelling."
                ></textarea>
            </label>
            <label
                >Destination URL<input
                    name="destination_url"
                    type="url"
                    required
                    placeholder="https://wa.me/2348012345678?text=..."
            /></label>
            <label
                >Image URL (optional)<input
                    name="image_url"
                    type="url"
                    placeholder="https://your-store.com/ad-image.jpg"
            /></label>
            <label
                >Prepaid fee (₦ NGN)<input
                    name="fee"
                    type="number"
                    min="{{ \App\Services\Ad::MIN_FEE_KOBO / 100 }}"
                    required
                    value="{{ \App\Services\Ad::MIN_FEE_KOBO / 100 }}"
                /><small
                    >Minimum ₦{{ number_format(\App\Services\Ad::MIN_FEE_KOBO / 100) }} for
                    7 days. Charged via Paystack after you create the
                    draft.</small
                ></label
            >
            <label
                >Duration (days)<input
                    name="duration_days"
                    type="number"
                    min="1"
                    max="365"
                    value="7"
            /></label>
            <label
                >Reward per view (₦ NGN)<input
                    name="reward_per_click"
                    type="number"
                    min="0"
                    max="1000000"
                    value="50"
                /><small
                    >Fixed NGN amount each opted-in shopper earns for tapping
                    "View offer" — credited to their shipping balance after
                    their next paid order.</small
                ></label
            >
            <label
                >Reward budget (₦ NGN, optional)<input
                    name="reward_budget"
                    type="number"
                    min="0"
                    max="100000000"
                    placeholder="Defaults to your full fee"
                /><small
                    >Total NGN reward pool for the campaign. Leave blank to
                    allow rewards up to your full ad fee; set a cap to limit
                    spend.</small
                ></label
            >
            <button type="submit">Create ad draft</button>
        </form>
        <div class="ad-preview">
            <h3>Dashboard preview</h3>
            <p class="muted">This is how your campaign looks on other merchants' dashboards.</p>
            <section class="sponsored-card" id="ad-preview-card">
                <div class="sponsored-head">
                    <span class="badge">Sponsored</span>
                    <span class="quiet sponsored-dismiss">Hide</span>
                </div>
                <div class="sponsored-body">
                    <img
                        class="sponsored-img"
                        id="ad-preview-img"
                        src=""
                        alt=""
                        hidden
                    />
                    <div class="sponsored-text">
                        <strong id="ad-preview-title"
                            >Your ad title appears here</strong
                        >
                        <p id="ad-preview-body">Your ad description appears here.</p>
                    </div>
                </div>
                <span class="button sponsored-cta">View offer →</span>
            </section>
        </div>
        <script>
            (function () {
                var form = document.querySelector("#new-ad form");
                var card = document.getElementById("ad-preview-card");
                var img = document.getElementById("ad-preview-img");
                var title = document.getElementById("ad-preview-title");
                var body = document.getElementById("ad-preview-body");
                function sync() {
                    var t = form.title.value.trim();
                    var b = form.body.value.trim();
                    var u = form.image_url.value.trim();
                    title.textContent = t || "Your ad title appears here";
                    body.textContent = b || "Your ad description appears here.";
                    body.hidden = !b;
                    if (u) {
                        img.src = u;
                        img.alt = t;
                        img.hidden = false;
                    } else {
                        img.hidden = true;
                        img.removeAttribute("src");
                    }
                }
                ["title", "body", "image_url"].forEach(function (n) {
                    form[n].addEventListener("input", sync);
                });
            })();
        </script>
    </section>

    <section>
        <div class="page-head">
            <div>
                <h2>Dashboard placement</h2>
                <p>Other merchants' dashboards can show one sponsored offer. You never see your own ads here.</p>
            </div>
        </div>
        <form
            method="post"
            action="/merchant/ads/visibility"
            class="inline-form"
        >
            @csrf
            <input
                type="hidden"
                name="enabled"
                value="{{ $adsEnabled ? 0 : 1 }}"
            />
            <p
                class="muted"
                style="margin: 0"
            >Sponsored ads on my dashboard are currently <strong>{{ $adsEnabled ? 'ON' : 'OFF' }}</strong>.</p>
            <button class="quiet" type="submit">
                {{ $adsEnabled ? 'Turn off' : 'Turn on' }}
            </button>
        </form>
    </section>

    <section>
        <div class="page-head">
            <div>
                <h2>Your campaigns</h2>
                <p>Your campaigns. Drafts must be paid, then approved by the platform, before going live.</p>
            </div>
        </div>
        @if ($ads->isEmpty())
            <p class="empty">No ad campaigns yet. Create your first campaign above.</p>
        @else
            <div class="table-wrap ads-table">
                <table>
                    <thead>
                        <tr>
                            <th>Title</th>
                            <th>Fee</th>
                            <th>State</th>
                            <th>Impressions</th>
                            <th>Clicks</th>
                            <th>Expires</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($ads as $ad)
                            <tr>
                                <td>
                                    <strong>{{ $ad->title }}</strong
                                    ><small>{{ $ad->body ?? '—' }}</small
                                    ><small
                                        >Reward:
                                        @if (($ad->reward_per_click_kobo ?? 0) > 0)
                                            {{ \App\Services\Ad::formatNaira($ad->reward_per_click_kobo) }}
                                            per view · budget
                                            {{ \App\Services\Ad::formatNaira($ad->reward_budget_kobo) }}
                                        @else
                                            {{ $ad->reward_percent }}% of fee
                                            per view · budget
                                            {{ \App\Services\Ad::formatNaira($ad->reward_budget_kobo) }}
                                        @endif
                                    </small>
                                </td>
                                <td>
                                    {{ \App\Services\Ad::formatNaira($ad->fee_kobo) }}
                                </td>
                                @php [$stateLabel, $stateClass] = \App\Services\Ad::stateBadge($ad); @endphp
                                <td>
                                    <span
                                        class="badge badge-{{ $stateClass }}"
                                        >{{ $stateLabel }}</span
                                    >
                                    @if ($ad->payment_status === 'paid' && $ad->paid_at)
                                        <small
                                            >Paid {{ \Illuminate\Support\Carbon::parse($ad->paid_at)->format('M j, Y') }}</small
                                        >
                                    @elseif ($ad->payment_reference)
                                        <small
                                            >Ref: {{ \Illuminate\Support\Str::limit($ad->payment_reference, 18) }}</small
                                        >
                                    @endif
                                    @if ($ad->status === 'draft' && $ad->payment_status === 'paid')
                                        <small>In review queue</small>
                                    @endif
                                    @if ($ad->rejection_reason && $ad->status === 'rejected')
                                        <small
                                            >{{ $ad->rejection_reason }}</small
                                        >
                                    @endif
                                </td>
                                <td>{{ $ad->impressions }}</td>
                                <td>{{ $ad->clicks }}</td>
                                <td>
                                    {{ $ad->expires_at ?? 'Starts on approval' }}
                                </td>
                                <td>
                                    @if (in_array($ad->status, ['active','paused']))
                                        <form
                                            method="post"
                                            action="/merchant/ads/{{ $ad->id }}/toggle"
                                            style="display: inline"
                                        >
                                            @csrf
                                            <input
                                                type="hidden"
                                                name="pause"
                                                value="{{ $ad->status==='active' ? 1 : 0 }}"
                                            />
                                            <button class="quiet">
                                                {{ $ad->status==='active' ? 'Pause' : 'Resume' }}
                                            </button>
                                        </form>
                                    @elseif ($ad->status==='draft' && $ad->payment_status !== 'paid')
                                        <form
                                            method="post"
                                            action="/merchant/ads/{{ $ad->id }}/pay"
                                            style="display: inline"
                                        >
                                            @csrf
                                            <button class="quiet">
                                                {{ $ad->payment_status === 'pending' && $ad->checkout_url ? 'Resume payment' : 'Pay ' . \App\Services\Ad::formatNaira($ad->fee_kobo) }}
                                            </button>
                                        </form>
                                    @elseif ($ad->status==='draft')
                                        <span class="quiet"
                                            >Awaiting approval</span
                                        >
                                    @else
                                        <span class="quiet">Rejected</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="ad-cards">
                @foreach ($ads as $ad)
                    @php [$stateLabel, $stateClass] = \App\Services\Ad::stateBadge($ad); @endphp
                    <div class="ad-card">
                        <div class="ad-card-top">
                            <strong>{{ $ad->title }}</strong>
                            <span
                                class="badge badge-{{ $stateClass }}"
                                >{{ $stateLabel }}</span
                            >
                        </div>
                        @if ($ad->body)
                            <p class="ad-card-body">{{ $ad->body }}</p>
                        @endif
                        <div class="ad-card-meta">
                            <span
                                >Fee {{ \App\Services\Ad::formatNaira($ad->fee_kobo) }}</span
                            >
                            <span
                                >{{ $ad->impressions }} views · {{ $ad->clicks }} clicks</span
                            >
                            <span
                                >{{ $ad->expires_at ? 'Ends '.\Illuminate\Support\Carbon::parse($ad->expires_at)->format('M j') : 'Starts on approval' }}</span
                            >
                        </div>
                        <div class="ad-card-reward">
                            @if (($ad->reward_per_click_kobo ?? 0) > 0)
                                {{ \App\Services\Ad::formatNaira($ad->reward_per_click_kobo) }} per view · budget {{ \App\Services\Ad::formatNaira($ad->reward_budget_kobo) }}
                            @else
                                {{ $ad->reward_percent }}% of fee per view · budget {{ \App\Services\Ad::formatNaira($ad->reward_budget_kobo) }}
                            @endif
                        </div>
                        <div class="ad-card-actions">
                            @if (in_array($ad->status, ['active','paused']))
                                <form
                                    method="post"
                                    action="/merchant/ads/{{ $ad->id }}/toggle"
                                >
                                    @csrf
                                    <input
                                        type="hidden"
                                        name="pause"
                                        value="{{ $ad->status==='active' ? 1 : 0 }}"
                                    />
                                    <button class="quiet">
                                        {{ $ad->status==='active' ? 'Pause' : 'Resume' }}
                                    </button>
                                </form>
                            @elseif ($ad->status==='draft' && $ad->payment_status !== 'paid')
                                <form
                                    method="post"
                                    action="/merchant/ads/{{ $ad->id }}/pay"
                                >
                                    @csrf
                                    <button class="quiet">
                                        {{ $ad->payment_status === 'pending' && $ad->checkout_url ? 'Resume payment' : 'Pay ' . \App\Services\Ad::formatNaira($ad->fee_kobo) }}
                                    </button>
                                </form>
                            @elseif ($ad->status==='draft')
                                <span class="quiet">Awaiting approval</span>
                            @else
                                <span class="quiet">Rejected</span>
                            @endif
                        </div>
                        @if ($ad->rejection_reason && $ad->status === 'rejected')
                            <small
                                class="ad-card-reason"
                                >{{ $ad->rejection_reason }}</small
                            >
                        @endif
                    </div>
                @endforeach
            </div>
        @endif
    </section>

    <p class="muted">Ads are reviewed by the platform before going live. No shopper personal data is shared with advertisers — only aggregated impression and click counts.</p>
@endsection
