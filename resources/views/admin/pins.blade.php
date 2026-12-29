@extends ("layout", ["title"=>"Access PINs"])
@section ("content")
    <div class="page-head">
        <div>
            <div class="eyebrow">PLATFORM</div>
            <h1>Access PINs</h1>
            <p>Free-access codes merchants redeem on the billing page. A PIN grants the store free selling access — no subscription and no commission — for its duration, stacked on top of any access the store already has.</p>
        </div>
    </div>
    @if (session('pin_code'))
        <section>
            <h2>New PIN — copy it now</h2>
            <p>
                <strong
                    style="font-size: 1.4rem; letter-spacing: 0.08em"
                    >{{ session('pin_code') }}</strong
                >
                — the full code is shown only once. It is stored hashed and
                cannot be recovered later.
            </p>
        </section>
    @endif
    <section id="pins">
        <h2>Generate a PIN</h2>
        <p>Leave "Max uses" empty for an unlimited campaign PIN, or set a number for single/few-use codes. "Email" sends the code with redemption instructions in one step.</p>
        <form class="form-grid" method="post" action="/admin/pins">
            @csrf
            <label
                >Label / campaign<input
                    name="label"
                    maxlength="80"
                    placeholder="e.g. TikTok launch week" /></label
            ><label
                >Access duration<input
                    name="duration"
                    type="number"
                    min="1"
                    max="8760"
                    value="7"
                    required /></label
            ><label
                >Unit<select name="unit">
                    <option value="hours">Hours</option>
                    <option value="days" selected>Days</option>
                    <option value="weeks">Weeks</option>
                </select></label
            ><label
                >Max uses (blank = unlimited)<input
                    name="max_uses"
                    type="number"
                    min="1"
                    placeholder="Unlimited" /></label
            ><label
                >PIN expires after<input name="expires_at" type="date" /></label
            ><label
                >Email code to<input
                    name="email"
                    type="email"
                    placeholder="merchant@example.com" /></label
            ><button>Generate PIN</button>
        </form>
        <div class="compact-list">
            @forelse ($pins as $p)
                <div>
                    <span
                        ><strong>{{ $p->code_prefix }}••••-••••-••••</strong
                        ><small
                            >{{ $p->label ?: 'No label' }} · {{ $p->duration_label }} free
                            · {{ $p->max_uses === null ? 'unlimited uses' : $p->uses_count.'/'.$p->max_uses.' uses' }} · {{ $p->redemptions }} redemption{{ $p->redemptions === 1 ? '' : 's' }} · {{ $p->expires_at ? 'redeem by '.\Illuminate\Support\Carbon::parse($p->expires_at)->toFormattedDateString() : 'no expiry' }} ·
                            by {{ $p->creator ?: 'admin' }} ·
                            <a href="#pin-{{ $p->id }}">Details</a></small
                        ></span
                    >
                    <form
                        method="post"
                        action="/admin/pins/{{ $p->id }}/status"
                    >
                        @csrf
                        <input
                            type="hidden"
                            name="active"
                            value="{{ $p->active ? 0 : 1 }}"
                        /><button class="quiet">
                            {{ $p->active ? 'Disable' : 'Enable' }}
                        </button>
                    </form>
                </div>
                <details id="pin-{{ $p->id }}" class="editor">
                    <summary>{{ $p->code_prefix }} details</summary>
                    <p class="muted">PIN {{ $p->active ? 'active' : 'disabled' }} · created {{ $p->created_at }} · uses {{ $p->uses_count }} · {{ $p->duration_hours }} hours of access per redemption. Disabling stops new redemptions — access already granted still runs to its end date. To cut access immediately, suspend the store.</p>
                </details>
            @empty
                <p>No access PINs yet.</p>
            @endforelse
        </div>
    </section>
@endsection
