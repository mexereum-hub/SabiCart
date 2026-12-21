@extends ("layout", ["title"=>"Plans"])
@section ("content")
    <div class="page-head">
        <div>
            <div class="eyebrow">PLATFORM</div>
            <h1>Subscription plans</h1>
            <p>Plan pricing and Paystack mapping.</p>
        </div>
    </div>
    <section id="plans">
        <h2>Subscription plans</h2>
        <p>Create the matching plan in Paystack live mode first. Amount is in subunits. Set the Paystack plan's interval to the same duration.</p>
        <form class="stack" method="post" action="/admin/plans">
            @csrf
            <label>Plan name<input name="name" maxlength="80" required /></label
            ><label
                >Price in subunits<input
                    name="amount"
                    type="number"
                    min="1"
                    required /></label
            ><label
                >Currency<select name="currency">
                    <option>NGN</option>
                    <option>GHS</option>
                    <option>ZAR</option>
                    <option>KES</option>
                    <option>USD</option>
                </select></label
            ><label
                >Duration<select name="duration">
                    <option value="1">Monthly (1 month)</option>
                    <option value="3">Every 3 months</option>
                    <option value="6">Every 6 months</option>
                    <option value="12">Yearly (12 months)</option>
                </select></label
            ><label
                >Paystack plan code<input
                    name="paystack_plan"
                    placeholder="PLN_..."
                    required /></label
            ><button>Add plan</button>
        </form>
        <div class="compact-list">
            @forelse ($plans as $p)
                <div>
                    <span
                        ><strong>{{ $p->name }}</strong
                        ><small
                            >{{ \App\Services\Money::format((int)$p->amount,$p->currency) }} · {{ $p->duration_months == 12 ? 'Yearly' : ($p->duration_months == 1 ? 'Monthly' : 'Every '.$p->duration_months.' months') }} · {{ $p->active ? 'Available' : 'Hidden' }} ·
                            <a href="#plan-{{ $p->id }}">Edit</a></small
                        ></span
                    >
                    <form
                        method="post"
                        action="/admin/plans/{{ $p->id }}/status"
                    >
                        @csrf
                        <input
                            type="hidden"
                            name="active"
                            value="{{ $p->active ? 0 : 1 }}"
                        /><button class="quiet">
                            {{ $p->active ? 'Hide' : 'Show' }}
                        </button>
                    </form>
                </div>
            @empty
                <p>No plans configured.</p>
            @endforelse
        </div>
        @foreach ($plans as $p)
            <details id="plan-{{ $p->id }}" class="editor">
                <summary>Edit {{ $p->name }}</summary>
                <form
                    class="form-grid"
                    method="post"
                    action="/admin/plans/{{ $p->id }}"
                >
                    @csrf
                    <label
                        >Plan name<input
                            name="name"
                            value="{{ $p->name }}"
                            maxlength="80"
                            required /></label
                    ><label
                        >Price in subunits<input
                            name="amount"
                            value="{{ $p->amount }}"
                            type="number"
                            min="1"
                            required /></label
                    ><label
                        >Currency<select name="currency">
                            <option
                                value="NGN"
                                @selected ($p->currency==='NGN')
                            >
                                NGN
                            </option>
                            <option
                                value="GHS"
                                @selected ($p->currency==='GHS')
                            >
                                GHS
                            </option>
                            <option
                                value="ZAR"
                                @selected ($p->currency==='ZAR')
                            >
                                ZAR
                            </option>
                            <option
                                value="KES"
                                @selected ($p->currency==='KES')
                            >
                                KES
                            </option>
                            <option
                                value="USD"
                                @selected ($p->currency==='USD')
                            >
                                USD
                            </option>
                        </select></label
                    ><label
                        >Duration<select name="duration">
                            <option
                                value="1"
                                @selected ((int)$p->duration_months===1)
                            >
                                Monthly (1 month)
                            </option>
                            <option
                                value="3"
                                @selected ((int)$p->duration_months===3)
                            >
                                Every 3 months
                            </option>
                            <option
                                value="6"
                                @selected ((int)$p->duration_months===6)
                            >
                                Every 6 months
                            </option>
                            <option
                                value="12"
                                @selected ((int)$p->duration_months===12)
                            >
                                Yearly (12 months)
                            </option>
                        </select></label
                    ><label
                        >Paystack plan code<input
                            name="paystack_plan"
                            value="{{ $p->paystack_plan }}"
                            required /></label
                    ><button>Save plan</button>
                </form>
            </details>
        @endforeach
    </section>
@endsection
