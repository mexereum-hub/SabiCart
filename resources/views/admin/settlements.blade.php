@extends ('layout', ['title' => 'Settlements'])
@section ('content')
    <div class="page-head">
        <div>
            <div class="eyebrow">ADMIN</div>
            <h1>Merchant settlements</h1>
            <p>Customer payments are collected by the platform. Record each offline payout with its bank/transfer reference — batches link the exact orders they covered.</p>
        </div>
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

    <section>
        <div class="section-head">
            <div>
                <h2>Outstanding balances</h2>
                <p>Paid orders not yet covered by a settlement batch.</p>
            </div>
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Store</th>
                        <th>Orders</th>
                        <th>Gross paid</th>
                        <th>Commission</th>
                        <th>Owed to merchant</th>
                        <th>Record payout</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($outstanding as $o)
                        <tr>
                            <td><strong>{{ $o->store_name }}</strong></td>
                            <td>{{ $o->order_count }}</td>
                            <td>
                                {{ \App\Services\Money::format((int) $o->gross, $o->currency) }}
                            </td>
                            <td>
                                {{ \App\Services\Money::format((int) $o->commission, $o->currency) }}
                            </td>
                            <td>
                                <strong
                                    >{{ \App\Services\Money::format((int) $o->net, $o->currency) }}</strong
                                >
                            </td>
                            <td>
                                <form
                                    method="post"
                                    action="/admin/settlements"
                                    class="inline-form"
                                >
                                    @csrf
                                    <input
                                        type="hidden"
                                        name="store_id"
                                        value="{{ $o->store_id }}"
                                    />
                                    <input
                                        name="external_reference"
                                        placeholder="Transfer ref"
                                        required
                                        maxlength="120"
                                    />
                                    <input
                                        name="note"
                                        placeholder="Note (optional)"
                                        maxlength="200"
                                    />
                                    <button class="quiet" type="submit">
                                        Settle
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="empty">
                                Nothing outstanding — every paid order is
                                settled.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section>
        <div class="section-head">
            <div>
                <h2>Withdrawal requests</h2>
                <p>Merchant-initiated payouts. Pay with the bank transfer reference, or reject to release the orders back to the merchant.</p>
            </div>
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Store</th>
                        <th>Requested by</th>
                        <th>Orders</th>
                        <th>Gross</th>
                        <th>Fee</th>
                        <th>Transfer amount</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($withdrawalRequests as $wr)
                        <tr>
                            <td><strong>{{ $wr->id }}</strong></td>
                            <td>{{ $wr->store_name }}</td>
                            <td>{{ $wr->requester ?? '—' }}</td>
                            <td>{{ $wr->order_count }}</td>
                            <td>
                                {{ \App\Services\Money::format((int) $wr->gross_kobo, $wr->currency) }}
                            </td>
                            <td>
                                {{ \App\Services\Money::format((int) $wr->fee_kobo, $wr->currency) }}
                            </td>
                            <td>
                                <strong
                                    >{{ \App\Services\Money::format((int) $wr->net_kobo, $wr->currency) }}</strong
                                >
                            </td>
                            <td>
                                <span
                                    class="badge {{ $wr->status === 'paid' ? 'badge-success' : ($wr->status === 'pending' ? 'badge-warning' : 'badge-muted') }}"
                                    >{{ ucfirst($wr->status) }}</span
                                >
                                @if ($wr->rejection_reason)
                                    <small
                                        >{{ \Illuminate\Support\Str::limit($wr->rejection_reason, 60) }}</small
                                    >
                                @endif
                                @if ($wr->external_reference)
                                    <small
                                        ><code
                                            >{{ $wr->external_reference }}</code
                                        ></small
                                    >
                                @endif
                            </td>
                            <td>
                                @if ($wr->status === 'pending')
                                    <form
                                        method="post"
                                        action="/admin/withdrawals/{{ $wr->id }}/pay"
                                        class="inline-form"
                                    >
                                        @csrf
                                        <input
                                            name="external_reference"
                                            placeholder="Transfer ref"
                                            required
                                            maxlength="120"
                                        />
                                        <button class="quiet" type="submit">
                                            Mark paid
                                        </button>
                                    </form>
                                    <form
                                        method="post"
                                        action="/admin/withdrawals/{{ $wr->id }}/reject"
                                        class="inline-form"
                                        onsubmit="
                                            return confirm(
                                                'Reject this request? Its orders return to the merchant\'s withdrawable balance.',
                                            );
                                        "
                                    >
                                        @csrf
                                        <input
                                            name="reason"
                                            placeholder="Reason"
                                            required
                                            maxlength="200"
                                        />
                                        <button class="quiet" type="submit">
                                            Reject
                                        </button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="empty">
                                No withdrawal requests yet.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section>
        <div class="section-head">
            <div>
                <h2>Settlement batches</h2>
                <p>Every recorded payout and adjustment, newest first.</p>
            </div>
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Reference</th>
                        <th>Store</th>
                        <th>Kind</th>
                        <th>Net</th>
                        <th>Orders</th>
                        <th>External ref</th>
                        <th>Operator</th>
                        <th>Date</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($settlements as $st)
                        <tr>
                            <td>
                                <strong>{{ $st->reference }}</strong>
                                @if ($st->note)
                                    <small
                                        >{{ \Illuminate\Support\Str::limit($st->note, 80) }}</small
                                    >
                                @endif
                            </td>
                            <td>{{ $st->store_name }}</td>
                            <td>
                                {{ $st->kind === 'adjustment' ? 'Adjustment' : 'Payout' }}
                            </td>
                            <td>
                                <strong
                                    class="{{ $st->net_kobo < 0 ? 'word' : '' }}"
                                    >{{ \App\Services\Money::format((int) $st->net_kobo, $st->store_currency) }}</strong
                                >
                                @if ($st->kind === 'payout')
                                    <small
                                        >of {{ \App\Services\Money::format((int) $st->gross_kobo, $st->store_currency) }} gross</small
                                    >
                                @endif
                            </td>
                            <td>{{ $st->order_count ?: '—' }}</td>
                            <td><code>{{ $st->external_reference }}</code></td>
                            <td>{{ $st->operator ?? '—' }}</td>
                            <td>{{ $st->settled_at }}</td>
                            <td>
                                <span
                                    class="badge {{ $st->status === 'settled' ? 'badge-success' : 'badge-muted' }}"
                                    >{{ ucfirst($st->status) }}</span
                                >
                                @if ($st->post_refund_count > 0)
                                    <small class="badge badge-warning"
                                        >{{ $st->post_refund_count }} refunded
                                        after payout</small
                                    >
                                @endif
                            </td>
                            <td>
                                @if ($st->status === 'settled' && $st->kind === 'payout')
                                    <form
                                        method="post"
                                        action="/admin/settlements/{{ $st->id }}/void"
                                        onsubmit="
                                            return confirm(
                                                'Void this settlement? Its orders return to outstanding — only do this if the transfer was reversed.',
                                            );
                                        "
                                    >
                                        @csrf
                                        <button class="quiet">Void</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="empty">
                                No settlements recorded yet.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($settlements->hasPages())
            <div class="pager">
                <span
                    >Page {{ $settlements->currentPage() }} of {{ $settlements->lastPage() }} · {{ $settlements->total() }} batches</span
                >
                <nav>
                    @if (!$settlements->onFirstPage())
                        <a
                            class="quiet"
                            href="{{ $settlements->previousPageUrl() }}"
                            >Previous</a
                        >
                    @endif
                    @if ($settlements->hasMorePages())
                        <a
                            class="quiet"
                            href="{{ $settlements->nextPageUrl() }}"
                            >Next</a
                        >
                    @endif
                </nav>
            </div>
        @endif
    </section>

    <section>
        <div class="section-head">
            <div>
                <h2>Record adjustment</h2>
                <p>Signed correction for a refund or dispute discovered after a payout. Negative amounts reduce what the merchant is owed; positive amounts restore it.</p>
            </div>
        </div>
        <form
            method="post"
            action="/admin/settlements/adjustment"
            class="form-grid"
        >
            @csrf
            <label
                >Store
                <select name="store_id" required>
                    @foreach ($stores as $st)
                        <option value="{{ $st->id }}">
                            {{ $st->name }} ({{ $st->currency }})
                        </option>
                    @endforeach
                </select>
            </label>
            <label
                >Amount (negative = clawback)<input
                    name="amount"
                    type="number"
                    step="0.01"
                    required
                    placeholder="-1500.00"
            /></label>
            <label
                >External reference<input
                    name="external_reference"
                    required
                    maxlength="120"
                    placeholder="Reversal ref / credit note"
            /></label>
            <label
                >Reason<textarea
                    name="note"
                    required
                    maxlength="1000"
                    placeholder="e.g. Order ord… refunded after the May payout"
                ></textarea>
            </label>
            <button type="submit">Record adjustment</button>
        </form>
    </section>
@endsection
