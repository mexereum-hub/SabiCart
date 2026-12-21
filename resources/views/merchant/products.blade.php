@extends ('layout', ['title'=>'Products · '.$store->name])
@section ('content')
    <div class="page-head">
        <div>
            <div class="eyebrow">{{ strtoupper($store->name) }}</div>
            <h1>Products</h1>
            <p>Prices are in your store currency. {{ $productTotal }} of 20 products used.</p>
        </div>
        <a class="button" href="#new-product">+ Add product</a>
    </div>
    @include ('merchant._notices')
    @if (session('duplicate_id'))
        <div class="notice" style="margin: 10px 0">
            Product duplicated —
            <a href="#product-{{ session('duplicate_id') }}">edit the copy</a>
            to re-upload its photo and digital file.
        </div>
    @endif
    <section id="products">
        <div class="section-head">
            <div>
                <h2>Product catalogue</h2>
                <p>Physical stock is reserved when an order is created. Shoppers browse these products on your storefront and in WhatsApp.</p>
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
                Filter: <a href="/merchant/products">All</a>
                @foreach ($categories as $c)
                    ·
                    <a
                        href="/merchant/products?cat={{ urlencode($c) }}"
                        @if ($activeCat===$c) style="font-weight: 700"@endif
                        >{{ $c }}</a
                    >
                @endforeach
                @if ($activeCat)
                    ·
                    <a href="/merchant/products">clear</a>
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
                            href="{{ $products->previousPageUrl() }}"
                            >Previous</a
                        >
                    @endif
                    @if ($products->hasMorePages())
                        <a class="quiet" href="{{ $products->nextPageUrl() }}"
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
                                    >{{ $p->file_path ? 'Current file for new purchases: '.basename($p->file_path).'. Replacing it affects new purchases only.' : 'Required before this product can be visible.' }}</small
                                ></label
                            >
                            <p class="muted">Replacing the file affects future purchases only; previous buyers keep their purchased version and do not receive updates automatically. Removing the file hides this product but does not revoke existing downloads. Old versions are cleaned up only after no active order references them.</p>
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
                                                @checked ($v->featured)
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
                            href="{{ $products->previousPageUrl() }}"
                            >Previous</a
                        >
                    @endif
                    @if ($products->hasMorePages())
                        <a class="quiet" href="{{ $products->nextPageUrl() }}"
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
                    /><small>In your store currency — e.g. 25.00.</small></label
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
                        >Optional — up to 4 photos, JPG/PNG/WebP 5 MB each. The
                        first is the cover; WhatsApp shoppers swipe through all
                        of them.</small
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
                        f.querySelectorAll("[data-for]").forEach(function (l) {
                            l.hidden = l.dataset.for === "digital" ? !d : d;
                        });
                    }
                    t.addEventListener("change", sync);
                    sync();
                })();
            </script>
        @endif
    </section>
@endsection
