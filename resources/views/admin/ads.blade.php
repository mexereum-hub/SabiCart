@extends ('layout', ['title' => 'Ad Moderation'])
@section ('content')
    <div class="page-head">
        <div>
            <div class="eyebrow">PLATFORM</div>
            <h1>Ad Moderation</h1>
            <p>Review and approve or reject merchant ad campaigns before they go live.</p>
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
                                ><small>{{ $ad->body ?? '—' }}</small>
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
                                <span
                                    class="badge @if($ad->status==='active') badge-success @elseif($ad->status==='draft') badge-warning @elseif($ad->status==='rejected') badge-error @else badge-muted @endif"
                                    >{{ ucfirst($ad->status) }}</span
                                >
                            </td>
                            <td>{{ $ad->impressions }}</td>
                            <td>{{ $ad->clicks }}</td>
                            <td>
                                @if ($ad->status === 'draft')
                                    <form
                                        method="post"
                                        action="/admin/ads/{{ $ad->id }}/approve"
                                        style="display: inline"
                                    >
                                        @csrf
                                        <button class="quiet">Approve</button>
                                    </form>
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
