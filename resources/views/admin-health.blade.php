@extends ('layout', ['title'=>'System health'])
@section ('content')
    <a class="back" href="/admin">← Back to dashboard</a>
    <div class="page-head">
        <div>
            <div class="eyebrow">PLATFORM</div>
            <h1>System health</h1>
            <p>Live snapshot of queues, workers and subscriptions — generated {{ $h['generated_at'] }}.</p>
        </div>
    </div>
    @if ($issues)
        <div class="error" role="alert">
            <strong>{{ count($issues) }} item(s) need attention</strong>
            <ul>
                @foreach ($issues as $i)
                    <li>{{ $i }}</li>
                @endforeach
            </ul>
        </div>
    @else
        <div class="notice" role="status">
            All clear — every queue is empty or flowing and the worker is
            healthy.
        </div>
    @endif
    <div class="stats">
        <div>
            <span>Worker last run</span
            ><strong
                class="word"
                >{{ $h['worker_last_run'] ? \Illuminate\Support\Carbon::parse($h['worker_last_run'])->diffForHumans() : 'Never' }}</strong
            ><small
                >{{ $h['worker_last_run'] ?? 'No heartbeat recorded yet' }}
                @if ($h['worker_last_stats'] ?? null) · last run:{{ $h['worker_last_stats']['webhooks_done'] ?? 0 }}webhooks,{{ $h['worker_last_stats']['checkouts_initialized'] ?? 0 }}checkouts,{{ $h['worker_last_stats']['messages_sent'] ?? 0 }}sent{{ ($h['worker_last_stats']['backlog']['webhooks'] ?? 0) + ($h['worker_last_stats']['backlog']['checkouts'] ?? 0) + ($h['worker_last_stats']['backlog']['messages'] ?? 0) > 0 ? ' · backlog '.($h['worker_last_stats']['backlog']['webhooks'] + $h['worker_last_stats']['backlog']['checkouts'] + $h['worker_last_stats']['backlog']['messages']) : '' }}@endif
            </small>
        </div>
        <div>
            <span>Webhook events</span
            ><strong
                >{{ $h['webhook_pending'] }} pending · {{ $h['webhook_failed'] }} failed</strong
            ><small>{{ $h['webhook_failed_24h'] }} failed in last 24h</small>
        </div>
        <div>
            <span>WhatsApp messages</span
            ><strong
                >{{ $h['messages_pending'] }} pending · {{ $h['messages_failed'] }} failed</strong
            ><small>{{ $h['messages_expired_24h'] }} expired in last 24h</small>
        </div>
        <div>
            <span>Pending checkouts</span
            ><strong>{{ $h['checkouts_pending'] }}</strong
            ><small>Subscription payments awaiting reconciliation</small>
        </div>
        <div>
            <span>Pending orders</span
            ><strong>{{ $h['orders_pending'] }}</strong
            ><small
                >{{ $h['orders_stale'] }} older than 24h · {{ $h['orders_unverified'] ?? 0 }} never
                verified{{ ($h['orders_verify_errors'] ?? 0) ? ' · '.$h['orders_verify_errors'].' verify errors' : '' }}{{ ($h['orders_checkout_exhausted'] ?? 0) ? ' · '.$h['orders_checkout_exhausted'].' checkout exhausted' : '' }}{{ ($h['orders_refund_due'] ?? 0) ? ' · '.$h['orders_refund_due'].' refund due' : '' }}</small
            >
        </div>
        <div>
            <span>Unsettled orders</span
            ><strong>{{ $h['settlements_outstanding_count'] ?? 0 }}</strong
            ><small
                >{{ $h['settlements_oldest_outstanding'] ?? 'None outstanding' }} oldest
                · <a href="/admin/settlements">record payout</a></small
            >
        </div>
        <div>
            <span>Subscriptions expiring ≤7d</span
            ><strong>{{ $h['subs_expiring_7d'] }}</strong
            ><small>Active paid subscriptions</small>
        </div>
    </div>
    <div class="columns">
        <section>
            <h2>Queue detail</h2>
            <div class="compact-list">
                <div>
                    <span>Oldest pending webhook</span
                    ><span>{{ $h['webhook_oldest_pending'] ?? '—' }}</span>
                </div>
                <div>
                    <span>Oldest pending message</span
                    ><span>{{ $h['messages_oldest_pending'] ?? '—' }}</span>
                </div>
                <div>
                    <span>Oldest unchecked order</span
                    ><span>{{ $h['orders_oldest_unchecked'] ?? '—' }}</span>
                </div>
                <div>
                    <span>Oldest unsettled paid order</span
                    ><span
                        >{{ $h['settlements_oldest_outstanding'] ?? '—' }}</span
                    >
                </div>
                <div>
                    <span>Failed webhook events</span
                    ><span><a href="/admin">Review &amp; retry</a></span>
                </div>
                <div>
                    <span>Failed WhatsApp messages</span
                    ><span><a href="/admin">Review &amp; requeue</a></span>
                </div>
                <div>
                    <span>Pending subscription checkouts</span
                    ><span><a href="/admin">Reconcile</a></span>
                </div>
                <div>
                    <span>Stale pending orders</span
                    ><span
                        ><a href="/admin/orders?stale=1">Filter orders</a></span
                    >
                </div>
            </div>
        </section>
        <section>
            <h2>Stores</h2>
            <div class="compact-list">
                <div>
                    <span>Active</span><span>{{ $h['stores_active'] }}</span>
                </div>
                <div>
                    <span>Suspended</span
                    ><span>{{ $h['stores_suspended'] }}</span>
                </div>
                <div>
                    <span>Awaiting first payment</span
                    ><span>{{ $h['stores_pending'] }}</span>
                </div>
                <div>
                    <span>Verification pending review</span
                    ><span>{{ $h['verifications_pending'] ?? 0 }}</span>
                </div>
                <div>
                    <span>Verification failed</span
                    ><span>{{ $h['verifications_failed'] ?? 0 }}</span>
                </div>
            </div>
            <p><a href="/admin/stores">Review store verification</a> in the dashboard.</p>
            <p class="muted">A daily digest email is sent to superadmins at 07:00 when any of these signals needs attention.</p>
        </section>
    </div>
@endsection
