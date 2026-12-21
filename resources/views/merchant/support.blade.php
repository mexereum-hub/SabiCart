@extends ('layout', ['title'=>'Support · '.$store->name])
@section ('content')
    <div class="page-head">
        <div>
            <div class="eyebrow">{{ strtoupper($store->name) }}</div>
            <h1>Support</h1>
            <p>Cases are linked to your orders so the platform team can see the exact reference, payment and fulfillment state.</p>
        </div>
    </div>
    @include ('merchant._notices')
    <section id="support">
        <div class="columns">
            <section>
                <h3>Your cases</h3>
                <div class="compact-list">
                    @forelse ($cases as $c)
                        <div>
                            <span
                                ><a href="/merchant/support?case={{ $c->id }}"
                                    ><strong
                                        >#{{ $c->id }} {{ $c->subject }}</strong
                                    ></a
                                ><small
                                    >{{ $c->order_reference ? 'Order '.$c->order_reference.' · ' : '' }}{{ $c->updated_at }}</small
                                ></span
                            ><span
                                class="badge"
                                >{{ str_replace('_', ' ', $c->status) }}</span
                            >
                        </div>
                    @empty
                        <p class="muted">No support cases yet.</p>
                    @endforelse
                </div>
            </section>
            <section>
                @if ($case)
                    <h3>Case #{{ $case->id }} — {{ $case->subject }}</h3>
                    <p class="muted">
                        Status:
                        <strong
                            >{{ str_replace('_', ' ', $case->status) }}</strong
                        >
                        @if ($case->order_reference)
                            · Order
                            @if ($case->store_order_id)
                                <a
                                    href="/merchant/orders/{{ $case->store_order_id }}"
                                    >{{ $case->order_reference }}</a
                                >
                            @else
                                {{ $case->order_reference }}
                            @endif
                        @endif
                    </p>
                    <div class="compact-list">
                        @foreach ($notes as $n)
                            <div>
                                <span
                                    ><strong
                                        >{{ $n->is_staff ? 'SabiCart team' : 'You' }}</strong
                                    ><small>{{ $n->created_at }}</small
                                    ><br />{{ $n->body }}</span
                                >
                            </div>
                        @endforeach
                    </div>
                    <form
                        method="post"
                        action="/merchant/support/{{ $case->id }}/notes"
                        class="stack"
                        style="margin-top: 12px"
                    >
                        @csrf
                        <label
                            >Reply<textarea
                                name="body"
                                rows="3"
                                maxlength="4000"
                                required
                                placeholder="Add details — order reference, what happened, what you expected"
                                >{{ old('body') }}</textarea
                            ></label
                        ><button>Send reply</button>
                    </form>
                    <p class="muted" style="margin-top: 10px">
                        <a href="/merchant/support">← All cases</a>
                        @if ($case->store_order_id)
                            ·
                            <a
                                href="/merchant/orders/{{ $case->store_order_id }}"
                                >Open the order</a
                            >
                            for payment and fulfillment details.
                        @endif
                    </p>
                @else
                    <h3>Open a case</h3>
                    <form
                        method="post"
                        action="/merchant/support"
                        class="stack"
                    >
                        @csrf
                        <label
                            >Order reference (optional)<input
                                name="order_reference"
                                value="{{ old('order_reference', $prefillRef) }}"
                                placeholder="e.g. ordabc123..."
                                maxlength="60"
                        /></label>
                        <label
                            >Subject<input
                                name="subject"
                                value="{{ old('subject') }}"
                                maxlength="140"
                                required
                                placeholder="e.g. Customer says they paid but order is still pending"
                        /></label>
                        <label
                            >Details<textarea
                                name="body"
                                rows="4"
                                maxlength="4000"
                                required
                                placeholder="What happened, when, and what you need us to do"
                                >{{ old('body') }}</textarea
                            ></label
                        ><button>Open case</button>
                    </form>
                    <p class="muted" style="
                            margin-top: 10px;
                        ">Tip: open a case straight from an
                    <a href="/merchant/orders">order</a> using its reference.</p>
                @endif
            </section>
        </div>
    </section>
@endsection
