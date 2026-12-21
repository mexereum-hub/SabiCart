@extends ('layout', ['title' => 'Deletion requests'])
@section ('content')
    <div class="page-head">
        <div>
            <div class="eyebrow">ADMIN</div>
            <h1>Account deletion requests</h1>
            <p>Owners request deletion from Account security. Fulfilment is manual — verify identity per the data-deletion policy, perform the deletion, then mark the request completed with a note.</p>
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
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Requester</th>
                        <th>Store</th>
                        <th>Requested</th>
                        <th>Reason</th>
                        <th>Status</th>
                        <th>Handled by</th>
                        <th>Update</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($requests as $q)
                        <tr>
                            <td>{{ $q->id }}</td>
                            <td>
                                <strong>{{ $q->user_name ?? $q->email }}</strong
                                ><br /><small>{{ $q->email }}</small>
                            </td>
                            <td>{{ $q->store_name ?? '—' }}</td>
                            <td>{{ $q->created_at }}</td>
                            <td style="white-space: normal; max-width: 260px">
                                {{ $q->reason ?: '—' }}
                                @if ($q->note)
                                    <br
                                    /><small>Note: {{ $q->note }}</small>
                                @endif
                            </td>
                            <td><span class="badge">{{ $q->status }}</span></td>
                            <td>
                                {{ $q->handler_name ?? '—' }}
                                @if ($q->handled_at)
                                    <br
                                    /><small>{{ $q->handled_at }}</small>
                                @endif
                            </td>
                            <td>
                                @if ($q->status !== 'completed')
                                    <form
                                        method="post"
                                        action="/admin/deletion-requests/{{ $q->id }}"
                                        class="stack"
                                        style="gap: 6px"
                                    >
                                        @csrf
                                        <input
                                            type="hidden"
                                            name="status"
                                            value="{{ $q->status === 'pending' ? 'completed' : 'pending' }}"
                                        />
                                        <input
                                            name="note"
                                            placeholder="Note (optional)"
                                            maxlength="1000"
                                        />
                                        <button
                                            class="quiet"
                                            type="submit"
                                            style="justify-self: start"
                                        >
                                            {{ $q->status === 'pending' ? 'Mark completed' : 'Reopen' }}
                                        </button>
                                    </form>
                                    @if ($q->status === 'cancelled')
                                        <form
                                            method="post"
                                            action="/admin/deletion-requests/{{ $q->id }}"
                                            style="margin-top: 6px"
                                        >
                                            @csrf
                                            <input
                                                type="hidden"
                                                name="status"
                                                value="completed"
                                            />
                                            <button
                                                class="quiet"
                                                type="submit"
                                                style="justify-self: start"
                                            >
                                                Mark completed
                                            </button>
                                        </form>
                                    @endif
                                @else
                                    <span class="muted">Closed</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="empty">
                                No deletion requests.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $requests->links() }}
    </section>
@endsection
