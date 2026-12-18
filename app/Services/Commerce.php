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
        $paths = array_values(array_filter(array_merge([$p->image_path ?? null], json_decode((string) ($p->gallery ?? ''), true) ?: [])));
        if (! $paths && ! empty($p->parent_id)) {
            $par = DB::table('products')->where('id', $p->parent_id)->first(['image_path', 'gallery']);
            if ($par) {
                $paths = array_values(array_filter(array_merge([$par->image_path], json_decode((string) $par->gallery, true) ?: [])));
            }
        }

        return $paths;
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
        return $s->status === 'active' && DB::table('subscriptions')->where('store_id', $s->id)->where('status', 'active')->where('paid_until', '>', now())->exists();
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
        return DB::table('products')->where('store_id', $s->id)->where('active', 1)
            ->where(fn ($q) => $q->where('type', 'digital')->orWhere('stock', '>', 0))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('products as c')->whereColumn('c.parent_id', 'products.id'))
            ->where(fn ($q) => $q->whereNull('parent_id')->orWhereExists(fn ($x) => $x->select(DB::raw(1))->from('products as pp')->whereColumn('pp.id', 'products.parent_id')->where('pp.active', 1)));
    }

    // Catalog pages show three products as photo cards plus one action list.
    // That keeps a full page (<= 3 images + 1 list) inside the default worker
    // message batch so the cards and the list arrive together.
    private const CATALOG_PAGE_SIZE = 3;

    // Catalog-style availability hint shared by photo cards and detail views.
    private function availability(object $p): string
    {
        if ($p->type === 'digital') {
            return 'Digital download';
        }
        if ($p->stock !== null && $p->stock <= 5) {
            return 'Only '.$p->stock.' left';
        }

        return 'In stock';
    }

    // Builds WhatsApp list sections grouped by category. Variants take their
    // parent's category; uncategorised products land in "Other". Titles are
    // numbered to match the photo cards sent just above the list.
    private function productSections(object $s, $products, int $start = 0): array
    {
        $parents = DB::table('products')->whereIn('id', $products->pluck('parent_id')->filter()->unique())->get()->keyBy('id');
        $sections = [];
        $n = $start;
        foreach ($products as $p) {
            $n++;
            $par = $p->parent_id ? $parents->get($p->parent_id) : null;
            $cat = trim((string) ($par ? $par->category : $p->category)) ?: 'Other';
            $name = $par ? $par->name.' — '.$p->name : (string) $p->name;
            $desc = $this->amount($p->price, $s->currency).' · '.$this->availability($p);
            $sections[$cat][] = ['id' => 'view:'.$p->id, 'title' => mb_substr($n.'. '.$name, 0, 24), 'description' => mb_substr($desc, 0, 72)];
        }$out = [];
        foreach ($sections as $cat => $rows) {
            $out[] = ['title' => mb_substr($cat, 0, 24), 'rows' => $rows];
        }

        return $out;
    }

    private function sendList(object $s, string $phone, array $sections, string $body, string $button = 'View catalog'): void
    {
        DB::table('outbound_messages')->insert(['store_id' => $s->id, 'phone' => $phone, 'payload' => json_encode(['type' => 'interactive', 'interactive' => ['type' => 'list', 'body' => ['text' => mb_substr($body, 0, 1024)], 'action' => ['button' => mb_substr($button, 0, 20), 'sections' => $sections]]], JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now()]);
    }

    // One catalog card: the product photo with a caption in the same style as
    // a WhatsApp Business catalog item (name, price, availability, description).
    // Products without a photo are skipped here and still appear in the list.
    private function sendCard(object $s, string $phone, object $p, int $position, int $total): void
    {
        $urls = $this->images($p);
        if (! $urls) {
            return;
        }
        $lines = [
            $position.'/'.$total.' · '.ProductName::for($p),
            $this->amount($p->price, $s->currency).' · '.$this->availability($p),
        ];
        $description = trim((string) preg_replace('/\s+/', ' ', (string) ($p->description ?? '')));
        if ($description !== '') {
            $lines[] = mb_strlen($description) > 280 ? mb_substr($description, 0, 279).'…' : $description;
        }
        $lines[] = 'Tap below to open this product and add it to your cart.';
        $this->sendImage($s->id, $phone, $urls[0], implode("\n", $lines));
    }

    private function menu(object $s, string $phone, int $page): void
    {
        $total = $this->browseable($s)->count();
        if (! $total) {
            $this->send($s->id, $phone, 'No products available.');

            return;
        }
        $pages = (int) ceil($total / self::CATALOG_PAGE_SIZE);
        $page = max(0, min($page, $pages - 1));
        $start = $page * self::CATALOG_PAGE_SIZE;
        $products = $this->browseable($s)->orderByDesc('featured')->orderBy('id')->offset($start)->limit(self::CATALOG_PAGE_SIZE)->get();

        foreach ($products as $i => $p) {
            $this->sendCard($s, $phone, $p, $start + $i + 1, $total);
        }

        $sections = $this->productSections($s, $products, $start);
        $nav = [];
        if ($page > 0) {
            $nav[] = ['id' => 'page:'.($page - 1), 'title' => 'Previous page'];
        }
        if ($page < $pages - 1) {
            $nav[] = ['id' => 'page:'.($page + 1), 'title' => 'Next page'];
        }
        if ($nav) {
            $sections[] = ['title' => 'More', 'rows' => $nav];
        }
        $body = 'Catalog · Page '.($page + 1).' of '.$pages.' — tap a product to see photos, details and Add to cart.';
        $this->sendList($s, $phone, $sections, $body);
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
        }$this->sendList($s, $phone, $sections, $body, 'View results');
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
        $stock = $this->availability($p);
        $lines = [$name];
        if (! empty($p->description)) {
            $lines[] = $p->description;
        }$lines[] = $p->type.' · '.$price.' · '.$stock;
        $detailText = implode("\n", $lines);
        $buttons = [
            ['type' => 'reply', 'reply' => ['id' => 'addv:'.$p->id, 'title' => 'Add to cart']],
            ['type' => 'reply', 'reply' => ['id' => 'back', 'title' => 'Back']],
            ['type' => 'reply', 'reply' => ['id' => 'menu', 'title' => 'Catalog']],
        ];
        $urls = $this->images($p);
        if ($urls) {
            // Photos are the detail card: the first carries the full text, extras
            // follow as a swipeable sequence, then the buttons.
            $this->sendImage($s->id, $phone, $urls[0], $detailText);
            foreach (array_slice($urls, 1) as $u) {
                $this->sendImage($s->id, $phone, $u, $name);
            }$this->sendButtons($s->id, $phone, $name.' — '.$price.' · '.$stock."\nTap Add to cart, Back or Catalog.", $buttons);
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
            } elseif (in_array($cmd, ['menu', 'catalog', 'hi', 'hello', 'start'], true)) {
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
                        ['type' => 'reply', 'reply' => ['id' => 'menu', 'title' => 'Catalog']],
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
                        ['type' => 'reply', 'reply' => ['id' => 'menu', 'title' => 'Catalog']],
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
                    $state['step'] = $physical ? 'method' : 'email';
                    $subtotal = $this->cartSubtotal($s, $state['cart']);
                    $this->send($s->id, $phone, $physical ? 'Reply PICKUP or DELIVERY. Cart: '.$this->amount($subtotal, $s->currency).' + delivery fee '.$this->amount($s->delivery_fee, $s->currency).' if delivered.' : 'Reply with your email for Paystack checkout. Cart total: '.$this->amount($subtotal, $s->currency).'.');
                }
            } elseif ($state['step'] === 'method') {
                if (in_array($cmd, ['pickup', 'delivery'], true)) {
                    $state['method'] = $cmd;
                    $state['step'] = 'email';
                    $total = $this->cartSubtotal($s, $state['cart']) + ($cmd === 'delivery' ? $s->delivery_fee : 0);
                    $this->send($s->id, $phone, 'Reply with your email for Paystack checkout. Total: '.$this->amount($total, $s->currency).'.');
                } else {
                    $this->sendButtons($s->id, $phone, 'How would you like to receive your order?', [
                        ['type' => 'reply', 'reply' => ['id' => 'pickup', 'title' => 'Pickup']],
                        ['type' => 'reply', 'reply' => ['id' => 'delivery', 'title' => 'Delivery']],
                        ['type' => 'reply', 'reply' => ['id' => 'menu', 'title' => 'Back to menu']],
                    ]);
                }
            } elseif ($state['step'] === 'email') {
                if (! filter_var($raw, FILTER_VALIDATE_EMAIL) || strlen($raw) > 190) {
                    $this->send($s->id, $phone, 'Enter a valid email address.');
                } else {
                    $state['email'] = $raw;
                    if ($state['method'] === 'delivery') {
                        $state['step'] = 'address';
                        $this->send($s->id, $phone, 'Reply with your full delivery address.');
                    } else {
                        $this->createOrder($s, $phone, $state);
                    }
                }
            } elseif ($state['step'] === 'address') {
                $words = preg_split('/\s+/', $raw);
                if (mb_strlen($raw) < 8 || mb_strlen($raw) > 400 || count($words) < 2) {
                    $this->send($s->id, $phone, 'Please provide a full delivery address — street, area and city (a few words).');
                } else {
                    $state['address'] = $raw;
                    $this->createOrder($s, $phone, $state);
                }
            } else {
                if (mb_strlen($raw) >= 2) {
                    $term = mb_substr($raw, 0, 60);
                    $state['list_ctx'] = 'search:'.$term;
                    $this->search($s, $phone, $term);
                } else {
                    $this->send($s->id, $phone, 'Send MENU to browse the catalog or type a product name to search. CART to review, CHECKOUT to pay, COUPON CODE for discounts, ORDERS for history, STATUS for your latest order.');
                }
            }
            DB::table('conversations')->updateOrInsert(['store_id' => $s->id, 'phone' => $phone], ['state' => json_encode($state, JSON_THROW_ON_ERROR), 'last_message_at' => now(), 'updated_at' => now(), 'created_at' => $row->created_at ?? now()]);
        });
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
        }$total = $subtotal + ($state['method'] === 'delivery' ? $s->delivery_fee : 0);
        $discount = 0;
        $couponCode = null;
        if (! empty($state['coupon'])) {
            $c = Coupon::find($s, $state['coupon']);
            if ($c && ! Coupon::usable($c)) {
                $c = null;
            }if ($c) {
                $discount = Coupon::discountFor($c, $subtotal);
                if ($discount > 0) {
                    $couponCode = $c->code;
                    DB::table('coupons')->where('id', $c->id)->increment('used_count');
                }
            }
        }$total = max(0, $total - $discount);
        $minAmount = max(0, (int) config('services.paystack.min_amount', 10000));
        if ($total < $minAmount) {
            $this->send($s->id, $phone, 'Minimum order is '.$this->amount($minAmount, $s->currency).' — yours is '.$this->amount($total, $s->currency).'. Add more items or send MENU to browse.');
            $state['step'] = 'browse';

            return;
        }foreach ($items as $p) {
            if ($p['type'] === 'physical') {
                DB::table('products')->where('store_id', $s->id)->where('id', $p['id'])->decrement('stock', $p['quantity']);
            }
        }$ref = 'ord'.Str::lower(Str::random(30));
        DB::table('store_orders')->insert(['store_id' => $s->id, 'reference' => $ref, 'phone' => $phone, 'email' => $state['email'], 'amount' => $total, 'discount' => $discount, 'coupon_code' => $couponCode, 'currency' => $s->currency, 'method' => $state['method'], 'address' => $state['address'] ?? null, 'items' => json_encode($items, JSON_THROW_ON_ERROR), 'fulfillment_code' => OrderCode::fresh(), 'created_at' => now(), 'updated_at' => now()]);
        $this->sendButtons($s->id, $phone, 'Order '.$ref.' total '.$this->amount($total, $s->currency).($discount > 0 ? ' (coupon '.$couponCode.' saved '.$this->amount($discount, $s->currency).')' : '').'. Preparing secure checkout.', [
            ['type' => 'reply', 'reply' => ['id' => 'status', 'title' => 'Check status']],
            ['type' => 'reply', 'reply' => ['id' => 'orders', 'title' => 'My orders']],
            ['type' => 'reply', 'reply' => ['id' => 'menu', 'title' => 'Catalog']],
        ]);
        $state = ['cart' => [], 'step' => 'browse'];
    }

    public function paymentConfirmed(object $s, object $o): void
    {
        $this->send($s->id, $o->phone, $this->receipt($o));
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
