@extends ('layout', ['title' => 'Ad Moderation'])
@section ('content')
    <div class="page-head">
        <div>
            <div class="eyebrow">PLATFORM</div>
            <h1>Ad Moderation</h1>
            <p>Campaigns go live only after the prepaid fee is verified (Paystack or a recorded manual receipt) and the ad is approved.</p>
        </div>
    </div>

    @if (session('message'))
        <div class="notice" role="status">{{ session('message') }}</div>
    @endif

    @if ($ads->isEmpty())
        <p class="empty">No ad campaigns to review.</p>
    @else
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Ad</th>
                        <th>Merchant</th>
                        <th>Fee</th>
                        <th>Payment</th>
                        <th>Status</th>
                        <th>Impressions</th>
                        <th>Clicks</th>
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
                                        per view
                                    @else
                                        {{ $ad->reward_percent }}% of fee
                                    @endif
                                    · budget {{ \App\Services\Ad::formatNaira($ad->reward_budget_kobo) }} · {{ $ad->duration_days ?? 7 }}d
                                    from approval</small
                                >
                            </td>
                            <td>
                                {{ $ad->merchant_name }}<br /><small
                                    >{{ $ad->merchant_email }}</small
                                >
                            </td>
                            <td>
                                {{ \App\Services\Ad::formatNaira($ad->fee_kobo) }}
                            </td>
                            <td>
                                @if ($ad->payment_status === 'paid')
                                    <span class="badge badge-success"
                                        >Paid</span
                                    >
                                    <small
                                        >{{ $ad->payment_reference ?? '' }}</small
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
                            </td>
                            <td>{{ $ad->impressions }}</td>
                            <td>{{ $ad->clicks }}</td>
                            <td>
                                @if ($ad->status === 'draft')
                                    @if ($ad->payment_status === 'paid')
                                        <form
                                            method="post"
                                            action="/admin/ads/{{ $ad->id }}/approve"
                                            style="display: inline"
                                        >
                                            @csrf
                                            <button class="quiet">
                                                Approve
                                            </button>
                                        </form>
                                    @else
                                        <span class="quiet"
                                            >Awaiting payment</span
                                        >
                                        <details
                                            class="editor"
                                            style="display: inline"
                                        >
                                            <summary>Mark paid</summary>
                                            <form
                                                method="post"
                                                action="/admin/ads/{{ $ad->id }}/mark-paid"
                                            >
                                                @csrf
                                                <input
                                                    name="receipt"
                                                    required
                                                    maxlength="120"
                                                    placeholder="Bank transfer ref / receipt no."
                                                />
                                                <button class="quiet">
                                                    Record payment
                                                </button>
                                            </form>
                                        </details>
                                    @endif
                                    <form
                                        method="post"
                                        action="/admin/ads/{{ $ad->id }}/reject"
                                        style="display: inline"
                                    >
                                        @csrf
                                        <button class="quiet">Reject</button>
                                    </form>
                                @elseif ($ad->status === 'rejected')
                                    <span class="quiet"
                                        >Rejected: {{ $ad->rejection_reason ?? '—' }}</span
                                    >
                                @else
                                    <span class="quiet">Live</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
