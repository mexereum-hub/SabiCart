@extends ('layout', ['title'=>$store->name])
@section ('content')
    <div class="page-head">
        <div>
            <div class="eyebrow">YOUR STORE</div>
            <h1>{{ $store->name }}</h1>
            <p>Products, orders, and fulfillment in one workspace.</p>
        </div>
        <a class="button" href="#new-product">+ Add product</a>
    </div>
    @if ($store->status==='suspended')
        <div class="notice" role="alert">
            <strong>Your store is suspended.</strong> Your WhatsApp assistant is
            offline and you cannot start a new subscription.
            @if ($store->suspension_reason) Reason:{{ $store->suspension_reason }} @endif
            Contact the platform administrator if you believe this is a mistake.
        </div>
    @endif
    @if ($store->status!=='suspended' && !$shippingConfigured)
        <div class="notice" role="status">
            <strong>Delivery regions are not set.</strong> Shoppers from any
            state can currently choose delivery.
            <a href="#settings">Set your state</a> so checkout only accepts
            delivery orders from your state and the states you ship to. Pickup
            stays available everywhere.
        </div>
    @endif
    @if ($store->status!=='suspended' && in_array($store->verification_status ?? 'unverified', ['pending','failed'], true))
        <div class="notice" role="status">
            <strong
                >{{ $store->verification_status==='pending' ? 'Verification pending review.' : 'Verification needs attention.' }}</strong
            >
            @if ($store->verification_message) {{ $store->verification_message }} @endif
            <a href="/merchant/onboarding#verification-retry"
                >Review verification</a
            >
        </div>
    @endif
    <div class="stats">
        <div>
            <span>Store access</span
            ><strong class="word">{{ $store->status }}</strong
            ><small
                >{{ $store->billing_model==='commission' ? '3% per-order plan' : 'Subscription plan' }}</small
            >
        </div>
        <div><span>Products</span><strong>{{ $productTotal }}</strong></div>
        <div><span>Paid orders</span><strong>{{ $paidCount }}</strong></div>
        <div>
            <span>Paid sales</span
            ><strong
                class="word"
                >{{ \App\Services\Money::format((int)$paidTotal,$store->currency) }}</strong
            ><small>Total from paid orders</small>
        </div>
        <div>
            <span>SabiCart commission</span
            ><strong
                class="word"
                >{{ \App\Services\Money::format((int)$commissionTotal,$store->currency) }}</strong
            ><small
                >{{ $store->billing_model==='commission' ? '3% of paid orders' : 'No per-order commission on subscription' }}</small
            >
        </div>
        <div>
            <span>Your earnings</span
            ><strong
                class="word"
                >{{ \App\Services\Money::format((int)$netTotal,$store->currency) }}</strong
            ><small>Paid sales minus commission · settled offline</small>
        </div>
    </div>
    <section id="storefront">
        <div class="section-head">
            <div>
                <h2>Your storefront</h2>
                <p>A mobile shop page customers can open from WhatsApp, Instagram or a shared link. They browse, add to cart, then finish the order in your WhatsApp chat.</p>
            </div>
            <a
                class="button"
                href="{{ \App\Services\Storefront::link($store) }}"
                target="_blank"
                rel="noopener"
                >Open storefront</a
            >
        </div>
        <div class="storefront-link">
            <code
                id="storefront-url"
                >{{ \App\Services\Storefront::link($store) }}</code
            ><button
                class="quiet"
                type="button"
                data-copy="{{ \App\Services\Storefront::link($store) }}"
            >
                Copy link
            </button>
        </div>
        <p class="muted">Put this link in your WhatsApp Business profile, status, bio or product posts. Only visible products with stock (or digital items) appear in the shop. Checkout sends the cart back to your WhatsApp chat automatically.</p>
        <div class="verification-line">
            <span
                class="swatch"
                style="background:{{ \App\Services\StorefrontTheme::color($store) }}"
            ></span
            ><span
                >Storefront colour
                <strong
                    >{{ \App\Services\StorefrontTheme::color($store) }}</strong
                ></span
            ><span>·</span
            ><span
                >Verification
                <span
                    class="badge"
                    >{{ $store->verification_status ?: 'unverified' }}</span
                ></span
            ><a
                href="/merchant/onboarding"
                >{{ $store->onboarded_at ? 'Store setup &amp; verification' : 'Complete store setup' }}</a
            >
        </div>
    </section>
    <section id="orders">
        <div class="section-head">
            <div>
                <h2>Recent orders</h2>
                <p>Payment and fulfillment are tracked separately. Book couriers manually.</p>
            </div>
            <span><a href="/merchant/orders/export">Export CSV</a></span>
        </div>
        <div class="table-wrap orders-table">
            <table>
                <thead>
                    <tr>
                        <th>Reference</th>
                        <th>Payment</th>
                        <th>Fulfillment</th>
                        <th>Method</th>
                        <th>Total</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($orders as $o)
                        <tr>
                            <td>
                                <strong>{{ $o->reference }}</strong
                                ><small>{{ $o->created_at }}</small>
                            </td>
                            <td>
                                <span
                                    class="badge"
                                    >{{ $o->payment_status }}</span
                                >
                            </td>
                            <td>{{ $o->fulfillment_status }}</td>
                            <td>
                                {{ $o->method }}
                                @if ($o->delivery_state)
                                    <small>{{ $o->delivery_state }}</small>
                                @endif
                            </td>
                            <td>
                                {{ \App\Services\Money::format((int)$o->amount,$o->currency) }}
                                @if ((int)$o->commission_amount>0)
                                    <small
                                        >Commission {{ \App\Services\Money::format((int)$o->commission_amount,$o->currency) }}</small
                                    >
                                @endif
                            </td>
                            <td>
                                <a href="/merchant/orders/{{ $o->id }}">View</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="empty">
                                No orders yet. Connect WhatsApp and add a
                                product to start testing.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="order-cards">
            @forelse ($orders as $o)
                <a class="order-card" href="/merchant/orders/{{ $o->id }}"
                    ><span class="oc-top"
                        ><strong>{{ $o->reference }}</strong
                        ><span
                            class="badge"
                            >{{ $o->payment_status }}</span
                        ></span
                    ><span class="oc-meta"
                        ><span>{{ $o->created_at }}</span
                        ><span
                            >{{ $o->method }}
                            @if ($o->delivery_state) ·{{ $o->delivery_state }}@endif
                            · {{ $o->fulfillment_status }}</span
                        ></span
                    ><span class="oc-bottom"
                        ><span
                            >{{ \App\Services\Money::format((int)$o->amount,$o->currency) }}</span
                        ><span class="oc-link">View →</span></span
                    ></a
                >
            @empty
                <p class="empty">No orders yet. Connect WhatsApp and add a product to start testing.</p>
            @endforelse
        </div>
        @if ($orders->hasPages())
            <div class="pager">
                <span
                    >Page {{ $orders->currentPage() }} of {{ $orders->lastPage() }} &middot; {{ $orders->total() }} orders</span
                >
                <nav>
                    @if (!$orders->onFirstPage())
                        <a
                            class="quiet"
                            href="{{ $orders->previousPageUrl() }}#orders"
                            >Previous</a
                        >
                    @endif
                    @if ($orders->hasMorePages())
                        <a
                            class="quiet"
                            href="{{ $orders->nextPageUrl() }}#orders"
                            >Next</a
                        >
                    @endif
                </nav>
            </div>
        @endif
    </section>
    <section id="analytics">
        <div class="section-head">
            <div>
                <h2>Sales analytics</h2>
                <p>Paid orders only — revenue, best sellers and fulfillment pace.</p>
            </div>
        </div>
        <div class="columns">
            <section>
                <h3>Revenue by day <span class="muted">(14 days)</span></h3>
                <div class="bars">
                    @foreach ($analytics['bars'] as $bar)
                        <div
                            class="bar-col"
                            title="{{ $bar['day']->format('D d M') }}: {{ \App\Services\Money::format($bar['total'],$store->currency) }}"
                        >
                            <div
                                class="bar"
                                style="height:{{ $bar['pct'] }}%"
                            ></div>
                            <small>{{ $bar['day']->format('d') }}</small>
                        </div>
                    @endforeach
                </div>
            </section>
            <section>
                <h3>Top products</h3>
                <div class="compact-list">
                    @forelse ($analytics['top'] as $tp)
                        <div>
                            <span>{{ $tp['name'] }}</span
                            ><span
                                >×{{ $tp['qty'] }} · {{ \App\Services\Money::format((int)$tp['revenue'],$store->currency) }}</span
                            >
                        </div>
                    @empty
                        <p class="muted">No paid orders yet.</p>
                    @endforelse
                </div>
                <h3>Storefront &amp; checkout</h3>
                <div class="compact-list">
                    <div>
                        <span>Storefront visits (7 days)</span
                        ><span>{{ $analytics['storefront7d'] }}</span>
                    </div>
                    <div>
                        <span>Orders awaiting payment</span
                        ><span>{{ $analytics['unpaidOrders'] }}</span>
                    </div>
                </div>
                <p class="muted">Visits count your public shop page and product pages. Unpaid orders are carts that reached checkout but were never paid — a high number vs. paid orders suggests payment-link or pricing friction.</p>
                <h3>Fulfillment</h3>
                @if ($analytics['fulfillment']->isEmpty())
                    <p class="muted">No paid orders yet.</p>
                @else
                    <p class="muted">
                        @foreach ($analytics['fulfillment'] as $f=>$c) {{ ucfirst($f) }}:{{ $c }}@if (!$loop->last) · @endif @endforeach
                    </p>
                    @if ($analytics['staleFulfillment'])
                        <p class="muted">Oldest unfinished paid order: {{ \Illuminate\Support\Carbon::parse($analytics['staleFulfillment'])->diffForHumans() }} ago.</p>
                    @endif
                @endif
            </section>
        </div>
    </section>
    <section id="products">
        <div class="section-head">
            <div>
                <h2>Product catalogue</h2>
                <p>Prices are in your store currency. Physical stock is reserved when an order is created. {{ $productTotal }} of 20 products used. Shoppers browse these products on your storefront and in WhatsApp.</p>
            </div>
            <span
                ><a href="#import-products">Import CSV</a> ·
                <a href="#new-product">Add product →</a></span
            >
        </div>
        @if ($lowStock>0)
            <div class="notice" style="margin: 10px 0">
                <strong
                    >{{ $lowStock }} product{{ $lowStock===1?'':'s' }} low on
                    stock.</strong
                >
                Five or fewer units left — restock soon or hide them so shoppers
                don't order what you can't fulfil.
            </div>
        @endif
        @if ($categories->isNotEmpty())
            <div class="subtle" style="margin-top: 8px">
                Filter: <a href="/merchant">All</a>
                @foreach ($categories as $c)
                    ·
                    <a
                        href="/merchant?cat={{ urlencode($c) }}"
                        @if ($activeCat===$c) style="font-weight: 700"@endif
                        >{{ $c }}</a
                    >
                @endforeach
                @if ($activeCat)
                    ·
                    <a href="/merchant">clear</a>
                @endif
            </div>
        @endif
        <div class="table-wrap products-table">
            <table>
                <thead>
                    <tr>
                        <th>Product</th>
                        <th>Type</th>
                        <th>Price</th>
                        <th>Stock</th>
                        <th>Availability</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($products->whereNull('parent_id') as $p)
                        <tr>
                            <td>
                                @if ($p->image_path)
                                    <img
                                        class="thumb"
                                        src="{{ url('/media/'.$p->image_path) }}"
                                        alt=""
                                    />
                                @endif
                                <strong>{{ $p->name }}</strong>
                                @if ($p->featured)
                                    <span class="badge">Featured</span>
                                @endif
                                @if ($p->category)
                                    <small>{{ $p->category }}</small>
                                @endif
                            </td>
                            <td>
                                {{ $p->type }}
                                @if ($p->type==='physical' && $products->where('parent_id',$p->id)->isNotEmpty())
                                    <small
                                        >{{ $products->where('parent_id',$p->id)->count() }} variant(s)</small
                                    >
                                @endif
                            </td>
                            <td>
                                {{ \App\Services\Money::format((int)$p->price,$store->currency) }}
                            </td>
                            <td>
                                {{ $p->stock ?? 'Unlimited' }}
                                @if ($p->type==='physical' && $p->stock !== null && $p->stock <= 5)
                                    <span class="badge">Low stock</span>
                                @endif
                            </td>
                            <td>
                                {{ $p->active ? 'Visible' : 'Hidden' }}
                                <a href="#product-{{ $p->id }}">Edit</a>
                                <form
                                    method="post"
                                    action="/merchant/products/{{ $p->id }}/delete"
                                    onsubmit="
                                        return confirm('Delete this product?');
                                    "
                                >
                                    @csrf
                                    <button class="quiet" type="submit">
                                        Delete
                                    </button>
                                </form>
                                <form
                                    method="post"
                                    action="/merchant/products/{{ $p->id }}/duplicate"
                                >
                                    @csrf
                                    <button class="quiet" type="submit">
                                        Copy
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="empty">
                                Your catalogue is empty.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="product-cards">
            @forelse ($products->whereNull('parent_id') as $p)
                <div class="product-card">
                    <div class="pc-top">
                        @if ($p->image_path)
                            <img
                                class="thumb"
                                src="{{ url('/media/'.$p->image_path) }}"
                                alt=""
                            />
                        @endif
                        <strong>{{ $p->name }}</strong
                        ><span
                            class="badge"
                            >{{ $p->active ? 'Visible' : 'Hidden' }}</span
                        >
                    </div>
                    <div class="pc-meta">
                        <span
                            >{{ $p->type }} · {{ $p->stock ?? 'Unlimited' }} in
                            stock
                            @if ($p->type==='physical' && $p->stock !== null && $p->stock <= 5)
                                ·
                                <span class="badge">Low stock</span>
                            @endif</span
                        ><span
                            >{{ \App\Services\Money::format((int)$p->price,$store->currency) }}</span
                        >
                    </div>
                    <div class="pc-actions">
                        <a href="#product-{{ $p->id }}">Edit</a>
                        <form
                            method="post"
                            action="/merchant/products/{{ $p->id }}/duplicate"
                        >
                            @csrf
                            <button class="quiet" type="submit">Copy</button>
                        </form>
                        <form
                            method="post"
                            action="/merchant/products/{{ $p->id }}/delete"
                            onsubmit="return confirm('Delete this product?');"
                        >
                            @csrf
                            <button class="quiet" type="submit">Delete</button>
                        </form>
                    </div>
                </div>
            @empty
                <p class="empty">Your catalogue is empty.</p>
            @endforelse
        </div>
        @if ($products->hasPages())
            <div class="pager">
                <span
                    >Page {{ $products->currentPage() }} of {{ $products->lastPage() }} &middot; {{ $products->total() }} products</span
                >
                <nav>
                    @if (!$products->onFirstPage())
                        <a
                            class="quiet"
                            href="{{ $products->previousPageUrl() }}#products"
                            >Previous</a
                        >
                    @endif
                    @if ($products->hasMorePages())
                        <a
                            class="quiet"
                            href="{{ $products->nextPageUrl() }}#products"
                            >Next</a
                        >
                    @endif
                </nav>
            </div>
        @endif
        <div id="product-edits">
            @foreach ($products->whereNull('parent_id') as $p)
                <details id="product-{{ $p->id }}" class="editor">
                    <summary>Edit {{ $p->name }}</summary>
                    <form
                        class="form-grid"
                        method="post"
                        action="/merchant/products/{{ $p->id }}"
                        enctype="multipart/form-data"
                    >
                        @csrf
                        <label
                            >Name<input
                                name="name"
                                value="{{ $p->name }}"
                                minlength="2"
                                maxlength="24"
                                required /></label
                        ><label
                            >Description<textarea
                                name="description"
                                maxlength="200"
                                placeholder="Shown on the product detail card."
                                >{{ $p->description }}</textarea
                            ></label
                        ><label
                            >Category<input
                                name="category"
                                value="{{ $p->category }}"
                                maxlength="30"
                                list="product-cats"
                            /><small
                                >Optional — groups products for shoppers.</small
                            ></label
                        ><label
                            >Price<input
                                name="price"
                                value="{{ number_format($p->price/100,2,'.','') }}"
                                type="number"
                                min="0.01"
                                max="9999999.99"
                                step="0.01"
                                required
                            /><small
                                >In your store currency — e.g. 25.00.</small
                            ></label
                        >
                        @if ($p->type==='physical')
                            <label
                                >Stock<input
                                    name="stock"
                                    value="{{ $p->stock }}"
                                    type="number"
                                    min="0"
                                    max="1000000"
                                    required /></label
                            ><label
                                >Shipping weight (g)<input
                                    name="weight"
                                    value="{{ old('weight', $p->weight) }}"
                                    type="number"
                                    min="0"
                                    max="10000000"
                                /><small
                                    >Used for Sendbox delivery rate quotes —
                                    e.g. 500 for 500g.</small
                                ></label
                            >
                        @endif
                        <label
                            >Product photos<input
                                type="file"
                                name="photos[]"
                                accept="image/jpeg,image/png,image/webp"
                                multiple
                            />
                            @if ($p->image_path||($galleryCounts[$p->id] ?? 0))
                                <small>
                                    @if ($p->image_path)
                                        <img
                                            class="thumb"
                                            src="{{ url('/media/'.$p->image_path) }}"
                                            alt=""
                                        />
                                    @endif
                                    {{ $galleryCounts[$p->id] ?? 0 }} additional
                                    photo{{ ($galleryCounts[$p->id] ?? 0)===1?'':'s' }} on
                                    file · uploading replaces all photos</small
                                >
                            @else
                                <small
                                    >Optional — up to 4 photos. The first is the
                                    cover.</small
                                >
                            @endif
                        </label>
                        @if ($p->image_path || ($galleryCounts[$p->id] ?? 0))
                            <label class="check"
                                ><input
                                    type="checkbox"
                                    name="remove_image"
                                    value="1"
                                />
                                Remove current photos</label
                            >
                        @endif
                        <label
                            >Visibility<select name="active">
                                <option value="1" @selected ($p->active)>
                                    Visible
                                </option>
                                <option value="0" @selected (!$p->active)>
                                    Hidden
                                </option></select
                            ><small
                                >Type: {{ $p->type }} — permanent.</small
                            ></label
                        ><label class="check"
                            ><input
                                type="hidden"
                                name="featured"
                                value="0"
                            /><input
                                type="checkbox"
                                name="featured"
                                value="1"
                                @checked ($p->featured)
                            />
                            Feature — shown first on WhatsApp</label
                        ><button>Save product</button>
                    </form>
                    @if ($p->type==='digital')
                        <form
                            method="post"
                            action="/merchant/products/{{ $p->id }}"
                            enctype="multipart/form-data"
                            class="stack"
                            style="margin-top: 10px"
                        >
                            @csrf
                            <input
                                type="hidden"
                                name="name"
                                value="{{ $p->name }}"
                            /><input
                                type="hidden"
                                name="price"
                                value="{{ number_format($p->price/100,2,'.','') }}"
                            /><input
                                type="hidden"
                                name="active"
                                value="{{ $p->active?1:0 }}"
                            /><label
                                >Digital file<input
                                    type="file"
                                    name="file"
                                    @if (!$p->file_path) required @endif
                                /><small
                                    >{{ $p->file_path ? 'File on record — upload to replace.' : 'Required before this product can be visible.' }}</small
                                ></label
                            >
                            @if ($p->file_path)
                                <label class="check"
                                    ><input
                                        type="checkbox"
                                        name="remove_file"
                                        value="1"
                                    />
                                    Remove digital file</label
                                >
                            @endif
                            <button class="quiet">
                                {{ $p->file_path ? 'Replace digital file' : 'Upload digital file' }}
                            </button>
                        </form>
                    @endif
                    @if ($p->type==='physical')
                        <div class="variants-block">
                            <p class="muted" style="margin: 14px 0 8px"><strong>Variants</strong> — options like size or colour. Once a product has variants, only the variants are sold on WhatsApp; the base listing is hidden. Variants inherit this product's image. Deleting this product deletes its variants too.</p>
                            @forelse (($variantsByParent->get($p->id) ?? collect()) as $v)
                                <details class="editor">
                                    <summary>
                                        {{ $v->name }} — {{ \App\Services\Money::format((int)$v->price,$store->currency) }} · {{ $v->stock }} in
                                        stock · {{ $v->active ? 'Visible' : 'Hidden' }}
                                    </summary>
                                    <form
                                        class="form-grid"
                                        method="post"
                                        action="/merchant/products/{{ $v->id }}"
                                    >
                                        @csrf
                                        <label
                                            >Option name<input
                                                name="name"
                                                value="{{ $v->name }}"
                                                minlength="2"
                                                maxlength="24"
                                                required
                                            /><small
                                                >Customers see it as “{{ $p->name }} — {{ $v->name }}”.</small
                                            ></label
                                        ><label
                                            >Description<textarea
                                                name="description"
                                                maxlength="200"
                                                placeholder="Optional."
                                                >{{ $v->description }}</textarea
                                            ></label
                                        ><label
                                            >Price<input
                                                name="price"
                                                value="{{ number_format($v->price/100,2,'.','') }}"
                                                type="number"
                                                min="0.01"
                                                max="9999999.99"
                                                step="0.01"
                                                required
                                            /><small
                                                >In your store currency.</small
                                            ></label
                                        ><label
                                            >Stock<input
                                                name="stock"
                                                value="{{ $v->stock }}"
                                                type="number"
                                                min="0"
                                                max="1000000"
                                                required /></label
                                        ><label
                                            >Shipping weight (g)<input
                                                name="weight"
                                                value="{{ old('weight', $v->weight) }}"
                                                type="number"
                                                min="0"
                                                max="10000000"
                                            /><small
                                                >Used for Sendbox delivery rate
                                                quotes — e.g. 500 for
                                                500g.</small
                                            ></label
                                        ><label
                                            >Visibility<select name="active">
                                                <option
                                                    value="1"
                                                    @selected ($v->active)
                                                >
                                                    Visible
                                                </option>
                                                <option
                                                    value="0"
                                                    @selected (!$v->active)
                                                >
                                                    Hidden
                                                </option>
                                            </select></label
                                        ><label class="check"
                                            ><input
                                                type="hidden"
                                                name="featured"
                                                value="0"
                                            /><input
                                                type="checkbox"
                                                name="featured"
                                                value="1"
                                                @selected ($v->featured)
                                            />
                                            Feature — shown first on
                                            WhatsApp</label
                                        ><button>Save variant</button>
                                    </form>
                                    <form
                                        method="post"
                                        action="/merchant/products/{{ $v->id }}/delete"
                                        style="margin-top: 8px"
                                        onsubmit="return confirm('Delete variant {{ $v->name }}?')"
                                    >
                                        @csrf
                                        <button class="quiet">
                                            Delete variant
                                        </button>
                                    </form>
                                </details>
                            @empty
                                <p class="muted">No variants — this product sells as a single item.</p>
                            @endforelse
                            <form
                                method="post"
                                action="/merchant/products/{{ $p->id }}/variants"
                                class="form-grid"
                                style="margin-top: 14px"
                            >
                                @csrf
                                <label
                                    >New option<input
                                        name="name"
                                        maxlength="24"
                                        placeholder="e.g. Red / Large"
                                        required
                                    /><small
                                        >2–24 characters — customers see “{{ $p->name }} —
                                        …”.</small
                                    ></label
                                ><label
                                    >Price<input
                                        name="price"
                                        type="number"
                                        min="0.01"
                                        max="9999999.99"
                                        step="0.01"
                                        placeholder="{{ number_format($p->price/100,2,'.','') }}"
                                    /><small
                                        >Optional — blank uses the base
                                        price.</small
                                    ></label
                                ><label
                                    >Stock<input
                                        name="stock"
                                        type="number"
                                        min="0"
                                        max="1000000"
                                        required /></label
                                ><label
                                    >Shipping weight (g)<input
                                        name="weight"
                                        type="number"
                                        min="0"
                                        max="10000000"
                                    /><small
                                        >Used for Sendbox delivery rate quotes —
                                        e.g. 500 for 500g.</small
                                    ></label
                                ><button class="quiet">Add variant</button>
                            </form>
                        </div>
                    @endif
                </details>
            @endforeach
        </div>
        @if ($products->hasPages())
            <div class="pager">
                <span
                    >Page {{ $products->currentPage() }} of {{ $products->lastPage() }} &middot; {{ $products->total() }} products</span
                >
                <nav>
                    @if (!$products->onFirstPage())
                        <a
                            class="quiet"
                            href="{{ $products->previousPageUrl() }}#product-edits"
                            >Previous</a
                        >
                    @endif
                    @if ($products->hasMorePages())
                        <a
                            class="quiet"
                            href="{{ $products->nextPageUrl() }}#product-edits"
                            >Next</a
                        >
                    @endif
                </nav>
            </div>
        @endif
        <details id="import-products" class="editor">
            <summary>Import products from CSV</summary>
            <p>Columns: <code>name,type,price,stock,description,category,weight</code> (weight, description and category optional) - one product per row. Type is <code>physical</code> or <code>digital</code>; price is in major units (<code>25.00</code> = 25.00 in your store currency); stock and weight are whole numbers for physical rows (weight in grams, used for Sendbox delivery rate quotes). rows per file; your 20-product limit counts top-level products only — variants are free. <a href="/merchant/products/template">Download CSV template</a></p>
            <form
                method="post"
                action="/merchant/products/import"
                enctype="multipart/form-data"
                class="stack"
            >
                @csrf
                <label
                    >CSV file<input
                        type="file"
                        name="csv"
                        accept=".csv,text/csv"
                        required /></label
                ><label class="check"
                    ><input type="hidden" name="update" value="0" /><input
                        type="checkbox"
                        name="update"
                        value="1"
                    />
                    Update existing products — rows whose name matches an
                    existing product update its price, stock, description and
                    category instead of being added</label
                ><button>Import products</button>
            </form>
        </details>
    </section>
    <div class="columns">
        <section id="new-product">
            <h2>Add a product</h2>
            <p>Add a photo of physical items so WhatsApp shoppers see exactly what they are buying. Digital files are stored privately, not in the public web folder. Physical products can offer variants (size, colour) — add them from the product's Edit panel. The 20-product limit counts top-level products only; variants are free.</p>
            @if ($productTotal>=20)
                <p class="empty">You have reached the 20-product limit. Delete a product before adding another.</p>
            @else
                <form
                    method="post"
                    action="/merchant/products"
                    enctype="multipart/form-data"
                    class="stack"
                >
                    @csrf
                    <label
                        >Product name<input
                            name="name"
                            minlength="2"
                            maxlength="24"
                            required /></label
                    ><label
                        >Description<textarea
                            name="description"
                            maxlength="200"
                            placeholder="Size, material, what's included…"
                        ></textarea></label
                    ><label
                        >Category<input
                            name="category"
                            maxlength="30"
                            list="product-cats"
                            placeholder="e.g. Kitchen"
                        /><small
                            >Optional — groups products for shoppers on
                            WhatsApp.</small
                        ></label
                    ><datalist id="product-cats">
                        @foreach ($categories as $c)
                            <option value="{{ $c }}">
                        @endforeach</datalist
                    ><label
                        >Product type<select name="type" id="np-type">
                            <option value="physical">Physical</option>
                            <option value="digital">Digital</option>
                        </select></label
                    ><label
                        >Price<input
                            name="price"
                            type="number"
                            min="0.01"
                            max="9999999.99"
                            step="0.01"
                            required
                        /><small
                            >In your store currency — e.g. 25.00.</small
                        ></label
                    ><label data-for="physical"
                        >Physical stock<input
                            name="stock"
                            type="number"
                            min="0"
                            max="1000000"
                        /><small>Required for physical items.</small></label
                    ><label data-for="physical"
                        >Shipping weight (g)<input
                            name="weight"
                            type="number"
                            min="0"
                            max="10000000"
                            value="{{ old('weight') }}"
                        /><small
                            >Used to calculate real delivery rates via Sendbox —
                            e.g. 500 for 500g.</small
                        ></label
                    ><label
                        >Product photos<input
                            name="photos[]"
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            multiple
                        /><small
                            >Optional — up to 4 photos, JPG/PNG/WebP 5 MB each.
                            The first is the cover; WhatsApp shoppers swipe
                            through all of them.</small
                        ></label
                    ><label data-for="digital"
                        >Digital file<input name="file" type="file" /><small
                            >Required for digital items; maximum 10 MB.</small
                        ></label
                    ><label class="check"
                        ><input type="hidden" name="featured" value="0" /><input
                            type="checkbox"
                            name="featured"
                            value="1"
                        />
                        Feature this product — shown first on WhatsApp</label
                    ><button>Add product</button>
                </form>
                <script>
                    (function () {
                        var f = document.querySelector("#new-product form");
                        if (!f) return;
                        var t = f.querySelector("#np-type");
                        function sync() {
                            var d = t.value === "digital";
                            f.querySelectorAll("[data-for]").forEach(
                                function (l) {
                                    l.hidden =
                                        l.dataset.for === "digital" ? !d : d;
                                },
                            );
                        }
                        t.addEventListener("change", sync);
                        sync();
                    })();
                </script>
            @endif
        </section>
        <section id="coupons">
            <div class="section-head">
                <div>
                    <h2>Coupons</h2>
                    <p>Customers redeem codes on WhatsApp by sending <code>COUPON CODE</code>. Discounts apply to the item subtotal only — never the delivery fee.</p>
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
                                <td colspan="6" class="empty">
                                    No coupons yet.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <details class="editor">
                <summary>Create coupon</summary>
                <form
                    class="form-grid"
                    method="post"
                    action="/merchant/coupons"
                >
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
                            >Only for product/category scope. Product scope
                            covers its variants too.</small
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
        <section id="billing">
            <h2>Billing &amp; earnings</h2>
            <p>Choose a subscription plan or the 3% per-order commission plan. SabiCart collects customer payments and settles your net earnings offline.</p>
            <div class="columns">
                <section>
                    <h3>Current plan</h3>
                    @if ($store->billing_model==='commission' && $store->commission_agreed_at)
                        <p><strong>3% per order.</strong> Agreed {{ $store->commission_agreed_at }}. SabiCart takes 3% of each paid order; unpaid, cancelled and refunded orders are not charged.</p>
                    @else
                        <p><strong>Subscription.</strong> Your plan unlocks the dashboard and carries no per-order commission.</p>
                    @endif
                    @if ($subscription)
                        <div class="subscription">
                            <strong>{{ $subscription->plan_name }}</strong
                            ><span
                                class="badge"
                                >{{ $subscription->status }}</span
                            ><small
                                >Paid through {{ $subscription->paid_until ?? '—' }}</small
                            >
                        </div>
                        @if ($subscription->cancel_at_period_end)
                            <p class="muted">This subscription ends on {{ \Illuminate\Support\Carbon::parse($subscription->paid_until)->toFormattedDateString() }}. You keep full access until then.</p>
                        @elseif ($subscription->status==='active'&&$subscription->paid_until&&strtotime($subscription->paid_until)>time())
                            <form
                                method="post"
                                action="/merchant/subscription/cancel"
                                onsubmit="return confirm('End your subscription? You keep access until {{ \Illuminate\Support\Carbon::parse($subscription->paid_until)->toFormattedDateString() }} and will not be charged again.')"
                            >
                                @csrf
                                <button class="quiet">
                                    Cancel subscription
                                </button>
                            </form>
                        @endif
                    @elseif ($store->billing_model!=='commission')
                        <p class="empty">No subscription yet.</p>
                    @endif
                </section>
                <section>
                    <h3>Earnings</h3>
                    <div class="compact-list">
                        <div>
                            <span>Paid sales</span
                            ><span
                                >{{ \App\Services\Money::format((int)$paidTotal,$store->currency) }}</span
                            >
                        </div>
                        <div>
                            <span>SabiCart commission (3%)</span
                            ><span
                                >-{{ \App\Services\Money::format((int)$commissionTotal,$store->currency) }}</span
                            >
                        </div>
                        <div>
                            <span><strong>Your net earnings</strong></span
                            ><span
                                ><strong
                                    >{{ \App\Services\Money::format((int)$netTotal,$store->currency) }}</strong
                                ></span
                            >
                        </div>
                    </div>
                    <p class="muted">Only paid orders count. Unpaid, cancelled, disputed and refunded orders are excluded automatically. Commission is 3% of the order total, rounded to the nearest kobo.</p>
                </section>
            </div>
            @if ($billingPending)
                <p>A previous subscription checkout is pending. Reference: {{ $billingPending->reference }}</p>
                @if ($billingPending->checkout_url)
                    <p><a href="{{ $billingPending->checkout_url }}">Continue to Paystack checkout</a></p>
                @else
                    <p>Ask the administrator to reconcile this reference before trying again.</p>
                @endif
            @endif
            @foreach ($plans as $plan)
                <form
                    method="post"
                    action="/merchant/subscription"
                    class="plan-row"
                >
                    @csrf
                    <input
                        type="hidden"
                        name="plan_id"
                        value="{{ $plan->id }}"
                    /><span
                        ><strong>{{ $plan->name }}</strong
                        ><small
                            >{{ \App\Services\Money::format((int)$plan->amount,$plan->currency) }} · {{ $plan->duration_months == 12 ? 'Yearly' : ($plan->duration_months == 1 ? 'Monthly' : 'Every '.$plan->duration_months.' months') }}</small
                        ></span
                    ><button class="quiet">
                        {{ $store->billing_model==='commission' ? 'Switch to plan' : 'Choose plan' }}
                    </button>
                </form>
            @endforeach
            <p class="muted">Plan changes and cancellation require the platform administrator to reconcile with Paystack. Paying for a plan switches a commission store back to subscription billing.</p>
        </section>
    </div>
    <section id="settings">
        <h2>Fulfillment &amp; delivery regions</h2>
        <p>
            Set pickup instructions, your fixed delivery fee and where you
            deliver.
            @if ($shippingConfigured)
                Delivery orders are currently accepted from:
                <strong>{{ implode(', ', $deliveryStates) }}</strong
                >.
            @else
                Delivery state is not set — delivery orders are accepted from
                every state until you choose yours.
            @endif
            Paystack payments are collected by the platform and settled to you
            offline.
        </p>
        <form method="post" action="/merchant/settings" class="form-grid">
            @csrf
            <label class="field-wide"
                >Store address<textarea
                    name="address"
                    maxlength="500"
                    placeholder="Full store address"
                    >{{ old('address', $store->address) }}</textarea
                ><small
                    >Your full store location. Used for your store setup; not
                    shown publicly.</small
                ></label
            >
            <div class="field-wide">
                <span class="field-label"
                    >Storefront colour
                    <small
                        >Used on your public shop page for buttons, badges and
                        accents.</small
                    ></span
                >
                <div class="color-row">
                    <input
                        type="color"
                        name="storefront_color"
                        id="settings-storefront-color"
                        value="{{ $settingsColor }}"
                        aria-label="Storefront colour"
                    />
                    <div
                        class="color-presets"
                        role="group"
                        aria-label="Colour presets"
                    >
                        @foreach (\App\Services\StorefrontTheme::presets() as $preset)
                            <button
                                type="button"
                                class="color-preset @if(strtolower($preset['hex'])===strtolower($settingsColor)) is-active @endif"
                                data-color="{{ $preset['hex'] }}"
                                title="{{ $preset['name'] }} {{ $preset['hex'] }}"
                                aria-label="{{ $preset['name'] }} {{ $preset['hex'] }}"
                            >
                                <span
                                    class="color-dot"
                                    style="background:{{ $preset['hex'] }}"
                                ></span
                                ><span>{{ $preset['name'] }}</span>
                            </button>
                        @endforeach
                    </div>
                </div>
                <div
                    class="sf-theme-preview"
                    id="settings-theme-preview"
                    style="--sf-brand:{{ $settingsPalette['brand'] }};--sf-brand-dark:{{ $settingsPalette['brand_dark'] }};--sf-brand-soft:{{ $settingsPalette['brand_soft'] }};--sf-brand-ink:{{ $settingsPalette['brand_ink'] }};--sf-on-brand:{{ $settingsPalette['on_brand'] }}"
                    aria-hidden="true"
                >
                    <span
                        class="sf-preview-avatar"
                        >{{ mb_strtoupper(mb_substr($store->name, 0, 1)) }}</span
                    ><span class="sf-preview-copy"
                        ><strong>{{ $store->name }}</strong
                        ><small>Storefront preview</small></span
                    ><span class="sf-preview-btn">Checkout</span>
                </div>
            </div>
            <label
                >Pickup instructions<textarea
                    name="pickup_instructions"
                    maxlength="500"
                    >{{ $store->pickup_instructions }}</textarea
                ></label
            ><label
                >Fixed delivery fee in subunits<input
                    type="number"
                    min="0"
                    name="delivery_fee"
                    value="{{ $store->delivery_fee }}"
                    required /></label
            ><label
                >Free delivery over (subunits)<input
                    type="number"
                    min="0"
                    name="free_shipping_over"
                    value="{{ $store->free_shipping_over ?? '' }}"
                    placeholder="e.g. 1000000 = ₦10,000"
                /><small
                    >Item subtotal at or above this ships free — 0 or blank
                    disables. Applies before coupons, to the items only.</small
                ></label
            >
            <div class="field-wide">
                <span class="field-label"
                    >Sendbox calculated shipping
                    <small
                        >When on, delivery is quoted per-order via Sendbox
                        (cheapest carrier) instead of the flat fee above.
                        Requires a Sendbox live key and each product to have a
                        weight.</small
                    ></span
                ><label class="check"
                    ><input
                        type="checkbox"
                        name="sendbox_enabled"
                        value="1"
                        @checked (old('sendbox_enabled', $store->sendbox_enabled))
                    />
                    Enable Sendbox rate quotes</label
                >
            </div>
            <label class="field-wide"
                >Sendbox access token<input
                    type="text"
                    name="sendbox_key"
                    placeholder="Paste your Sendbox access token"
                    autocomplete="off"
                    value="{{ old('sendbox_key') }}"
                /><small
                    >Permanent token from developers.sendbox.co. Sandbox-test
                    against the staging URL first. Never shown again after
                    saving.</small
                ></label
            ><label
                class="check"
                ><input
                    type="checkbox"
                    name="ads_enabled"
                    value="1"
                    @checked (old('ads_enabled', $store->ads_enabled))
                />
                Enable ads on my dashboard</label
            >
            ><label
                >Your state<select name="state">
                    <option value="">Not set — deliver to every state</option>
                    @foreach ($statesList as $st)
                        <option
                            value="{{ $st }}"
                            @selected (\App\Services\Shipping::merchantState($store)===$st)
                        >
                            {{ $st }}
                        </option>
                    @endforeach</select
                ><small
                    >Delivery orders are only accepted from your state and the
                    states you also ship to below. Pickup remains available to
                    every shopper.</small
                ></label
            ><label
                >Order-update WhatsApp template<input
                    name="whatsapp_template"
                    value="{{ $store->whatsapp_template }}"
                    maxlength="80"
                    placeholder="e.g. order_update"
                /><small
                    >Approved utility template in your WhatsApp Business
                    Account. Body must use {{1}} for order reference and {{2}} for
                    status. Lets you message customers outside the 24-hour
                    window.</small
                ></label
            ><label
                >Storefront WhatsApp number<input
                    name="whatsapp_number"
                    inputmode="numeric"
                    pattern="\d{6,20}"
                    value="{{ $store->whatsapp_number }}"
                    placeholder="2348012345678"
                /><small
                    >Customers tap Checkout on your storefront and continue in
                    this WhatsApp chat. Digits only, with country code. Leave
                    blank to use the number connected to your WhatsApp Business
                    account automatically.</small
                ></label
            >
            <div style="grid-column: 1/-1">
                <details class="editor">
                    <summary>
                        Also deliver to other states{{ count($deliveryStates) > 1 ? ' ('.(count($deliveryStates)-1).' selected)' : '' }}
                    </summary>
                    <p class="muted">Your state is always included. Tick any other states you can deliver to. If no state is chosen above, delivery stays open to every state.</p>
                    <div
                        style="
                            display: grid;
                            grid-template-columns: repeat(
                                auto-fill,
                                minmax(180px, 1fr)
                            );
                            gap: 6px 12px;
                        "
                    >
                        @foreach ($statesList as $st)
                            <label class="check"
                                ><input
                                    type="checkbox"
                                    name="ship_states[]"
                                    value="{{ $st }}"
                                    @checked (in_array($st, $deliveryStates, true))
                                    @disabled (\App\Services\Shipping::merchantState($store)===$st)
                                />
                                {{ $st }}</label
                            >
                        @endforeach
                    </div>
                </details>
            </div>
            <button>Save settings</button>
        </form>
    </section>
    <script>
        document.addEventListener("click", function (e) {
            var b = e.target.closest("[data-copy]");
            if (!b) return;
            var done = function () {
                var t = b.textContent;
                b.textContent = "Copied";
                setTimeout(function () {
                    b.textContent = t;
                }, 1600);
            };
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard
                    .writeText(b.getAttribute("data-copy"))
                    .then(done, function () {});
            }
        });
        (function () {
            var color = document.getElementById("settings-storefront-color");
            var preview = document.getElementById("settings-theme-preview");
            if (!color || !preview) return;
            var rgb = function (hex) {
                return [
                    parseInt(hex.slice(1, 3), 16),
                    parseInt(hex.slice(3, 5), 16),
                    parseInt(hex.slice(5, 7), 16),
                ];
            };
            var hex = function (v) {
                return (
                    "#" +
                    v
                        .map(function (c) {
                            return (
                                "0" +
                                Math.max(
                                    0,
                                    Math.min(255, Math.round(c)),
                                ).toString(16)
                            ).slice(-2);
                        })
                        .join("")
                );
            };
            var mix = function (a, b, r) {
                return [
                    a[0] + (b[0] - a[0]) * r,
                    a[1] + (b[1] - a[1]) * r,
                    a[2] + (b[2] - a[2]) * r,
                ];
            };
            var lum = function (c) {
                var v = c.map(function (x) {
                    x = x / 255;
                    return x <= 0.03928
                        ? x / 12.92
                        : Math.pow((x + 0.055) / 1.055, 2.4);
                });
                return 0.2126 * v[0] + 0.7152 * v[1] + 0.0722 * v[2];
            };
            var ratio = function (a, b) {
                var l1 = lum(a),
                    l2 = lum(b),
                    hi = Math.max(l1, l2),
                    lo = Math.min(l1, l2);
                return (hi + 0.05) / (lo + 0.05);
            };
            var paint = function () {
                var value = color.value.toLowerCase();
                if (!/^#[0-9a-f]{6}$/.test(value)) return;
                var c = rgb(value),
                    dark,
                    soft;
                if (value === "#0f5a43") {
                    dark = "#0a4533";
                    soft = "#e7f2ec";
                } else {
                    dark = hex(mix(c, [0, 0, 0], 0.26));
                    soft = hex(mix(c, [255, 255, 255], 0.9));
                }
                var ink = c,
                    inkRgb = c;
                if (ratio(inkRgb, [255, 255, 255]) < 4.5) {
                    [0.25, 0.4, 0.55, 0.7].some(function (r) {
                        inkRgb = mix(c, [0, 0, 0], r);
                        return ratio(inkRgb, [255, 255, 255]) >= 4.5;
                    });
                    ink = hex(inkRgb);
                }
                var onBrand =
                    ratio(c, [255, 255, 255]) >= ratio(c, [16, 24, 21])
                        ? "#ffffff"
                        : "#101815";
                preview.style.setProperty("--sf-brand", value);
                preview.style.setProperty("--sf-brand-dark", dark);
                preview.style.setProperty("--sf-brand-soft", soft);
                preview.style.setProperty(
                    "--sf-brand-ink",
                    value === "#0f5a43" ? value : ink,
                );
                preview.style.setProperty("--sf-on-brand", onBrand);
                document
                    .querySelectorAll(".color-preset")
                    .forEach(function (btn) {
                        btn.classList.toggle(
                            "is-active",
                            btn.getAttribute("data-color").toLowerCase() ===
                                value,
                        );
                    });
            };
            document.querySelectorAll(".color-preset").forEach(function (btn) {
                btn.addEventListener("click", function () {
                    color.value = btn.getAttribute("data-color");
                    paint();
                });
            });
            color.addEventListener("input", paint);
        })();
    </script>
@endsection
