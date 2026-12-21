@extends ("layout", ["title"=>"Audit trail"])
@section ("content")
    <div class="page-head">
        <div>
            <div class="eyebrow">PLATFORM</div>
            <h1>Audit trail</h1>
            <p>Administrative and merchant changes, newest first.</p>
        </div>
    </div>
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
                        <a class="quiet" href="{{ $audit->previousPageUrl() }}"
                            >Previous</a
                        >
                    @endif
                    @if ($audit->hasMorePages())
                        <a class="quiet" href="{{ $audit->nextPageUrl() }}"
                            >Next</a
                        >
                    @endif
                </nav>
            </div>
        @endif
    </section>
@endsection
