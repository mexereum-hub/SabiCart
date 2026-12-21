<?php

namespace App\Http\Controllers;

use App\Services\Catalog;
use App\Services\ProductName;
use App\Services\Storefront;
use App\Services\StorefrontTheme;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StorefrontController extends Controller
{
    public function index(Request $r, string $store)
    {
        $s = $this->store($store);
        if (! Catalog::active($s)) {
            return $this->offline($s);
        }
        $this->trackView($s);

        $q = mb_substr(trim((string) $r->query('q', '')), 0, 60);
        $cat = mb_substr(trim((string) $r->query('cat', '')), 0, 30);
        $sort = in_array($r->query('sort'), ['new', 'featured'], true) ? $r->query('sort') : '';

        $query = Catalog::listing($s);
        if ($q !== '') {
            // Mirrors the WhatsApp search: name, description and category on
            // the product plus the same fields on its variants.
            $like = '%'.addcslashes($q, '%_\\').'%';
            $query->where(function ($x) use ($like) {
                $x->where('name', 'like', $like)
                    ->orWhere('description', 'like', $like)
                    ->orWhere('category', 'like', $like)
                    ->orWhereExists(fn ($v) => $v->select(DB::raw(1))->from('products as v')->whereColumn('v.parent_id', 'products.id')->where(fn ($y) => $y->where('v.name', 'like', $like)->orWhere('v.description', 'like', $like)->orWhere('v.category', 'like', $like)));
            });
        }
        if ($cat !== '') {
            $query->where('category', $cat);
        }
        if ($sort === 'featured') {
            $query->where('featured', 1);
        }

        $products = ($sort === 'new'
            ? $query->orderByDesc('created_at')
            : $query->orderByDesc('featured')->orderByDesc('id')
        )->paginate(24, ['*'], 'page')->withQueryString();
        $catalogEmpty = $products->total() === 0 && ! Catalog::listing($s)->exists();
        $variants = $products->isEmpty() ? collect() : DB::table('products')
            ->where('store_id', $s->id)->whereIn('parent_id', $products->pluck('id')->all())->orderBy('id')->get()->groupBy('parent_id');

        $cards = $products->map(function ($p) use ($variants, $s) {
            $all = collect($variants->get($p->id, []));
            $buyable = $all->filter(fn ($v) => $v->active && ($v->type === 'digital' || (int) $v->stock > 0))->values();
            $hasVariants = $all->isNotEmpty();
            $images = Catalog::imagePaths($p);
            if (! $images && $buyable->isNotEmpty()) {
                $images = Catalog::imagePaths($buyable->first());
            }
            $from = $hasVariants ? (int) ($buyable->min('price') ?? $p->price) : (int) $p->price;
            $stock = (int) $buyable->where('type', 'physical')->sum('stock');
            $availability = $hasVariants
                ? $buyable->count().' option'.($buyable->count() === 1 ? '' : 's').($stock > 0 ? ' · '.$stock.' left' : '')
                : ($p->type === 'digital' ? 'Digital download' : ($p->stock === null ? 'In stock' : $p->stock.' left'));

            return [
                'product' => $p,
                'url' => Storefront::link($s).'/p/'.$p->id,
                'image' => $images[0] ?? null,
                'price' => $from,
                'from' => $hasVariants,
                'availability' => $availability,
            ];
        })->all();

        $categories = Catalog::listing($s)->whereNotNull('category')->where('category', '!=', '')
            ->distinct()->orderBy('category')->pluck('category');
        $shopUrl = Storefront::link($s);
        $filterUrl = function (array $changes) use ($shopUrl, $q, $cat, $sort) {
            $filters = array_filter(array_merge(['q' => $q, 'cat' => $cat, 'sort' => $sort], $changes), fn ($value) => $value !== '');

            return $shopUrl.($filters ? '?'.http_build_query($filters) : '');
        };

        return view('storefront.index', $this->state($r, $s) + [
            'store' => $s,
            'cards' => $cards,
            'categories' => $categories,
            'q' => $q,
            'cat' => $cat,
            'sort' => $sort,
            'filterUrl' => $filterUrl,
            'pagination' => $products,
            'catalogEmpty' => $catalogEmpty,
        ]);
    }

    public function product(Request $r, string $store, int $product)
    {
        $s = $this->store($store);
        if (! Catalog::active($s)) {
            return $this->offline($s);
        }

        $p = DB::table('products')->where('store_id', $s->id)->where('id', $product)->where('active', 1)->first();
        abort_unless($p !== null, 404);
        $this->trackView($s);

        if ($p->parent_id) {
            $parent = DB::table('products')->where('store_id', $s->id)->where('id', $p->parent_id)->where('active', 1)->first();
            abort_unless($parent !== null, 404);

            return redirect()->to(Storefront::link($s).'/p/'.$parent->id);
        }

        $allVariants = DB::table('products')->where('parent_id', $p->id)->orderBy('id')->get();
        $hasVariants = $allVariants->isNotEmpty();
        $variants = $allVariants->filter(fn ($v) => $v->active && ($v->type === 'digital' || (int) $v->stock > 0))->values();
        $buyable = ! $hasVariants && ($p->type === 'digital' || (int) $p->stock > 0);

        $images = Catalog::imagePaths($p);
        if (! $images && $variants->isNotEmpty()) {
            $images = Catalog::imagePaths($variants->first());
        }

        $options = $variants->map(function ($v) {
            $images = Catalog::imagePaths($v);

            return [
                'product' => $v,
                'name' => (string) $v->name,
                'price' => (int) $v->price,
                'image' => $images[0] ?? null,
                'max' => Catalog::maxQty($v),
                'availability' => $v->type === 'digital' ? 'Digital download' : $v->stock.' left',
            ];
        })->all();

        $variantStock = (int) $variants->where('type', 'physical')->sum('stock');
        $availability = $hasVariants
            ? ($variants->isEmpty() ? 'Sold out' : $variants->count().' option'.($variants->count() === 1 ? '' : 's').($variantStock > 0 ? ' · '.$variantStock.' left' : ''))
            : ($p->type === 'digital' ? 'Digital download' : ($p->stock === null ? 'In stock' : $p->stock.' left'));

        return view('storefront.product', $this->state($r, $s) + [
            'store' => $s,
            'product' => $p,
            'images' => $images,
            'hasVariants' => $hasVariants,
            'variants' => $options,
            'buyable' => $buyable,
            'price' => $hasVariants ? (int) ($variants->min('price') ?? $p->price) : (int) $p->price,
            'max' => $buyable ? Catalog::maxQty($p) : 0,
            'availability' => $availability,
        ]);
    }

    public function cart(Request $r, string $store)
    {
        $s = $this->store($store);
        if (! Catalog::active($s)) {
            return $this->offline($s);
        }

        return view('storefront.cart', $this->state($r, $s) + ['store' => $s]);
    }

    public function add(Request $r, string $store)
    {
        $s = $this->store($store);
        if (! Catalog::active($s)) {
            return $this->offline($s);
        }

        $v = $r->validate(['product_id' => 'required|integer', 'qty' => 'nullable|integer|min:1|max:10']);
        $p = Catalog::purchasable($s, (int) $v['product_id']);
        if (! $p) {
            return back()->withErrors(['cart' => 'That item is no longer available.']);
        }

        $state = $this->state($r, $s);
        $qty = min((int) ($v['qty'] ?? 1), Catalog::maxQty($p));
        $state['cart'][$p->id] = min(Catalog::maxQty($p), ($state['cart'][$p->id] ?? 0) + $qty);
        $r->session()->put($this->key($s), $state['cart']);

        return back()->with('message', ProductName::for($p).' added to your cart.');
    }

    public function update(Request $r, string $store)
    {
        $s = $this->store($store);
        if (! Catalog::active($s)) {
            return $this->offline($s);
        }

        $v = $r->validate(['product_id' => 'required|integer', 'qty' => 'required|integer|min:0|max:10']);
        $cart = $this->sessionCart($r, $s);
        $id = (int) $v['product_id'];
        $p = Catalog::purchasable($s, $id);
        if (! $p) {
            unset($cart[$id]);
            $r->session()->put($this->key($s), $cart);

            return back()->withErrors(['cart' => 'That item is no longer available and was removed.']);
        }

        $qty = min((int) $v['qty'], Catalog::maxQty($p));
        if ($qty < 1) {
            unset($cart[$id]);
        } else {
            $cart[$id] = $qty;
        }
        $r->session()->put($this->key($s), $cart);

        return back();
    }

    public function remove(Request $r, string $store)
    {
        $s = $this->store($store);
        if (! Catalog::active($s)) {
            return $this->offline($s);
        }

        $v = $r->validate(['product_id' => 'required|integer']);
        $cart = $this->sessionCart($r, $s);
        unset($cart[(int) $v['product_id']]);
        $r->session()->put($this->key($s), $cart);

        return back()->with('message', 'Item removed from your cart.');
    }

    public function checkout(Request $r, string $store)
    {
        $s = $this->store($store);
        if (! Catalog::active($s)) {
            return $this->offline($s);
        }

        $state = $this->state($r, $s);
        if (! $state['cart']) {
            return redirect()->to(Storefront::link($s).'/cart')->withErrors(['checkout' => 'Your cart is empty.']);
        }

        $number = Storefront::whatsappNumber($s);
        if (! $number) {
            return redirect()->to(Storefront::link($s).'/cart')
                ->withErrors(['checkout' => 'This store has not connected its WhatsApp number yet. Please try again later.']);
        }

        $token = Storefront::issueToken($s, $state['cart']);

        return redirect()->away('https://wa.me/'.$number.'?text='.rawurlencode('WEBORDER '.$token));
    }

    // PWA manifest — makes the storefront installable on Android/iOS.
    public function manifest(Request $r, string $store)
    {
        $s = $this->store($store);
        $base = Storefront::link($s);

        return response()->json([
            'name' => $s->name.' — Shop',
            'short_name' => mb_substr($s->name, 0, 12),
            'description' => 'Shop '.$s->name.' online.',
            'start_url' => $base.'/',
            'scope' => $base.'/',
            'display' => 'standalone',
            'background_color' => '#ffffff',
            'theme_color' => StorefrontTheme::palette($s)['brand'],
            'icons' => [
                ['src' => asset('branding/sabicart-icon.svg'), 'sizes' => 'any', 'type' => 'image/svg+xml', 'purpose' => 'any'],
            ],
        ]);
    }

    // Per-store service worker (scope is limited to /s/{store}/ by its URL).
    // Network-first for catalog pages so prices/stock stay fresh; cache-first
    // for static assets and product images so browsing survives spotty
    // networks. Only index and product pages may be served offline — cart and
    // checkout need a live session. The cache name embeds the stylesheet's
    // mtime so a CSS deploy busts it, and activation only deletes THIS
    // store's older caches: several stores share the same origin.
    public function serviceWorker(Request $r, string $store)
    {
        $s = $this->store($store);
        $assetVersion = filemtime(public_path('storefront.css'));
        $cache = 'sabicart-store-'.$s->id.'-v'.$assetVersion;
        $precache = json_encode([asset('storefront.css').'?v='.$assetVersion, asset('branding/sabicart-icon.svg')]);
        $base = '/s/'.Storefront::handle($s).'/';
        $offline = json_encode('<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Offline</title><body style="font-family:system-ui;display:grid;place-items:center;min-height:100vh;text-align:center;padding:20px"><div><h2>You\'re offline</h2><p>Reconnect to keep shopping — your cart is saved on the server.</p></div>');
        // Injected into cached pages served offline: prices/stock may be stale.
        $stale = json_encode('<div style="position:fixed;left:0;right:0;bottom:0;background:#7a5b00;color:#fff;font:13px system-ui;text-align:center;padding:8px;z-index:9999">Offline — prices and stock may be out of date.</div>');

        $js = <<<JS
const CACHE = '{$cache}';
const OWN_PREFIX = 'sabicart-store-{$s->id}-';
const PRECACHE = {$precache};
const OFFLINE = {$offline};
const STALE = {$stale};
const BASE = '{$base}';
// Only catalog pages may be served offline: the index and /p/{id} product
// pages. Cart, checkout and anything else always require the network.
const offlineOk = p => p === BASE || p === BASE.slice(0, -1) || p.startsWith(BASE + 'p/');
self.addEventListener('install', e => {
  e.waitUntil(caches.open(CACHE).then(c => c.addAll(PRECACHE)).then(() => self.skipWaiting()));
});
self.addEventListener('activate', e => {
  e.waitUntil(caches.keys().then(ks => Promise.all(ks.filter(k => k.startsWith(OWN_PREFIX) && k !== CACHE).map(k => caches.delete(k)))).then(() => self.clients.claim()));
});
self.addEventListener('fetch', e => {
  const url = new URL(e.request.url);
  if (e.request.method !== 'GET' || url.origin !== location.origin) return;
  if (e.request.mode === 'navigate') {
    const ok = offlineOk(url.pathname);
    e.respondWith(fetch(e.request).then(res => {
      if (res.ok && ok) { const copy = res.clone(); caches.open(CACHE).then(c => c.put(e.request, copy)); }
      return res;
    }).catch(() => {
      if (!ok) return new Response(OFFLINE, { headers: { 'Content-Type': 'text/html' } });
      return caches.match(e.request).then(r => {
        if (!r) return new Response(OFFLINE, { headers: { 'Content-Type': 'text/html' } });
        return r.text().then(html => {
          const body = html.includes('</body>') ? html.replace('</body>', STALE + '</body>') : html + STALE;
          const headers = new Headers(r.headers);
          headers.delete('content-encoding');
          headers.delete('content-length');
          headers.set('content-type', 'text/html; charset=utf-8');
          return new Response(body, { headers });
        });
      });
    }));
    return;
  }
  const cacheable = url.pathname.startsWith('/media/') || url.pathname.includes('storefront.css') || url.pathname.includes('/branding/');
  if (!cacheable) return;
  e.respondWith(caches.match(e.request).then(r => r || fetch(e.request).then(res => {
    if (res.ok) { const copy = res.clone(); caches.open(CACHE).then(c => c.put(e.request, copy)); }
    return res;
  })));
});
JS;

        return response($js, 200, ['Content-Type' => 'application/javascript; charset=utf-8', 'Cache-Control' => 'no-cache']);
    }

    private function store(string $handle): object
    {
        $store = Storefront::resolve($handle);
        abort_unless($store !== null, 404);

        return $store;
    }

    private function offline(object $s)
    {
        return response()->view('storefront.offline', [
            'store' => $s,
            'cartCount' => 0,
            'cartSubtotal' => 0,
        ], 503);
    }

    // Daily storefront view counter — powers the merchant analytics card.
    private function trackView(object $s): void
    {
        try {
            $day = now()->toDateString();
            $hit = DB::table('storefront_stats')->where('store_id', $s->id)->where('day', $day);
            if ($hit->exists()) {
                $hit->increment('views');
            } else {
                DB::table('storefront_stats')->insert(['store_id' => $s->id, 'day' => $day, 'views' => 1, 'created_at' => now(), 'updated_at' => now()]);
            }
        } catch (\Throwable) {
            // Analytics must never break the storefront.
        }
    }

    private function key(object $s): string
    {
        return 'storefront.cart.'.$s->id;
    }

    // Session cart, cleaned against current catalog rules.
    private function sessionCart(Request $r, object $s): array
    {
        $raw = $r->session()->get($this->key($s), []);
        if (! is_array($raw)) {
            return [];
        }
        $cart = [];
        foreach ($raw as $id => $qty) {
            $p = Catalog::purchasable($s, (int) $id);
            if (! $p) {
                continue;
            }
            $qty = min(max(1, (int) $qty), Catalog::maxQty($p));
            $cart[(int) $p->id] = $qty;
        }
        if ($cart !== $raw) {
            $r->session()->put($this->key($s), $cart);
        }

        return $cart;
    }

    // Cart, rendered lines and totals for the layout and cart page.
    private function state(Request $r, object $s): array
    {
        $cart = $this->sessionCart($r, $s);
        $rows = $cart ? DB::table('products')->where('store_id', $s->id)->whereIn('id', array_keys($cart))->get()->keyBy('id') : collect();
        $lines = [];
        $subtotal = 0;
        $count = 0;
        $physical = false;
        foreach ($cart as $id => $qty) {
            $p = $rows->get($id);
            if (! $p) {
                continue;
            }
            $images = Catalog::imagePaths($p);
            $lines[] = [
                'id' => (int) $p->id,
                'name' => ProductName::for($p),
                'price' => (int) $p->price,
                'qty' => $qty,
                'total' => (int) $p->price * $qty,
                'image' => $images[0] ?? null,
                'type' => $p->type,
                'max' => Catalog::maxQty($p),
            ];
            $subtotal += (int) $p->price * $qty;
            $count += $qty;
            $physical = $physical || $p->type === 'physical';
        }

        return [
            'cart' => $cart,
            'lines' => $lines,
            'cartCount' => $count,
            'cartSubtotal' => $subtotal,
            'cartPhysical' => $physical,
        ];
    }
}
