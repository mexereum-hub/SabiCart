<?php

namespace App\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class Commerce
{
    private function send(int $store, string $phone, string $text): void
    {
        DB::table('outbound_messages')->insert(['store_id' => $store, 'phone' => $phone, 'payload' => json_encode(['type' => 'text', 'text' => ['body' => $text]], JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now()]);
    }

    private function sendImage(int $store, string $phone, string $url, string $caption): void
    {
        DB::table('outbound_messages')->insert(['store_id' => $store, 'phone' => $phone, 'payload' => json_encode(['type' => 'image', 'image' => ['link' => $url, 'caption' => mb_substr($caption, 0, 1024)]], JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now()]);
    }

    private function sendButtons(int $store, string $phone, string $body, array $buttons): void
    {
        DB::table('outbound_messages')->insert(['store_id' => $store, 'phone' => $phone, 'payload' => json_encode(['type' => 'interactive', 'interactive' => ['type' => 'button', 'body' => ['text' => mb_substr($body, 0, 1024)], 'action' => ['buttons' => $buttons]]], JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now()]);
    }

    // Approved utility template send — bypasses the 24h window, so it goes straight to
    // the Graph API instead of the outbound queue. Template contract: body {{1}} = order
    // reference, {{2}} = fulfillment status text; name/language configured per store.
    public function sendTemplate(object $s, string $phone, string $reference, string $status): void
    {
        if (! $s->whatsapp_template) {
            throw new RuntimeException('No order-update template configured — set it in Settings.');
        }if (! $s->whatsapp_token || ! preg_match('/^\d+$/', (string) $s->phone_number_id)) {
            throw new RuntimeException('WhatsApp connection missing');
        }$version = config('services.meta.version');
        if (! preg_match('/^v\d+\.\d+$/', $version)) {
            throw new RuntimeException('Invalid API version');
        }Http::withToken(Crypt::decryptString($s->whatsapp_token))->timeout(12)->post('https://graph.facebook.com/'.$version.'/'.$s->phone_number_id.'/messages', ['messaging_product' => 'whatsapp', 'recipient_type' => 'individual', 'to' => $phone, 'type' => 'template', 'template' => ['name' => $s->whatsapp_template, 'language' => ['code' => 'en'], 'components' => [['type' => 'body', 'parameters' => [['type' => 'text', 'text' => $reference], ['type' => 'text', 'text' => $status]]]]]])->throw();
    }

    private function image(object $p): ?string
    {
        $urls = $this->images($p);

        return $urls[0] ?? null;
    }

    // All product photos as public URLs: primary image first, then gallery
    // extras. Variants fall back to their parent's whole set.
    private function images(object $p): array
    {
        $paths = $this->imagePaths($p);

        return array_map(fn ($x) => url('/media/'.$x), $paths);
    }

    private function imagePaths(object $p): array
    {
        return Catalog::imagePaths($p);
    }

    // A product with variant children is a grouping shell — only the variants
    // are purchasable. A variant is purchasable only while its parent is active.
    private function hasVariants(object $p): bool
    {
        return DB::table('products')->where('parent_id', $p->id)->exists();
    }

    private function parentActive(object $p): bool
    {
        return ! $p->parent_id || (bool) DB::table('products')->where('id', $p->parent_id)->where('active', 1)->exists();
    }

    private function active(object $s): bool
    {
        return Catalog::active($s);
    }

    private function amount(int $n, string $currency): string
    {
        return Money::format($n, $currency);
    }

    private function downloadToken(object $o, int $product): string
    {
        return rtrim(strtr(Crypt::encryptString(json_encode(['store' => $o->store_id, 'order' => $o->id, 'product' => $product, 'expires' => time() + 86400], JSON_THROW_ON_ERROR)), '+/', '-_'), '=');
    }

    private function downloadLines(object $o): array
    {
        $lines = [];
        foreach (OrderItems::for($o) as $item) {
            if ($item['type'] === 'digital') {
                $lines[] = $item['name'].': '.url('/download/'.urlencode($this->downloadToken($o, (int) $item['id'])));
            }
        }

        return $lines;
    }

    private function receipt(object $o): string
    {
        $lines = ['Payment verified for order '.$o->reference.'.'];
        foreach ($this->downloadLines($o) as $l) {
            $lines[] = $l;
        }if ((int) ($o->discount ?? 0) > 0) {
            $lines[] = 'Discount ('.($o->coupon_code ?? '').'): -'.$this->amount($o->discount, $o->currency);
        }$lines[] = 'Total: '.$this->amount($o->amount, $o->currency);
        if ($o->method === 'delivery') {
            $lines[] = 'The merchant will arrange a third-party courier.';
        }if ($o->method === 'pickup') {
            $s = DB::table('stores')->where('id', $o->store_id)->first();
            $lines[] = 'Pickup: '.($s->pickup_instructions ?: 'The merchant will confirm details.');
        }if ($o->tracking_url) {
            $lines[] = 'Tracking: '.$o->tracking_url;
        }$lines[] = 'Links expire after 24 hours; each asks for your order email or WhatsApp number before downloading. Send STATUS for fresh links. When a physical order is ready, the fulfillment code arrives by email.';

        return implode("\n", $lines);
    }

    private function tracking(object $o): string
    {
        if ($o->payment_status === 'paid') {
            return $this->receipt($o);
        }if ($o->payment_status === 'disputed') {
            return 'Order '.$o->reference.' payment is under review by the payment provider. We will update you once it is resolved. Send STATUS to check again.';
        }if ($o->payment_status === 'refunded') {
            return 'Order '.$o->reference.' has been refunded. If you have questions, message the store.';
        }if ($o->payment_status === 'cancelled') {
            return 'Order '.$o->reference.' was cancelled before payment completed. If you think this is a mistake, message the store.';
        }

        return 'Order '.$o->reference.' is awaiting payment verification. '.($o->checkout_url ? 'Complete payment here: '.$o->checkout_url : 'Checkout is being prepared.').' Send STATUS to check again.';
    }

    // Products a shopper may browse/buy: active, in stock (or digital), not a
    // parent shell with variants, and — for variants — under an active parent.
    private function browseable(object $s)
    {
        return Catalog::browseable($s);
    }

    // Builds WhatsApp list sections grouped by category. Variants take their
    // parent's category; uncategorised products land in "Other". Section and
    // row order follows product id order (oldest first).
    private function productSections(object $s, $products): array
    {
        $parents = DB::table('products')->whereIn('id', $products->pluck('parent_id')->filter()->unique())->get()->keyBy('id');
        $sections = [];
        foreach ($products as $p) {
            $par = $p->parent_id ? $parents->get($p->parent_id) : null;
            $cat = trim((string) ($par ? $par->category : $p->category)) ?: 'Other';
            $desc = ($par ? $par->name.' · ' : '').$p->type.' · '.$this->amount($p->price, $s->currency).($p->type === 'physical' && $p->stock !== null && $p->stock <= 5 ? ' · Only '.$p->stock.' left' : '');
            $sections[$cat][] = ['id' => 'view:'.$p->id, 'title' => mb_substr($p->name, 0, 24), 'description' => mb_substr($desc, 0, 72)];
        }$out = [];
        foreach ($sections as $cat => $rows) {
            $out[] = ['title' => mb_substr($cat, 0, 24), 'rows' => $rows];
        }

        return $out;
    }

    private function sendList(object $s, string $phone, array $sections, string $body): void
    {
        DB::table('outbound_messages')->insert(['store_id' => $s->id, 'phone' => $phone, 'payload' => json_encode(['type' => 'interactive', 'interactive' => ['type' => 'list', 'body' => ['text' => $body], 'action' => ['button' => 'Browse products', 'sections' => $sections]]], JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now()]);
    }

    private function menu(object $s, string $phone, int $page): void
    {
        $products = $this->browseable($s)->orderByDesc('featured')->orderBy('id')->offset($page * 9)->limit(10)->get();
        if (! $products->count()) {
            $this->send($s->id, $phone, 'No products available.');

            return;
        }$shown = $products->take(9);
        $sections = $this->productSections($s, $shown);
        if ($products->count() > 9) {
            $sections[count($sections) - 1]['rows'][] = ['id' => 'page:'.($page + 1), 'title' => 'More products'];
        }$this->sendList($s, $phone, $sections, 'Shop online: '.Storefront::link($s)."\nOr choose an item to add. Send CART or CHECKOUT.");
        $this->maybeShowAd($s, $phone);
    }

    // Sponsored offer for opted-in shoppers, throttled per phone. Records the
    // impression and stamps last_ad_at inside Ad::presentToShopper.
    private function maybeShowAd(object $s, string $phone): void
    {
        $ad = Ad::presentToShopper($phone);
        if (! $ad) {
            return;
        }
        $this->sendButtons($s->id, $phone, 'Sponsored: '.$ad['title'].($ad['body'] ? "\n".$ad['body'] : ''), [
            ['type' => 'reply', 'reply' => ['id' => 'adview:'.$ad['id'], 'title' => 'View offer']],
            ['type' => 'reply', 'reply' => ['id' => 'menu', 'title' => 'Back to menu']],
        ]);
    }

    // Free-text product search: matches name, description and category on the
    // product plus the same fields on a variant's parent, so "cotton" finds
    // "Men Cotton Tee" and "shirt" finds "Shirt — Red / M".
    private function search(object $s, string $phone, string $term): void
    {
        $like = '%'.addcslashes($term, '%_\\').'%';
        $found = $this->browseable($s)
            ->where(fn ($q) => $q->where('name', 'like', $like)
                ->orWhere('description', 'like', $like)
                ->orWhere('category', 'like', $like)
                ->orWhereExists(fn ($x) => $x->select(DB::raw(1))->from('products as pp')->whereColumn('pp.id', 'products.parent_id')->where(fn ($y) => $y->where('pp.name', 'like', $like)->orWhere('pp.description', 'like', $like)->orWhere('pp.category', 'like', $like))))
            ->orderByDesc('featured')->orderBy('id')->limit(10)->get();
        if (! $found->count()) {
            $this->send($s->id, $phone, 'No products match "'.$term.'". Send MENU to browse everything.');

            return;
        }$shown = $found->take(9);
        $sections = $this->productSections($s, $shown);
        $body = 'Results for "'.$term.'" — tap a product for details.';
        if ($found->count() > 9) {
            $body = 'Top '.$shown->count().' matches for "'.$term.'" — refine your search for more.';
        }$this->sendList($s, $phone, $sections, $body);
    }

    private function cartSubtotal(object $s, array $cart): int
    {
        $ids = array_keys($cart);
        if (! $ids) {
            return 0;
        }

        return (int) DB::table('products')->where('store_id', $s->id)->whereIn('id', $ids)->get()
            ->sum(fn ($p) => $p->price * ($cart[$p->id] ?? 0));
    }

    // Total parcel weight in grams for the cart (physical items only). A
    // variant with no weight of its own inherits its parent's. Falls back to
    // 0 when nothing has a weight — the flat delivery_fee then applies.
    private function cartWeight(object $s, array $cart): int
    {
        $ids = array_keys($cart);
        if (! $ids) {
            return 0;
        }
        $rows = DB::table('products')->where('store_id', $s->id)->whereIn('id', $ids)->get();
        $parents = $rows->pluck('parent_id')->filter()->isEmpty() ? collect() : DB::table('products')->whereIn('id', $rows->pluck('parent_id')->filter()->unique())->pluck('weight', 'id');

        return (int) $rows->sum(function ($p) use ($cart, $parents) {
            $w = $p->weight ?? ($p->parent_id ? ($parents[$p->parent_id] ?? null) : null);

            return max(0, (int) ($w ?? 0)) * ($cart[$p->id] ?? 0);
        });
    }

    // Delivery charge for a checkout: free over the merchant's threshold,
    // otherwise the per-state zone fee (explicit merchant pricing wins),
    // otherwise a Sendbox quote when enabled for uncovered states, otherwise
    // the flat delivery_fee.
    // Returns ['rate' => int (kobo), 'carrier' => string|null,
    //          'quoted' => 1|0|null, 'fallback' => bool].
    // 'quoted' is 1 only for a live Sendbox quote, 0 when a Sendbox quote was
    // expected but unavailable and the flat fee was used instead, and null
    // when the fee was never quote-based (pickup, zone, flat, free shipping).
    // 'fallback' marks that last case so the shopper sees an honest label —
    // checkout is NOT paused on a quoting outage, availability wins, but the
    // standard rate is disclosed instead of silently charged.
    private function deliveryCharge(object $s, array $state, string $phone = ''): array
    {
        $flatRate = (int) ($s->delivery_fee ?? 0);
        if ($state['method'] !== 'delivery') {
            return ['rate' => 0, 'carrier' => null, 'quoted' => null, 'fallback' => false];
        }

        // Free-delivery threshold compares against the item subtotal (the fee
        // itself never counts toward it).
        $freeOver = (int) ($s->free_shipping_over ?? 0);
        if ($freeOver > 0 && $this->cartSubtotal($s, $state['cart']) >= $freeOver) {
            return ['rate' => 0, 'carrier' => 'Free shipping', 'quoted' => null, 'fallback' => false];
        }

        $destination = $state['delivery_state'] ?? Shipping::stateInText((string) ($state['address'] ?? ''));
        $zone = $this->zoneRate($s, $destination);
        if ($zone !== null) {
            return ['rate' => $zone, 'carrier' => null, 'quoted' => null, 'fallback' => false];
        }

        // Merchants may paste their own Sendbox token; when blank the platform
        // token from SENDBOX_SECRET_KEY is used for every store.
        $storeKey = trim((string) ($s->sendbox_key ?? ''));
        if (! $s->sendbox_enabled || ($storeKey === '' && ! Sendbox::configured())) {
            return ['rate' => $flatRate, 'carrier' => null, 'quoted' => null, 'fallback' => false];
        }

        $origin = Shipping::merchantState($s);
        $weight = $this->cartWeight($s, $state['cart']);

        if ($origin === null || $destination === null || $weight <= 0) {
            // Sendbox quoting is on but this order lacks what a quote needs
            // (merchant origin state, destination, or item weights) — fall
            // back to the flat fee and say so.
            logger()->warning('sendbox_quote_unavailable', [
                'store' => $s->id, 'origin' => $origin, 'destination' => $destination, 'weight' => $weight,
            ]);

            return ['rate' => $flatRate, 'carrier' => null, 'quoted' => 0, 'fallback' => true];
        }

        try {
            $quote = Sendbox::quote([
                'origin' => [
                    'name' => $s->name,
                    'street' => $s->address ?? null,
                    'state' => $origin,
                    'country' => 'NG',
                    'phone' => $s->whatsapp_number ?? null,
                ],
                'destination' => [
                    'street' => $state['address'] ?? null,
                    'state' => $destination,
                    'country' => 'NG',
                    'phone' => $phone,
                    'email' => $state['email'] ?? null,
                ],
                'weight_kg' => $weight / 1000,
                'total_value' => $this->cartSubtotal($s, $state['cart']) / 100,
                'currency' => $s->currency,
            ], $storeKey !== '' ? $storeKey : null);

            return ['rate' => (int) $quote['amount'], 'carrier' => $quote['carrier'], 'quoted' => 1, 'fallback' => false];
        } catch (SendboxException $e) {
            // Rate quote failed — keep the checkout moving with the flat fee
            // rather than pausing sales during a courier outage, but flag the
            // fallback so it is disclosed to the shopper and on the order.
            logger()->warning('sendbox_quote_failed', [
                'store' => $s->id, 'origin' => $origin, 'destination' => $destination,
                'error' => get_class($e), 'detail' => mb_substr($e->getMessage(), 0, 300),
            ]);

            return ['rate' => $flatRate, 'carrier' => null, 'quoted' => 0, 'fallback' => true];
        }
    }

    // Shopper-facing delivery fee hint: flat amount, "varies by state" when the
    // merchant set zone fees, "calculated at checkout" when Sendbox quoting is
    // on, otherwise the flat delivery_fee.
    private function deliveryHint(object $s): string
    {
        $zones = json_decode((string) ($s->delivery_fees ?? ''), true);
        if (is_array($zones) && $zones !== []) {
            return 'delivery fee varies by destination state';
        }
        if ($s->sendbox_enabled) {
            return 'delivery fee calculated at checkout';
        }

        return 'delivery fee '.$this->amount((int) ($s->delivery_fee ?? 0), $s->currency);
    }

    // Per-state delivery fee override (kobo) from the merchant's zone fees;
    // null when the destination state has no override — caller falls back to
    // the flat delivery_fee.
    private function zoneRate(object $s, ?string $state): ?int
    {
        if ($state === null) {
            return null;
        }
        $zones = json_decode((string) ($s->delivery_fees ?? ''), true);
        if (! is_array($zones) || ! array_key_exists($state, $zones)) {
            return null;
        }

        return (int) $zones[$state];
    }

    // Rebuild a storefront cart against live catalog rules: drop items that
    // are hidden/sold out and clamp quantities to available stock.
    private function validCart(object $s, array $cart): array
    {
        $out = [];
        foreach ($cart as $id => $qty) {
            $p = Catalog::purchasable($s, (int) $id);
            if (! $p) {
                continue;
            }
            $qty = min(max(1, (int) $qty), Catalog::maxQty($p));
            $out[(int) $p->id] = $qty;
        }

        return $out;
    }

    // Product detail card: photo (if any), name, description, price and stock
    // hint, then Add to cart / Back / Menu buttons. "Back" returns to whatever
    // list the shopper came from (tracked in conversation state).
    private function detail(object $s, string $phone, int $id): void
    {
        $p = $this->browseable($s)->where('id', $id)->first();
        if (! $p) {
            $this->send($s->id, $phone, 'Item unavailable. Send MENU.');

            return;
        }$name = ProductName::for($p);
        $price = $this->amount($p->price, $s->currency);
        $stock = $p->type === 'physical' ? ($p->stock <= 5 ? 'Only '.$p->stock.' left' : 'In stock') : 'Digital download';
        $lines = [$name];
        if (! empty($p->description)) {
            $lines[] = $p->description;
        }$lines[] = $p->type.' · '.$price.' · '.$stock;
        $detailText = implode("\n", $lines);
        $buttons = [
            ['type' => 'reply', 'reply' => ['id' => 'addv:'.$p->id, 'title' => 'Add to cart']],
            ['type' => 'reply', 'reply' => ['id' => 'back', 'title' => 'Back']],
            ['type' => 'reply', 'reply' => ['id' => 'menu', 'title' => 'Menu']],
        ];
        $urls = $this->images($p);
        if ($urls) {
            // Photos are the detail card: the first carries the full text, extras
            // follow as a swipeable sequence, then the buttons.
            $this->sendImage($s->id, $phone, $urls[0], $detailText);
            foreach (array_slice($urls, 1) as $u) {
                $this->sendImage($s->id, $phone, $u, $name);
            }$this->sendButtons($s->id, $phone, $name.' — '.$price.' · '.$stock."\nTap Add to cart, Back or Menu.", $buttons);
        } else {
            $this->sendButtons($s->id, $phone, $detailText, $buttons);
        }
    }

    public function message(object $s, array $m): void
    {
        $phone = (string) ($m['from'] ?? '');
        $id = (string) ($m['id'] ?? '');
        $input = ($m['type'] ?? '') === 'text' ? ($m['text']['body'] ?? null) : ($m['interactive']['list_reply']['id'] ?? $m['interactive']['button_reply']['id'] ?? null);
        if (! preg_match('/^\d{6,20}$/', $phone) || ! $id || ! is_string($input)) {
            return;
        }
        DB::transaction(function () use ($s, $phone, $id, $input) {
            if (DB::table('message_receipts')->where('message_id', $id)->exists()) {
                return;
            }DB::table('message_receipts')->insert(['store_id' => $s->id, 'message_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
            $row = DB::table('conversations')->where('store_id', $s->id)->where('phone', $phone)->lockForUpdate()->first();
            $state = $row ? (json_decode($row->state, true) ?: []) : ['cart' => [], 'step' => 'browse'];
            $state += ['cart' => [], 'step' => 'browse'];
            $raw = trim($input);
            if (mb_strlen($raw) > 500) {
                $this->send($s->id, $phone, 'Message too long — please keep it under 500 characters and try again.');

                return;
            }$raw = mb_substr($raw, 0, 500);
            $cmd = mb_strtolower($raw);
            $active = $this->active($s);
            if ($cmd === 'status') {
                $o = DB::table('store_orders')->where('store_id', $s->id)->where('phone', $phone)->where('payment_status', 'paid')->orderByDesc('id')->first();
                $pending = DB::table('store_orders')->where('store_id', $s->id)->where('phone', $phone)->where('payment_status', 'pending')->orderByDesc('id')->first();
                $this->send($s->id, $phone, $o ? $this->receipt($o) : ($pending ? 'Order '.$pending->reference.' is awaiting payment verification. '.($pending->checkout_url ?: 'Checkout is being prepared.') : 'No paid or pending orders.'));
            } elseif ($cmd === 'orders') {
                $os = DB::table('store_orders')->where('store_id', $s->id)->where('phone', $phone)->orderByDesc('id')->limit(5)->get();
                if (! $os->count()) {
                    $this->send($s->id, $phone, 'No orders yet. Send MENU to start shopping.');
                } else {
                    $lines = ['Your recent orders:'];
                    foreach ($os as $o) {
                        $st = $o->payment_status === 'paid' ? 'Paid' : ($o->payment_status === 'pending' ? 'Awaiting payment' : ucfirst($o->payment_status));
                        $lines[] = '• '.$o->reference.' — '.$st.' · '.Money::format((int) $o->amount, $o->currency);
                    } $lines[] = 'Send an order number for full details, or STATUS for the latest.';
                    $this->send($s->id, $phone, implode("\n", $lines));
                }
            } elseif (preg_match('/(?<![a-z0-9])(ord[a-z0-9]{30})(?![a-z0-9])/i', $raw, $match)) {
                $ref = strtolower($match[1]);
                $o = DB::table('store_orders')->where('store_id', $s->id)->where('phone', $phone)->where('reference', $ref)->first();
                $this->send($s->id, $phone, $o ? $this->tracking($o) : 'We could not find order '.$ref.' for this number. Send STATUS to see your latest order.');
            } elseif (! $active) {
                $this->send($s->id, $phone, 'This store is currently unavailable. Please contact the merchant.');
            } elseif (preg_match('/^weborder\s+([a-z0-9]{16,64})$/i', $cmd, $match)) {
                // A shopper tapped Checkout on the public storefront. The token
                // carries their cart; rebuild it here and continue the normal
                // pickup/delivery -> email -> address -> Paystack flow.
                $cart = Storefront::redeemToken($match[1], $s);
                $cart = $cart === null ? [] : $this->validCart($s, $cart);
                if (! $cart) {
                    $this->send($s->id, $phone, 'That storefront checkout has expired or its items are no longer available. Open the store again and tap Checkout.');
                } else {
                    $state['cart'] = $cart;
                    unset($state['email'], $state['address'], $state['delivery_state']);
                    $physical = DB::table('products')->where('store_id', $s->id)->whereIn('id', array_keys($cart))->where('type', 'physical')->exists();
                    $state['method'] = $physical ? null : 'digital';
                    $state['step'] = $physical ? 'method' : 'email';
                    $lines = ['Your storefront cart is ready:'];
                    foreach ($cart as $pid => $qty) {
                        $p = DB::table('products')->where('store_id', $s->id)->where('id', $pid)->first();
                        if ($p) {
                            $lines[] = ProductName::for($p).' ×'.$qty.' — '.$this->amount($p->price * $qty, $s->currency);
                        }
                    }
                    $lines[] = 'Total: '.$this->amount($this->cartSubtotal($s, $cart), $s->currency).($physical ? ' + '.$this->deliveryHint($s).' if delivered.' : '');
                    if ($physical) {
                        $lines[] = 'How would you like to receive it?';
                        $this->sendButtons($s->id, $phone, implode("\n", $lines), [
                            ['type' => 'reply', 'reply' => ['id' => 'pickup', 'title' => 'Pickup']],
                            ['type' => 'reply', 'reply' => ['id' => 'delivery', 'title' => 'Delivery']],
                            ['type' => 'reply', 'reply' => ['id' => 'menu', 'title' => 'Back to menu']],
                        ]);
                    } else {
                        $lines[] = 'Reply with your email for Paystack checkout.';
                        $this->send($s->id, $phone, implode("\n", $lines));
                    }
                }
            } elseif (in_array($cmd, ['menu', 'hi', 'hello', 'start'], true)) {
                $state['step'] = 'browse';
                $state['list_ctx'] = 'menu:0';
                $this->menu($s, $phone, 0);
            } elseif (preg_match('/^page:(\d{1,4})$/', $cmd, $match)) {
                $state['list_ctx'] = 'menu:'.(int) $match[1];
                $this->menu($s, $phone, (int) $match[1]);
            } elseif (preg_match('/^view:(\d+)$/', $cmd, $match)) {
                $this->detail($s, $phone, (int) $match[1]);
            } elseif (preg_match('/^addv?:(\d+)$/', $cmd, $match)) {
                $p = DB::table('products')->where('store_id', $s->id)->where('active', 1)->where('id', $match[1])->first();
                if (! $p || ($p->type === 'physical' && $p->stock < 1) || ! $this->parentActive($p)) {
                    $this->send($s->id, $phone, 'Item unavailable. Send MENU.');
                } elseif ($this->hasVariants($p)) {
                    $this->send($s->id, $phone, $p->name.' has options — send MENU and choose one.');
                } else {
                    $state['cart'][$p->id] = min(10, ($state['cart'][$p->id] ?? 0) + 1);
                    $state['step'] = 'browse';
                    $body = 'Added '.ProductName::for($p).' ×'.$state['cart'][$p->id].'. Cart total: '.$this->amount($this->cartSubtotal($s, $state['cart']), $s->currency).'.';
                    $buttons = [
                        ['type' => 'reply', 'reply' => ['id' => 'cart', 'title' => 'View cart']],
                        ['type' => 'reply', 'reply' => ['id' => 'checkout', 'title' => 'Checkout']],
                        ['type' => 'reply', 'reply' => ['id' => 'menu', 'title' => 'Menu']],
                    ];
                    $url = $this->image($p);
                    if ($url) {
                        $this->sendImage($s->id, $phone, $url, $body);
                        $this->sendButtons($s->id, $phone, 'Tap below to continue.', $buttons);
                    } else {
                        $this->sendButtons($s->id, $phone, $body, $buttons);
                    }
                }
            } elseif ($cmd === 'clear') {
                $state = ['cart' => [], 'step' => 'browse'];
                $this->send($s->id, $phone, 'Cart cleared. Send MENU.');
            } elseif ($cmd === 'cart') {
                $lines = [];
                foreach ($state['cart'] as $pid => $qty) {
                    $p = DB::table('products')->where('store_id', $s->id)->where('id', $pid)->where('active', 1)->first();
                    if ($p) {
                        $lines[] = ProductName::for($p).' × '.$qty.' — '.$this->amount($p->price * $qty, $s->currency);
                    }
                }if (! $lines) {
                    $this->send($s->id, $phone, 'Your cart is empty. Send MENU.');
                } else {
                    $body = implode("\n", $lines).'\nTotal: '.$this->amount($this->cartSubtotal($s, $state['cart']), $s->currency)."\nReply REMOVE <name> to delete, MORE/LESS to change quantity.";
                    $this->sendButtons($s->id, $phone, $body, [
                        ['type' => 'reply', 'reply' => ['id' => 'checkout', 'title' => 'Checkout']],
                        ['type' => 'reply', 'reply' => ['id' => 'clear', 'title' => 'Clear cart']],
                        ['type' => 'reply', 'reply' => ['id' => 'menu', 'title' => 'Menu']],
                    ]);
                }
            } elseif (preg_match('/^(remove|less|more)(?:\s+(.{1,60}))?$/', $cmd, $m) && $state['cart']) {
                $needle = trim((string) ($m[2] ?? ''));
                $pid = null;
                if ($needle === '') {
                    $pid = array_key_last($state['cart']);
                } else {
                    $exact = null;
                    $partial = null;
                    foreach ($state['cart'] as $id => $qty) {
                        $prod = DB::table('products')->where('store_id', $s->id)->where('id', $id)->first();
                        if (! $prod) {
                            continue;
                        }$display = ProductName::for($prod);
                        if (mb_strtolower($display) === $needle) {
                            $exact = $id;
                            break;
                        }if ($partial === null && mb_stripos($display, $needle) !== false) {
                            $partial = $id;
                        }
                    }$pid = $exact ?? $partial;
                }
                if ($pid === null) {
                    $this->send($s->id, $phone, 'No cart item matches "'.$needle.'". Send CART to see your items.');
                } else {
                    $name = ProductName::for(DB::table('products')->where('id', $pid)->first());
                    $qty = $state['cart'][$pid];
                    if ($m[1] === 'remove') {
                        unset($state['cart'][$pid]);
                        $msg = 'Removed '.$name.' from your cart.';
                    } elseif ($m[1] === 'less') {
                        $nq = $qty - 1;
                        if ($nq < 1) {
                            unset($state['cart'][$pid]);
                            $msg = 'Removed '.$name.' from your cart.';
                        } else {
                            $state['cart'][$pid] = $nq;
                            $msg = 'Updated '.$name.' to ×'.$nq.'.';
                        }
                    } else {
                        $nq = min(10, $qty + 1);
                        $state['cart'][$pid] = $nq;
                        $msg = 'Updated '.$name.' to ×'.$nq.($qty >= 10 ? ' — maximum quantity is 10.' : '.');
                    }$this->send($s->id, $phone, $msg.' Send CART, CHECKOUT or CLEAR.');
                }
            } elseif (preg_match('/^coupon(?:\s+(\S{1,40}))?$/', $cmd, $m)) {
                $arg = strtoupper(trim((string) ($m[1] ?? '')));
                if ($arg === '' || $arg === 'REMOVE' || $arg === 'NONE' || $arg === 'OFF') {
                    $state['coupon'] = null;
                    $this->send($s->id, $phone, 'Coupon removed.');
                } else {
                    $c = Coupon::find($s, $arg);
                    $why = $c ? Coupon::usable($c) : null;
                    if (! $c) {
                        $this->send($s->id, $phone, 'Unknown coupon code.');
                    } elseif ($why) {
                        $this->send($s->id, $phone, 'Coupon '.$arg.' cannot be used — '.$why.'.');
                    } else {
                        $state['coupon'] = $c->code;
                        $this->send($s->id, $phone, 'Coupon '.$c->code.' applied — '.Coupon::describe($c, $s).'. Send CART to review or CHECKOUT to pay.');
                    }
                }
            } elseif (preg_match('/^ads(?:\s+(on|off))?$/', $cmd, $m)) {
                $arg = strtolower((string) ($m[1] ?? ''));
                if ($arg === '') {
                    $pref = DB::table('shopper_ad_prefs')->where('phone', $phone)->first();
                    $on = $pref && $pref->opted_in;
                    $bal = $pref ? (int) $pref->reward_balance_kobo : 0;
                    $pend = $pref ? (int) $pref->reward_pending_kobo : 0;
                    $this->send($s->id, $phone, 'Sponsored offers are '.($on ? 'ON' : 'OFF').'. Earn shipping credit by tapping "View offer" on sponsored messages — '.$this->amount($bal, $s->currency).' ready'.($pend ? ', '.$this->amount($pend, $s->currency).' pending your next paid order' : '').'. Send ADS ON or ADS OFF to change.');
                } else {
                    Ad::setOptIn($phone, $s->id, $arg === 'on');
                    $this->send($s->id, $phone, $arg === 'on' ? 'Sponsored offers are ON — you may occasionally see a Sponsored message with a View offer button. Rewards become shipping credit after your next paid order. Send ADS OFF anytime.' : 'Sponsored offers are OFF. Send ADS ON to opt back in.');
                }
            } elseif (preg_match('/^adview:(\d{1,10})$/', $cmd, $m)) {
                $adId = (int) $m[1];
                $adRow = DB::table('ads')->where('id', $adId)->where('status', 'active')->first();
                if (! $adRow) {
                    $this->send($s->id, $phone, 'That offer is no longer available.');
                } else {
                    $res = Ad::recordOfferClick($adId, $phone);
                    $this->send($s->id, $phone, 'Sponsored: '.$adRow->title.($adRow->body ? "\n".$adRow->body : '')."\n\n".$adRow->destination_url."\n\n".$res['message']);
                }
            } elseif ($cmd === 'back') {
                $state['step'] = 'browse';
                $ctx = (string) ($state['list_ctx'] ?? 'menu:0');
                if (str_starts_with($ctx, 'menu:')) {
                    $this->menu($s, $phone, (int) substr($ctx, 5));
                } else {
                    $term = str_starts_with($ctx, 'search:') ? substr($ctx, 7) : '';
                    if ($term !== '') {
                        $this->search($s, $phone, $term);
                    } else {
                        $this->menu($s, $phone, 0);
                    }
                }
            } elseif ($cmd === 'checkout') {
                if (! $state['cart']) {
                    $this->send($s->id, $phone, 'Your cart is empty. Send MENU.');
                } else {
                    $physical = DB::table('products')->where('store_id', $s->id)->whereIn('id', array_keys($state['cart']))->where('type', 'physical')->exists();
                    $state['method'] = $physical ? null : 'digital';
                    unset($state['address'], $state['delivery_state']);
                    $state['step'] = $physical ? 'method' : 'email';
                    $subtotal = $this->cartSubtotal($s, $state['cart']);
                    $this->send($s->id, $phone, $physical ? 'Reply PICKUP or DELIVERY. Cart: '.$this->amount($subtotal, $s->currency).' + '.$this->deliveryHint($s).' if delivered.' : 'Reply with your email for Paystack checkout. Cart total: '.$this->amount($subtotal, $s->currency).'.');
                }
            } elseif ($state['step'] === 'method') {
                if (in_array($cmd, ['pickup', 'delivery'], true)) {
                    $state['method'] = $cmd;
                    unset($state['address'], $state['delivery_state']);
                    $this->afterMethod($s, $phone, $state);
                } else {
                    $this->askMethod($s, $phone);
                }
            } elseif ($state['step'] === 'email') {
                if (! filter_var($raw, FILTER_VALIDATE_EMAIL) || strlen($raw) > 190) {
                    $this->send($s->id, $phone, 'Enter a valid email address.');
                } else {
                    $state['email'] = $raw;
                    $this->afterEmail($s, $phone, $state);
                }
            } elseif ($state['step'] === 'state') {
                if (in_array($cmd, ['pickup', 'delivery'], true)) {
                    $state['method'] = $cmd;
                    unset($state['address'], $state['delivery_state']);
                    $this->afterMethod($s, $phone, $state);
                } elseif (in_array($cmd, ['menu', 'cancel'], true)) {
                    $state['step'] = 'browse';
                    $this->send($s->id, $phone, 'Checkout paused — your cart is saved. Send CART to review or CHECKOUT to try again.');
                } else {
                    $picked = Shipping::normalize($raw);
                    if ($picked === null) {
                        $this->send($s->id, $phone, 'We could not recognise that state. '.Shipping::shopperPrompt($s));
                    } elseif (! Shipping::serviceable($s, $picked)) {
                        $this->declineDelivery($s, $phone, $state, $picked);
                    } else {
                        $state['delivery_state'] = $picked;
                        $state['step'] = 'address';
                        $this->send($s->id, $phone, 'Great — we deliver to '.$picked.'. Reply with your full delivery address: street, area and city.');
                    }
                }
            } elseif ($state['step'] === 'address') {
                if (in_array($cmd, ['pickup', 'delivery'], true)) {
                    $state['method'] = $cmd;
                    unset($state['address'], $state['delivery_state']);
                    $this->afterMethod($s, $phone, $state);
                } elseif (in_array($cmd, ['menu', 'cancel'], true)) {
                    $state['step'] = 'browse';
                    $this->send($s->id, $phone, 'Checkout paused — your cart is saved. Send CART to review or CHECKOUT to try again.');
                } else {
                    $words = preg_split('/\s+/', $raw);
                    if (mb_strlen($raw) < 8 || mb_strlen($raw) > 400 || count($words) < 2) {
                        $this->send($s->id, $phone, 'Please provide a full delivery address — street, area and city (a few words).');
                    } else {
                        $mentioned = Shipping::stateInText($raw);
                        if (Shipping::configured($s)) {
                            // Trust the state named in the address (last one, so
                            // street names don't mislead) over the earlier reply.
                            $deliveryState = $mentioned ?? ($state['delivery_state'] ?? null);
                            if ($deliveryState === null || ! Shipping::serviceable($s, $deliveryState)) {
                                $this->declineDelivery($s, $phone, $state, $deliveryState ?: 'your area');
                            } else {
                                $state['delivery_state'] = $deliveryState;
                                $state['address'] = $raw;
                                $this->createOrder($s, $phone, $state);
                            }
                        } else {
                            $state['address'] = $raw;
                            $this->createOrder($s, $phone, $state);
                        }
                    }
                }
            } else {
                if (mb_strlen($raw) >= 2) {
                    $term = mb_substr($raw, 0, 60);
                    $state['list_ctx'] = 'search:'.$term;
                    $this->search($s, $phone, $term);
                } else {
                    $this->send($s->id, $phone, 'Send MENU to browse or type a product name to search. CART to review, CHECKOUT to pay, COUPON CODE for discounts, ORDERS for history, STATUS for your latest order.');
                }
            }
            DB::table('conversations')->updateOrInsert(['store_id' => $s->id, 'phone' => $phone], ['state' => json_encode($state, JSON_THROW_ON_ERROR), 'last_message_at' => now(), 'updated_at' => now(), 'created_at' => $row->created_at ?? now()]);
        });
    }

    private function askMethod(object $s, string $phone): void
    {
        $this->sendButtons($s->id, $phone, 'How would you like to receive your order?', [
            ['type' => 'reply', 'reply' => ['id' => 'pickup', 'title' => 'Pickup']],
            ['type' => 'reply', 'reply' => ['id' => 'delivery', 'title' => 'Delivery']],
            ['type' => 'reply', 'reply' => ['id' => 'menu', 'title' => 'Back to menu']],
        ]);
    }

    // Continue a checkout after pickup/delivery is chosen: ask for the email
    // if it is not on file, otherwise go straight to the next missing detail.
    private function afterMethod(object $s, string $phone, array &$state): void
    {
        if (empty($state['email'])) {
            $state['step'] = 'email';
            $charge = $this->deliveryCharge($s, $state, $phone);
            $deliveryLine = $state['method'] === 'delivery'
                ? ' + delivery fee '.$this->amount($charge['rate'], $s->currency).($charge['carrier'] ? ' via '.$charge['carrier'] : '').(! empty($charge['fallback']) ? ' (standard rate — courier quote unavailable)' : '')
                : '';
            $this->send($s->id, $phone, 'Reply with your email for Paystack checkout. Total: '.$this->amount($this->cartSubtotal($s, $state['cart']) + $charge['rate'], $s->currency).$deliveryLine.'.');

            return;
        }
        $this->afterEmail($s, $phone, $state);
    }

    // After email: pickup/digital orders are ready to create; delivery asks
    // for the shopper's state when the merchant has delivery coverage set.
    private function afterEmail(object $s, string $phone, array &$state): void
    {
        if ($state['method'] === 'delivery' && Shipping::configured($s)) {
            $state['step'] = 'state';
            unset($state['delivery_state'], $state['address']);
            $this->send($s->id, $phone, Shipping::shopperPrompt($s));

            return;
        }
        if ($state['method'] === 'delivery') {
            $state['step'] = 'address';
            unset($state['delivery_state']);
            $this->send($s->id, $phone, 'Reply with your full delivery address.');

            return;
        }
        $this->createOrder($s, $phone, $state);
    }

    // Refuse an out-of-coverage delivery before any order exists: keep the
    // cart and email, clear the bad address/state, and offer pickup instead.
    private function declineDelivery(object $s, string $phone, array &$state, string $stateName): void
    {
        unset($state['delivery_state'], $state['address']);
        $state['step'] = 'method';
        $body = 'Sorry, we do not deliver to '.$stateName.'. This store delivers within '.Shipping::coverageLabel($s).'. No order was created and you have not been charged. Your cart is saved — choose Pickup to collect from the store, or browse the menu.';
        $this->sendButtons($s->id, $phone, $body, [
            ['type' => 'reply', 'reply' => ['id' => 'pickup', 'title' => 'Pickup instead']],
            ['type' => 'reply', 'reply' => ['id' => 'menu', 'title' => 'Menu']],
        ]);
    }

    private function createOrder(object $s, string $phone, array &$state): void
    {
        $items = [];
        $subtotal = 0;
        $cartIds = array_keys($state['cart']);
        $rows = DB::table('products')->where('store_id', $s->id)->whereIn('id', $cartIds)->lockForUpdate()->get()->keyBy('id');
        $withVariants = DB::table('products')->where('store_id', $s->id)->whereIn('parent_id', $cartIds)->distinct()->pluck('parent_id')->flip();
        $parentIds = $rows->pluck('parent_id')->filter()->unique();
        $activeParents = $parentIds->isEmpty() ? collect() : DB::table('products')->where('store_id', $s->id)->whereIn('id', $parentIds)->where('active', 1)->pluck('id')->flip();
        foreach ($state['cart'] as $id => $qty) {
            $p = $rows->get($id);
            if (! $p || $p->active != 1 || $qty < 1 || $qty > 10 || ($p->type === 'physical' && $p->stock < $qty) || isset($withVariants[$p->id]) || ($p->parent_id && ! isset($activeParents[$p->parent_id]))) {
                $this->send($s->id, $phone, 'An item is unavailable or has insufficient stock. Send CLEAR and try again.');
                $state['step'] = 'browse';

                return;
            }$items[] = ['id' => $p->id, 'name' => ProductName::for($p), 'type' => $p->type, 'price' => $p->price, 'quantity' => $qty, 'file_path' => $p->file_path];
            $subtotal += $p->price * $qty;
        }
        if (! $items || $subtotal <= 0) {
            $this->send($s->id, $phone, 'Cart is empty.');

            return;
        }
        // Re-check delivery coverage against the store's current settings
        // right before creating anything, so no stock is held, no coupon is
        // consumed and no Paystack charge is prepared for an unserviceable order.
        if ($state['method'] === 'delivery' && Shipping::configured($s)) {
            $deliveryState = Shipping::stateInText((string) ($state['address'] ?? '')) ?? ($state['delivery_state'] ?? null);
            if ($deliveryState === null || ! Shipping::serviceable($s, $deliveryState)) {
                $this->declineDelivery($s, $phone, $state, $deliveryState ?: 'your area');

                return;
            }
            $state['delivery_state'] = $deliveryState;
        }
        $charge = $this->deliveryCharge($s, $state, $phone);
        $total = $subtotal + $charge['rate'];
        $discount = 0;
        $couponCode = null;
        $couponId = null;
        if (! empty($state['coupon'])) {
            $c = Coupon::find($s, $state['coupon']);
            if ($c && Coupon::usable($c) !== null) {
                $c = null;
            }if ($c) {
                $discount = Coupon::discountFor($c, Coupon::eligibleSubtotal($c, $items, $s->id));
                if ($discount > 0) {
                    $couponCode = $c->code;
                    $couponId = $c->id;
                }
            }
        }$total = max(0, $total - $discount);
        // Ad reward balance discounts the delivery charge only. quoteReward
        // holds the prefs lock so the quoted credit cannot be double-spent.
        $rewardCredit = 0;
        if ($state['method'] === 'delivery' && $charge['rate'] > 0) {
            $rewardCredit = Ad::quoteReward($phone, $charge['rate']);
            $total = max(0, $total - $rewardCredit);
        }
        $minAmount = max(0, (int) config('services.paystack.min_amount', 10000));
        if ($total < $minAmount) {
            $this->send($s->id, $phone, 'Minimum order is '.$this->amount($minAmount, $s->currency).' — yours is '.$this->amount($total, $s->currency).'. Add more items or send MENU to browse.');
            $state['step'] = 'browse';

            return;
        }// Claim the coupon only now that the order will be created — earlier
        // exits must not consume a use. The conditional increment re-checks
        // active/expiry/limit atomically so concurrent orders cannot both take
        // the last remaining use.
        if ($couponId !== null) {
            $claimed = DB::table('coupons')->where('id', $couponId)
                ->where('active', 1)
                ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->where(fn ($q) => $q->whereNull('max_uses')->orWhereColumn('used_count', '<', 'max_uses'))
                ->increment('used_count');
            if (! $claimed) {
                // The last use was taken concurrently — proceed at full price.
                $discount = 0;
                $couponCode = null;
                $total = $subtotal + $charge['rate'];
            }
        }foreach ($items as $p) {
            if ($p['type'] === 'physical') {
                DB::table('products')->where('store_id', $s->id)->where('id', $p['id'])->decrement('stock', $p['quantity']);
            }
        }
        // Snapshot the commission rate on the order at creation time: later
        // plan changes never rewrite what was agreed for this order.
        $commissionBps = Billing::onCommission($s) ? Billing::COMMISSION_BPS : 0;
        $commission = Billing::commission($total, $commissionBps);
        $deliveryState = $state['method'] === 'delivery' ? ($state['delivery_state'] ?? Shipping::stateInText((string) ($state['address'] ?? ''))) : null;
        $ref = 'ord'.Str::lower(Str::random(30));
        $orderId = DB::table('store_orders')->insertGetId(['store_id' => $s->id, 'reference' => $ref, 'phone' => $phone, 'email' => $state['email'], 'amount' => $total, 'commission_bps' => $commissionBps, 'commission_amount' => $commission, 'discount' => $discount, 'coupon_code' => $couponCode, 'currency' => $s->currency, 'method' => $state['method'], 'address' => $state['address'] ?? null, 'delivery_state' => $deliveryState, 'shipping_rate' => $state['method'] === 'delivery' ? $charge['rate'] : null, 'shipping_carrier' => $state['method'] === 'delivery' ? ($charge['carrier'] ?? null) : null, 'shipping_quoted' => $state['method'] === 'delivery' ? ($charge['quoted'] ?? null) : null, 'items' => json_encode($items, JSON_THROW_ON_ERROR), 'fulfillment_code' => OrderCode::fresh(), 'created_at' => now(), 'updated_at' => now()]);
        if ($rewardCredit > 0) {
            Ad::redeemReward($phone, $orderId, $rewardCredit);
        }
        // Full fee breakdown before payment: shopper sees items, delivery
        // (with carrier when quoted) and any coupon discount separately.
        $summary = 'Order '.$ref.' — items '.$this->amount($subtotal, $s->currency);
        if ($state['method'] === 'delivery') {
            $summary .= $charge['rate'] > 0
                ? ' + delivery '.$this->amount($charge['rate'], $s->currency).($charge['carrier'] ? ' via '.$charge['carrier'] : '').(! empty($charge['fallback']) ? ' (standard rate — courier quote unavailable)' : '')
                : ' + free delivery';
        }
        if ($discount > 0) {
            $summary .= ' − coupon '.$couponCode.' '.$this->amount($discount, $s->currency);
        }
        if ($rewardCredit > 0) {
            $summary .= ' − ad reward '.$this->amount($rewardCredit, $s->currency);
        }
        $cancelHours = max(1, (int) config('services.worker.cancel_after_hours', 25));
        $summary .= ' = total '.$this->amount($total, $s->currency).'. Preparing secure checkout. Your items are reserved for '.$cancelHours.' hours — unpaid orders auto-cancel and release them.';
        $this->sendButtons($s->id, $phone, $summary, [
            ['type' => 'reply', 'reply' => ['id' => 'status', 'title' => 'Check status']],
            ['type' => 'reply', 'reply' => ['id' => 'orders', 'title' => 'My orders']],
            ['type' => 'reply', 'reply' => ['id' => 'menu', 'title' => 'Menu']],
        ]);
        $state = ['cart' => [], 'step' => 'browse'];
    }

    public function paymentConfirmed(object $s, object $o): void
    {
        $this->send($s->id, $o->phone, $this->receipt($o));
        // A completed paid session converts pending ad rewards into usable
        // shipping credit.
        Ad::creditRewardsForSession($o->phone);
    }

    // Admin resend actions — both go through the outbound queue, so the worker's
    // 24-hour customer-service window still applies.
    public function queueReceipt(object $o): void
    {
        $this->send($o->store_id, $o->phone, $this->receipt($o));
    }

    public function queueLinks(object $o): void
    {
        $lines = $this->downloadLines($o);
        if (! $lines) {
            throw new RuntimeException('This order contains no digital items.');
        }$this->send($o->store_id, $o->phone, "Fresh download links for order {$o->reference}:\n".implode("\n", $lines)."\nLinks expire after 24 hours; each asks for your order email or WhatsApp number before downloading.");
    }
}
