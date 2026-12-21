@extends ('layout', ['title'=>'Coupons · '.$store->name])
@section ('content')
    <div class="page-head">
        <div>
            <div class="eyebrow">{{ strtoupper($store->name) }}</div>
            <h1>Coupons</h1>
            <p>Customers redeem codes on WhatsApp by sending <code>COUPON CODE</code>.</p>
        </div>
    </div>
    @include ('merchant._notices')
    <section id="coupons">
        <div class="section-head">
            <div>
                <h2>Coupons</h2>
                <p>Discounts apply to the item subtotal only — never the delivery fee.</p>
            </div>
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Discount</th>
                        <th>Uses</th>
                        <th>Expires</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($coupons as $c)
                        <tr>
                            <td>
                                <strong>{{ $c->code }}</strong>
                                @if (($c->scope ?? 'all') !== 'all')
                                    <br
                                    /><small
                                        >{{ $c->scope === 'product' ? 'Product #'.$c->scope_value.' only' : 'Category: '.$c->scope_value }}</small
                                    >
                                @endif
                            </td>
                            <td>
                                {{ $c->kind==='percent' ? $c->value.'%' : \App\Services\Money::format((int)$c->value,$store->currency) }}
                            </td>
                            <td>
                                {{ $c->used_count }}{{ $c->max_uses ? ' / '.$c->max_uses : '' }}
                            </td>
                            <td>
                                {{ $c->expires_at ? \Illuminate\Support\Carbon::parse($c->expires_at)->toFormattedDateString() : 'Never' }}
                            </td>
                            <td>
                                <span
                                    class="badge"
                                    >{{ $c->active ? 'Active' : 'Off' }}</span
                                >
                            </td>
                            <td>
                                <form
                                    method="post"
                                    action="/merchant/coupons/{{ $c->id }}/toggle"
                                    style="display: inline"
                                >
                                    @csrf
                                    <button class="quiet">
                                        {{ $c->active ? 'Deactivate' : 'Activate' }}
                                    </button>
                                </form>
                                <form
                                    method="post"
                                    action="/merchant/coupons/{{ $c->id }}/delete"
                                    style="display: inline"
                                    onsubmit="return confirm('Delete coupon {{ $c->code }}? Existing orders keep their discount.')"
                                >
                                    @csrf
                                    <button class="quiet">Delete</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="empty">No coupons yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <details class="editor">
            <summary>Create coupon</summary>
            <form class="form-grid" method="post" action="/merchant/coupons">
                @csrf
                <label
                    >Code<input
                        name="code"
                        maxlength="40"
                        placeholder="SAVE10"
                        required
                    /><small>Letters, numbers, - and _ only.</small></label
                ><label
                    >Type<select name="kind">
                        <option value="percent">Percent off</option>
                        <option value="fixed">Fixed amount off</option>
                    </select></label
                ><label
                    >Value<input
                        name="value"
                        type="number"
                        min="1"
                        required
                    /><small
                        >Percent: 1–100. Fixed: subunits (10000 =
                        100.00).</small
                    ></label
                ><label
                    >Applies to<select name="scope">
                        <option value="all">Whole cart</option>
                        <option value="product">One product</option>
                        <option value="category">One category</option>
                    </select></label
                ><label
                    >Scope value<input
                        name="scope_value"
                        maxlength="60"
                        placeholder="Product ID or category name"
                    /><small
                        >Only for product/category scope. Product scope covers
                        its variants too.</small
                    ></label
                ><label
                    >Max uses<input
                        name="max_uses"
                        type="number"
                        min="1"
                        placeholder="Unlimited" /></label
                ><label
                    >Expires at<input
                        name="expires_at"
                        type="datetime-local" /></label
                ><button>Create coupon</button>
            </form>
        </details>
    </section>
@endsection
