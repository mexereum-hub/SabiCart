@extends ('layout', ['title' => 'Advertising'])
@section ('content')
    <div class="page-head">
        <div>
            <div class="eyebrow">ADVERTISING</div>
            <h1>Ad Campaigns</h1>
            <p>Run ads on other SabiCart dashboards. Pay the prepaid fee securely via Paystack — your ad goes live after payment is verified and the platform approves it. Shoppers who view your ad for 20+ seconds earn shipping credit from your fee.</p>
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
                >Reward % of ad fee<input
                    name="reward_percent"
                    type="number"
                    min="1"
                    max="100"
                    value="30"
                /><small
                    >Opted-in WhatsApp shoppers who tap "View offer" earn this %
                    of your fee — credited to their shipping balance after their
                    next paid order, capped by the reward budget.</small
                ></label
            >
            <button type="submit">Create ad draft</button>
        </form>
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
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Title</th>
                            <th>Fee</th>
                            <th>Payment</th>
                            <th>Status</th>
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
                                    ><small>{{ $ad->body ?? '—' }}</small>
                                </td>
                                <td>
                                    {{ \App\Services\Ad::formatNaira($ad->fee_kobo) }}
                                </td>
                                <td>
                                    @if ($ad->payment_status === 'paid')
                                        <span class="badge badge-success"
                                            >Paid</span
                                        >
                                    @elseif ($ad->payment_status === 'pending')
                                        <span class="badge badge-warning"
                                            >Processing</span
                                        >
                                    @else
                                        <span class="badge badge-muted"
                                            >Unpaid</span
                                        >
                                    @endif
                                </td>
                                <td>
                                    <span
                                        class="badge @if($ad->status==='active') badge-success @elseif($ad->status==='draft') badge-warning @elseif($ad->status==='rejected') badge-error @else badge-muted @endif"
                                        >{{ ucfirst($ad->status) }}</span
                                    >
                                    @if ($ad->status === 'draft' && $ad->payment_status === 'paid')
                                        <small>Awaiting review</small>
                                    @endif
                                </td>
                                <td>{{ $ad->impressions }}</td>
                                <td>{{ $ad->clicks }}</td>
                                <td>{{ $ad->expires_at ?? '—' }}</td>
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
        @endif
    </section>

    <p class="muted">Ads are reviewed by the platform before going live. No shopper personal data is shared with advertisers — only aggregated impression and click counts.</p>
@endsection
