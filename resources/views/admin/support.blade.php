@extends ('layout', ['title'=>'Support cases'])
@section ('content')
    <div class="page-head">
        <div>
            <div class="eyebrow">PLATFORM</div>
            <h1>Support cases</h1>
            <p>Merchant-reported issues, usually tied to an order reference. Assign an owner, track status and reply in the thread.</p>
        </div>
    </div>
    <section id="support-cases">
        <p class="muted">
            Filter:
            <a href="/admin/support">All</a> ·
            @foreach (['open', 'in_progress', 'resolved', 'closed'] as $st)
                <a
                    href="/admin/support?status={{ $st }}"
                    @if ($status===$st) style="font-weight: 700"@endif
                    >{{ str_replace('_', ' ', $st) }}</a
                >
                @if (!$loop->last) · @endif
            @endforeach
        </p>
        <div class="columns">
            <section>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Store</th>
                                <th>Subject</th>
                                <th>Order</th>
                                <th>Status</th>
                                <th>Owner</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($cases as $c)
                                <tr>
                                    <td>
                                        <strong>{{ $c->id }}</strong
                                        ><small>{{ $c->created_at }}</small>
                                    </td>
                                    <td>{{ $c->store_name }}</td>
                                    <td>
                                        {{ $c->subject }}<small
                                            >{{ $c->creator_name }} · {{ $c->note_count }} note{{ $c->note_count === 1 ? '' : 's' }}</small
                                        >
                                    </td>
                                    <td>{{ $c->order_reference ?: '—' }}</td>
                                    <td>
                                        <span
                                            class="badge"
                                            >{{ str_replace('_', ' ', $c->status) }}</span
                                        >
                                    </td>
                                    <td>{{ $c->assignee_name ?: '—' }}</td>
                                    <td>
                                        <a
                                            href="/admin/support?case={{ $c->id }}&status={{ $status }}"
                                            >Open</a
                                        >
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="muted">
                                        No cases{{ $status ? ' with this status' : '' }}.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                {{ $cases->links() }}
            </section>
            <section>
                @if ($case)
                    <h3>Case #{{ $case->id }} — {{ $case->subject }}</h3>
                    <p class="muted">
                        Store: {{ $case->store_id }} · opened by user #{{ $case->created_by ?: '?' }} · {{ $case->created_at }}
                        @if ($case->order_reference)
                            · Order
                            @if ($case->store_order_id)
                                <a
                                    href="/admin/orders/{{ $case->store_order_id }}"
                                    >{{ $case->order_reference }}</a
                                >
                            @else
                                {{ $case->order_reference }}
                            @endif
                        @endif
                    </p>
                    <form
                        method="post"
                        action="/admin/support/{{ $case->id }}"
                        class="stack"
                    >
                        @csrf
                        <label
                            >Status<select name="status">
                                @foreach (['open', 'in_progress', 'resolved', 'closed'] as $st)
                                    <option
                                        value="{{ $st }}"
                                        @selected ($case->status === $st)
                                    >
                                        {{ str_replace('_', ' ', $st) }}
                                    </option>
                                @endforeach</select
                        ></label>
                        <label
                            >Owner<select name="assigned_to">
                                <option value="">Unassigned</option>
                                @foreach ($staff as $u)
                                    <option
                                        value="{{ $u->id }}"
                                        @selected ((int) $case->assigned_to === (int) $u->id)
                                    >
                                        {{ $u->name }} ({{ $u->email }})
                                    </option>
                                @endforeach</select
                        ></label>
                        <button class="quiet">Update case</button>
                    </form>
                    <h3 style="margin-top: 18px">Thread</h3>
                    <div class="compact-list">
                        @foreach ($notes as $n)
                            <div>
                                <span
                                    ><strong
                                        >{{ $n->is_staff ? 'SabiCart team' : 'Merchant' }}</strong
                                    ><small>{{ $n->created_at }}</small
                                    ><br />{{ $n->body }}</span
                                >
                            </div>
                        @endforeach
                    </div>
                    <form
                        method="post"
                        action="/admin/support/{{ $case->id }}/notes"
                        class="stack"
                        style="margin-top: 12px"
                    >
                        @csrf
                        <label
                            >Reply to merchant<textarea
                                name="body"
                                rows="3"
                                maxlength="4000"
                                required
                                >{{ old('body') }}</textarea
                            ></label
                        ><button>Send reply</button>
                    </form>
                @else
                    <p class="muted">Select a case to see its thread, set status and owner, and reply.</p>
                @endif
            </section>
        </div>
    </section>
@endsection
