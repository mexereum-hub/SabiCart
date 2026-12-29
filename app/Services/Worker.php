<?php

namespace App\Services;

use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

class Worker
{
    public function run(?int $webhookBatch = null, ?int $checkoutBatch = null, ?int $messageBatch = null, ?int $cancellationBatch = null): void
    {
        $webhookBatch ??= max(1, min(100, (int) config('services.worker.webhook_batch', 2)));
        $checkoutBatch ??= max(1, min(100, (int) config('services.worker.checkout_batch', 2)));
        $messageBatch ??= max(1, min(100, (int) config('services.worker.message_batch', 4)));
        $cancellationBatch ??= max(1, min(100, (int) config('services.worker.cancellation_batch', 5)));
        $cancelAfterHours = max(1, (int) config('services.worker.cancel_after_hours', 25));
        $stats = ['webhooks_done' => 0, 'checkouts_initialized' => 0, 'messages_sent' => 0, 'messages_expired' => 0, 'orders_cancelled' => 0];
        // Retire ad campaigns whose paid window has elapsed.
        Ad::expireStale();
        // Reconcile open provider-side subscription cancellations (merchant
        // cancel timeouts, admin force-cancels) against Paystack's truth.
        foreach (DB::table('subscriptions')->whereIn('provider_cancel_state', ['pending', 'unknown', 'failed'])->orderBy('id')->limit(10)->get() as $sub) {
            try {
                ProviderSubscription::syncCancel($sub);
            } catch (\Throwable $e) {
                logger()->warning('subscription_cancel_sync_failed', ['subscription_id' => $sub->id, 'error' => get_class($e)]);
            }
        }
        foreach (DB::table('webhook_events')->where('status', 'pending')->orderBy('id')->limit($webhookBatch)->get() as $event) {
            try {
                $this->event($event);
                DB::table('webhook_events')->where('id', $event->id)->update(['status' => 'done', 'updated_at' => now()]);
                $stats['webhooks_done']++;
            } catch (\Throwable $e) {
                $attempts = $event->attempts + 1;
                DB::table('webhook_events')->where('id', $event->id)->update(['attempts' => $attempts, 'status' => $attempts >= 10 ? 'failed' : 'pending', 'last_error' => mb_substr(get_class($e).': '.$e->getMessage(), 0, 500), 'updated_at' => now()]);
            }
        }
        foreach (DB::table('store_orders')->where('payment_status', 'pending')->whereNull('checkout_url')->where('checkout_attempts', '<', 5)->where(fn ($q) => $q->whereNull('checkout_last_attempt')->orWhere('checkout_last_attempt', '<', now()->subMinutes(1)))->orderBy('id')->limit($checkoutBatch)->get() as $order) {
            try {
                // Safety net: never create a payment link for a delivery order
                // outside the merchant's current delivery coverage. Cancel it
                // safely (release stock/coupon) before any money is requested.
                $store = DB::table('stores')->where('id', $order->store_id)->first();
                if ($store && $order->method === 'delivery' && Shipping::configured($store) && ! Shipping::serviceable($store, $order->delivery_state ?? null)) {
                    if (OrderCancel::pending($order, null, 'delivery state not serviceable') !== null) {
                        DB::table('outbound_messages')->insert(['store_id' => $order->store_id, 'phone' => $order->phone, 'payload' => json_encode(['type' => 'text', 'text' => ['body' => 'Order '.$order->reference.' was cancelled because delivery is not available to '.($order->delivery_state ?: 'your state').'. No payment was taken. Send MENU to reorder for pickup or contact the store.']], JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now()]);
                    }

                    continue;
                }
                $key = Paystack::key(config('services.paystack.platform_key'));
                DB::table('store_orders')->where('id', $order->id)->update(['checkout_attempts' => $order->checkout_attempts + 1, 'checkout_last_attempt' => now(), 'updated_at' => now()]);
                $data = Paystack::request($key, 'POST', '/transaction/initialize', ['email' => $order->email, 'amount' => $order->amount, 'currency' => $order->currency, 'reference' => $order->reference, 'callback_url' => url('/checkout/return')]);
                $url = Paystack::checkoutUrl($data, $order->reference);
                DB::transaction(function () use ($order, $url, &$stats) {
                    $updated = DB::table('store_orders')->where('id', $order->id)->whereNull('checkout_url')->where('payment_status', 'pending')->update(['checkout_url' => $url, 'checkout_last_error' => null, 'updated_at' => now()]);
                    if ($updated) {
                        $stats['checkouts_initialized']++;
                        DB::table('outbound_messages')->insert(['store_id' => $order->store_id, 'phone' => $order->phone, 'payload' => json_encode(['type' => 'interactive', 'interactive' => ['type' => 'button', 'body' => ['text' => 'Pay via Paystack: '.$url."\nOrder ".$order->reference.'. Payment must be verified before fulfillment.'], 'action' => ['buttons' => [['type' => 'reply', 'reply' => ['id' => 'status', 'title' => 'Check status']]]]]], JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now()]);
                    }
                });
            } catch (\Throwable $e) {
                $detail = $e instanceof RequestException && $e->response ? $e->response->status().' '.mb_substr((string) $e->response->body(), 0, 300) : mb_substr($e->getMessage(), 0, 300);
                logger()->warning('checkout_initialization_failed', ['reference' => $order->reference, 'error' => get_class($e), 'detail' => $detail]);
                // Persist the reason so the merchant sees why checkout never
                // opened once the attempt budget is exhausted, and admins can
                // decide whether a retry is worthwhile.
                DB::table('store_orders')->where('id', $order->id)->where('payment_status', 'pending')->whereNull('checkout_url')
                    ->update(['checkout_last_error' => mb_substr($detail, 0, 300), 'updated_at' => now()]);
            }
        }
        // Auto-cancel unpaid pending orders older than the threshold so stock
        // is released and shoppers are not left waiting indefinitely. Orders
        // that were sent a checkout link are verified with Paystack first — a
        // payment may have completed while its webhook is still in flight.
        foreach (DB::table('store_orders')->where('payment_status', 'pending')->where('created_at', '<', now()->subHours($cancelAfterHours))->orderBy('id')->limit($cancellationBatch)->get() as $order) {
            try {
                if ($order->checkout_url) {
                    $key = Paystack::key(config('services.paystack.platform_key'));
                    $tx = Paystack::request($key, 'GET', '/transaction/verify/'.rawurlencode($order->reference));
                    if (($tx['status'] ?? '') === 'success') {
                        $this->confirmOrder($order, $tx);

                        continue;
                    }
                }
                if (OrderCancel::pending($order, null, 'auto-cancel: unpaid after '.$cancelAfterHours.'h') !== null) {
                    DB::table('outbound_messages')->insert(['store_id' => $order->store_id, 'phone' => $order->phone, 'payload' => json_encode(['type' => 'text', 'text' => ['body' => 'Order '.$order->reference.' was auto-cancelled because payment was not completed within '.$cancelAfterHours.' hours. If you already paid, your payment will be refunded — send MENU to start a new order.']], JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now()]);
                    $stats['orders_cancelled']++;
                }
            } catch (\Throwable $e) {
                logger()->warning('order_auto_cancel_failed', ['reference' => $order->reference, 'error' => get_class($e), 'detail' => mb_substr($e->getMessage(), 0, 300)]);
            }
        }
        foreach (DB::table('outbound_messages')->where('status', 'pending')->orderBy('id')->limit($messageBatch)->get() as $msg) {
            $s = DB::table('stores')->where('id', $msg->store_id)->first();
            $conv = DB::table('conversations')->where('store_id', $msg->store_id)->where('phone', $msg->phone)->first();
            if (! $conv || Carbon::parse($conv->last_message_at)->lt(now()->subHours(23))) {
                DB::table('outbound_messages')->where('id', $msg->id)->update(['status' => 'expired', 'updated_at' => now()]);
                $stats['messages_expired']++;

                continue;
            }try {
                if (! $s || ! $s->whatsapp_token || ! preg_match('/^\d+$/', (string) $s->phone_number_id)) {
                    throw new RuntimeException('WhatsApp connection missing');
                }$version = config('services.meta.version');
                if (! preg_match('/^v\d+\.\d+$/', $version)) {
                    throw new RuntimeException('Invalid API version');
                }$payload = json_decode($msg->payload, true, flags: JSON_THROW_ON_ERROR);
                Http::withToken(Crypt::decryptString($s->whatsapp_token))->timeout(12)->post('https://graph.facebook.com/'.$version.'/'.$s->phone_number_id.'/messages', array_merge(['messaging_product' => 'whatsapp', 'recipient_type' => 'individual', 'to' => $msg->phone], $payload))->throw();
                DB::table('outbound_messages')->where('id', $msg->id)->update(['status' => 'sent', 'updated_at' => now()]);
                $stats['messages_sent']++;
            } catch (\Throwable $e) {
                $n = $msg->attempts + 1;
                DB::table('outbound_messages')->where('id', $msg->id)->update(['attempts' => $n, 'status' => $n >= 10 ? 'failed' : 'pending', 'updated_at' => now()]);
            }
        }
        DB::table('subscriptions')->where('status', 'active')->where('cancel_at_period_end', 1)->where('paid_until', '<=', now())->update(['status' => 'cancelled', 'updated_at' => now()]);
        DB::table('subscriptions')->where('status', 'active')->where('paid_until', '<=', now())->update(['status' => 'past_due', 'updated_at' => now()]);
        DB::table('stores')->where('status', 'pending')->where(function ($q) {
            $q->whereIn('id', DB::table('subscriptions')->where('status', 'active')->where('paid_until', '>', now())->select('store_id'))
                ->orWhere(fn ($x) => $x->where('billing_model', 'commission')->whereNotNull('commission_agreed_at'));
        })->update(['status' => 'active', 'updated_at' => now()]);
        $stats['backlog'] = [
            'webhooks' => DB::table('webhook_events')->where('status', 'pending')->count(),
            'checkouts' => DB::table('store_orders')->where('payment_status', 'pending')->whereNull('checkout_url')->where('checkout_attempts', '<', 5)->count(),
            'messages' => DB::table('outbound_messages')->where('status', 'pending')->count(),
            'pending_orders' => DB::table('store_orders')->where('payment_status', 'pending')->count(),
        ];
        Cache::put('worker:last_stats', json_encode($stats + ['at' => now()->toIso8601String()], JSON_THROW_ON_ERROR));
    }

    // Keep draining until the queues are empty or the time budget is spent.
    // Used by the inline webhook fast-path so a burst of shoppers is cleared in
    // seconds-to-a-minute instead of trickling out at the cron's 2-events/min.
    public function runBurst(float $budgetSeconds = 20): void
    {
        $deadline = microtime(true) + $budgetSeconds;
        do {
            $this->run(10, 2, 10);
        } while (microtime(true) < $deadline && $this->hasPendingWork());
    }

    public function hasPendingWork(): bool
    {
        return DB::table('webhook_events')->where('status', 'pending')->exists()
            || DB::table('outbound_messages')->where('status', 'pending')->exists()
            || DB::table('store_orders')->where('payment_status', 'pending')->whereNull('checkout_url')->where('checkout_attempts', '<', 5)->exists();
    }

    public function event(object $event): void
    {
        $body = json_decode($event->payload, true, flags: JSON_THROW_ON_ERROR);
        if ($event->kind === 'meta') {
            if (($body['object'] ?? null) !== 'whatsapp_business_account') {
                return;
            }foreach ($body['entry'] ?? [] as $entry) {
                foreach ($entry['changes'] ?? [] as $change) {
                    $v = $change['value'] ?? [];
                    $s = DB::table('stores')->where('phone_number_id', $v['metadata']['phone_number_id'] ?? '')->first();
                    if (! $s) {
                        continue;
                    }foreach ($v['messages'] ?? [] as $m) {
                        (new Commerce)->message($s, $m);
                    }
                }
            }

            return;
        }if ($event->kind === 'platform') {
            $this->platformEvent($body);
        }
    }

    private function checkPayment(array $tx, string $ref, int $amount, string $currency): void
    {
        if (($tx['reference'] ?? '') !== $ref || ($tx['status'] ?? '') !== 'success' || ($tx['domain'] ?? '') !== 'live' || (int) ($tx['requested_amount'] ?? $tx['amount'] ?? -1) !== $amount || ($tx['currency'] ?? '') !== $currency) {
            throw new RuntimeException('Payment verification mismatch');
        }
    }

    public function confirmOrder(object $order, array $tx): void
    {
        $this->checkPayment($tx, $order->reference, $order->amount, $order->currency);
        $store = DB::table('stores')->where('id', $order->store_id)->first();
        DB::transaction(function () use ($order, $store) {
            $current = DB::table('store_orders')->where('id', $order->id)->lockForUpdate()->first();
            if (! $current) {
                return;
            }if (OrderTransitions::allowed($current->payment_status, 'refund_due')) {
                // The charge verified but the order was already cancelled
                // (expiry or manual). Surface it for a refund/fulfillment
                // decision instead of silently dropping a real payment.
                DB::table('store_orders')->where('id', $current->id)->update(['payment_status' => 'refund_due', 'updated_at' => now()]);
                DB::table('audit_logs')->insert(['actor_id' => null, 'store_id' => $current->store_id, 'action' => 'order.late_payment', 'target' => (string) $current->id.': '.$current->reference, 'created_at' => now(), 'updated_at' => now()]);
                DB::table('outbound_messages')->insert(['store_id' => $current->store_id, 'phone' => $current->phone, 'payload' => json_encode(['type' => 'text', 'text' => ['body' => 'Payment for order '.$current->reference.' was received after the order was cancelled. The store will contact you to arrange a refund or fulfillment.']], JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now()]);

                return;
            }if (! OrderTransitions::allowed($current->payment_status, 'paid')) {
                return;
            }DB::table('store_orders')->where('id', $order->id)->update(['payment_status' => 'paid', 'paid_at' => now(), 'updated_at' => now()]);
            $current->payment_status = 'paid';
            $current->fulfillment_code = OrderCode::issue($current);
            (new Commerce)->paymentConfirmed($store, $current);
        });
    }

    // Re-verify a single order against Paystack and return the fresh row. Shared by the
    // post-payment return page and the public tracking page; a failed lookup never throws.
    public function refreshOrder(object $order): object
    {
        $status = $order->payment_status ?? '';
        // Pending orders are verified on every view. Recently cancelled ones
        // are too — a late payment flips them to refund_due so the customer
        // sees the exception state instead of a plain cancellation.
        $checkable = $status === 'pending'
            || ($status === 'cancelled' && ! empty($order->updated_at) && strtotime((string) $order->updated_at) > time() - 7 * 86400);
        if ($checkable) {
            try {
                $key = Paystack::key(config('services.paystack.platform_key'));
                $tx = Paystack::request($key, 'GET', '/transaction/verify/'.rawurlencode($order->reference));
                if (($tx['status'] ?? '') === 'success') {
                    $this->confirmOrder($order, $tx);
                }
            } catch (\Throwable $e) {
                logger()->info('order_verify_failed', ['reference' => $order->reference, 'error' => get_class($e), 'detail' => mb_substr($e->getMessage(), 0, 200)]);
            }
        }

        return DB::table('store_orders')->where('id', $order->id)->first() ?? $order;
    }

    public function reconcilePendingOrders(int $limit = 100, ?int $storeId = null, bool $dryRun = false): array
    {
        $key = Paystack::key(config('services.paystack.platform_key'));
        $q = DB::table('store_orders')->where('payment_status', 'pending')
            // Fair ordering: never-verified orders first, then the one checked
            // longest ago — sustained traffic can't starve older payments.
            ->where(fn ($w) => $w->whereNull('last_verify_at')->orWhere('last_verify_at', '<', now()->subMinutes(2)))
            ->orderBy('last_verify_at')->orderBy('id');
        if ($storeId !== null) {
            $q->where('store_id', $storeId);
        }$orders = $q->limit(max(1, min(1000, $limit)))->get();
        $r = ['checked' => 0, 'paid' => 0, 'pending' => 0, 'failed' => 0, 'errors' => []];
        $stamp = function (object $order, string $status) {
            DB::table('store_orders')->where('id', $order->id)->where('payment_status', 'pending')
                ->update(['last_verify_at' => now(), 'last_verify_status' => $status, 'updated_at' => now()]);
        };
        foreach ($orders as $order) {
            $r['checked']++;
            try {
                $tx = Paystack::request($key, 'GET', '/transaction/verify/'.rawurlencode($order->reference));
                if (($tx['status'] ?? '') !== 'success') {
                    $r['pending']++;
                    $stamp($order, 'pending');

                    continue;
                }if ($dryRun) {
                    $this->checkPayment($tx, $order->reference, $order->amount, $order->currency);
                    $r['paid']++;
                    $stamp($order, 'paid');

                    continue;
                }$this->confirmOrder($order, $tx);
                $r['paid']++;
                $stamp($order, 'paid');
            } catch (RequestException $e) {
                if ($e->response->status() === 404) {
                    $r['pending']++;
                    $stamp($order, 'uninitialized');

                    continue;
                }$r['failed']++;
                $stamp($order, 'error');
                $r['errors'][] = $order->reference.': '.mb_substr($e->getMessage(), 0, 300);
            } catch (\Throwable $e) {
                $r['failed']++;
                $stamp($order, 'error');
                $r['errors'][] = $order->reference.': '.mb_substr($e->getMessage(), 0, 300);
            }
        }

        return $r;
    }

    private function platformEvent(array $body): void
    {
        $event = $body['event'] ?? '';
        $data = $body['data'] ?? [];
        $key = Paystack::key(config('services.paystack.platform_key'));
        if ($event === 'charge.success') {
            $ref = $data['reference'] ?? '';
            if (! $ref) {
                return;
            }$attempt = DB::table('billing_attempts')->where('reference', $ref)->first();
            $order = $attempt ? null : DB::table('store_orders')->where('reference', $ref)->first();
            $ad = ($attempt || $order) ? null : DB::table('ads')->where('payment_reference', $ref)->first();
            $tx = Paystack::request($key, 'GET', '/transaction/verify/'.rawurlencode($ref));
            $customer = $tx['customer']['customer_code'] ?? '';
            if ($order) {
                $this->confirmOrder($order, $tx);

                return;
            }if ($ad) {
                $this->checkPayment($tx, $ref, (int) $ad->fee_kobo, 'NGN');
                DB::transaction(function () use ($ad) {
                    $current = DB::table('ads')->where('id', $ad->id)->lockForUpdate()->first();
                    if (! $current || $current->payment_status === 'paid') {
                        return;
                    }DB::table('ads')->where('id', $ad->id)->update(['payment_status' => 'paid', 'paid_at' => now(), 'updated_at' => now()]);
                });

                return;
            }if (! $customer) {
                throw new RuntimeException('Verified customer code missing');
            }if ($attempt) {
                $plan = DB::table('plans')->where('id', $attempt->plan_id)->first();
                $this->checkPayment($tx, $ref, $attempt->amount, $attempt->currency);
                if (strtolower($tx['customer']['email'] ?? '') !== strtolower($attempt->email)) {
                    throw new RuntimeException('Subscription email mismatch');
                }$storeId = $attempt->store_id;
            } else {
                $planCode = $tx['plan_object']['plan_code'] ?? $tx['plan']['plan_code'] ?? null;
                if (! $planCode) {
                    throw new RuntimeException('Cannot associate renewal with verified plan');
                }$sub = DB::table('subscriptions')->join('plans', 'plans.id', '=', 'subscriptions.plan_id')->where('subscriptions.provider_customer', $customer)->where('plans.paystack_plan', $planCode)->select('subscriptions.*', 'plans.amount', 'plans.currency')->first();
                if (! $sub) {
                    throw new RuntimeException('Unknown renewal');
                }$this->checkPayment($tx, $ref, $sub->amount, $sub->currency);
                $storeId = $sub->store_id;
                $plan = DB::table('plans')->where('id', $sub->plan_id)->first();
            }
            $welcome = DB::transaction(function () use ($ref, $storeId, $plan, $customer, $attempt) {
                if (DB::table('provider_charges')->where('scope', 'platform')->where('reference', $ref)->exists()) {
                    return false;
                }DB::table('provider_charges')->insert(['store_id' => $storeId, 'scope' => 'platform', 'reference' => $ref, 'created_at' => now(), 'updated_at' => now()]);
                $pending = DB::table('stores')->where('id', $storeId)->value('status') === 'pending';
                if ($pending) {
                    DB::table('stores')->where('id', $storeId)->where('status', 'pending')->update(['status' => 'active', 'updated_at' => now()]);
                }
                // A verified plan payment puts the store on the subscription
                // billing model (switching over from 3% commission if needed).
                DB::table('stores')->where('id', $storeId)->update(['billing_model' => 'subscription', 'updated_at' => now()]);
                $existing = DB::table('subscriptions')->where('store_id', $storeId)->lockForUpdate()->first();
                $base = $existing && $existing->paid_until && Carbon::parse($existing->paid_until)->gt(now()) ? Carbon::parse($existing->paid_until) : now();
                DB::table('subscriptions')->updateOrInsert(['store_id' => $storeId], ['plan_id' => $plan->id, 'status' => 'active', 'cancel_at_period_end' => 0, 'provider_customer' => $customer, 'paid_until' => $base->copy()->addMonthsNoOverflow((int) ($plan->duration_months ?: 1)), 'updated_at' => now(), 'created_at' => $existing->created_at ?? now()]);
                if ($attempt) {
                    DB::table('billing_attempts')->where('id', $attempt->id)->update(['status' => 'paid', 'updated_at' => now()]);
                }

                return $pending ? 'welcome' : 'receipt';
            });
            if ($receiptKind = $welcome) {
                $owner = DB::table('users')->where('store_id', $storeId)->where('role', 'merchant')->orderBy('id')->first();
                $store = DB::table('stores')->where('id', $storeId)->first();
                if ($owner && $store) {
                    $until = DB::table('subscriptions')->where('store_id', $storeId)->value('paid_until');
                    $receipt = "\n\nAmount: ".Money::format((int) $plan->amount, $plan->currency)."\nReference: $ref";
                    if ($receiptKind === 'welcome') {
                        $body = "Hello {$owner->name},\n\nWelcome to SabiCart! Your store {$store->name} is now active on the {$plan->name} plan".($until ? ' and paid through '.Carbon::parse($until)->toFormattedDateString() : '').$receipt."\n\nYou can now add products and start selling on WhatsApp:\n".url('/merchant')."\n\n— SabiCart";
                        $subject = 'Welcome to SabiCart: '.$store->name.' is live';
                        $tag = 'welcome_email_failed';
                    } else {
                        $body = "Hello {$owner->name},\n\nYour SabiCart subscription payment for {$store->name} on the {$plan->name} plan was verified".($until ? ' — paid through '.Carbon::parse($until)->toFormattedDateString() : '').$receipt."\n\nManage your subscription at:\n".url('/merchant/subscription')."\n\n— SabiCart";
                        $subject = 'Subscription payment received: '.$store->name;
                        $tag = 'subscription_receipt_failed';
                    }try {
                        Mail::raw($body, fn ($m) => $m->to($owner->email)->subject($subject));
                    } catch (\Throwable $e) {
                        Log::warning($tag, ['store_id' => $storeId, 'error' => get_class($e)]);
                    }
                }
            }

            return;
        }
        if (in_array($event, ['charge.dispute.create', 'charge.dispute.remedied', 'charge.dispute.resolve'], true)) {
            $this->disputeEvent($event, $data, $key);

            return;
        }
        if (in_array($event, ['refund.processed', 'refund.failed', 'refund.pending', 'refund.processing'], true)) {
            $this->refundEvent($event, $data, $key);

            return;
        }
        if (in_array($event, ['subscription.create', 'invoice.payment_failed', 'subscription.disable', 'subscription.not_renew'], true)) {
            $code = $data['subscription_code'] ?? $data['subscription']['subscription_code'] ?? null;
            if (! $code) {
                return;
            }$verified = Paystack::request($key, 'GET', '/subscription/'.rawurlencode($code));
            $customer = $verified['customer']['customer_code'] ?? null;
            $planCode = $verified['plan']['plan_code'] ?? null;
            $sub = DB::table('subscriptions')->join('plans', 'plans.id', '=', 'subscriptions.plan_id')->where('subscriptions.provider_customer', $customer)->where('plans.paystack_plan', $planCode)->select('subscriptions.*')->first();
            if (! $sub) {
                throw new RuntimeException('Subscription association unavailable');
            }if (($verified['domain'] ?? '') !== 'live') {
                throw new RuntimeException('Subscription is not live mode');
            }if ($event === 'subscription.create') {
                DB::table('subscriptions')->where('id', $sub->id)->update(['provider_subscription' => $code, 'updated_at' => now()]);
            } elseif ($event === 'invoice.payment_failed') {
                DB::table('subscriptions')->where('id', $sub->id)->update(['status' => 'past_due', 'updated_at' => now()]);
            } elseif (in_array($verified['status'] ?? '', ['cancelled', 'non-renewing', 'complete'], true)) {
                if ($sub->paid_until && strtotime($sub->paid_until) > time()) {
                    DB::table('subscriptions')->where('id', $sub->id)->update(['cancel_at_period_end' => 1, 'updated_at' => now()]);
                } else {
                    DB::table('subscriptions')->where('id', $sub->id)->update(['status' => 'cancelled', 'cancel_at_period_end' => 0, 'updated_at' => now()]);
                }
            }
        }
    }

    private function audit(?int $storeId, string $action, string $target): void
    {
        DB::table('audit_logs')->insert(['actor_id' => null, 'store_id' => $storeId, 'action' => $action, 'target' => $target, 'created_at' => now(), 'updated_at' => now()]);
    }

    // Chargebacks: freeze the order while a dispute is open, restore it if the
    // merchant wins (remedied), mark it refunded when the merchant accepts.
    private function disputeEvent(string $event, array $data, string $key): void
    {
        $id = $data['id'] ?? null;
        if (! $id) {
            throw new RuntimeException('Dispute event missing id');
        }
        $res = Paystack::request($key, 'GET', '/dispute/'.rawurlencode((string) $id));
        $d = $res['data'] ?? $res;
        if (($d['domain'] ?? '') !== 'live') {
            throw new RuntimeException('Dispute is not live mode');
        }
        $ref = $d['transaction_reference'] ?? ($d['transaction']['reference'] ?? null);
        if (! $ref) {
            return;
        }
        $order = DB::table('store_orders')->where('reference', $ref)->first();
        $this->audit($order->store_id ?? null, 'payment.dispute', $ref.':'.$event.':'.($d['status'] ?? '?').':'.($d['resolution'] ?? '-'));
        if (! $order) {
            return;
        }
        $next = null;
        $status = $order->payment_status;
        if ($event === 'charge.dispute.create' && OrderTransitions::allowed($status, 'disputed')) {
            $next = 'disputed';
        } elseif ($event === 'charge.dispute.remedied' && $status === 'disputed' && OrderTransitions::allowed($status, 'paid')) {
            $next = 'paid';
        } elseif ($event === 'charge.dispute.resolve' && ($d['resolution'] ?? null) === 'merchant-accepted') {
            // Central refund transition: releases coupon usage and ad-reward
            // credit, and refuses states that cannot be refunded.
            if (OrderTransitions::refund($order, null, 'dispute')) {
                $this->audit($order->store_id, 'order.payment_refunded', (string) $order->id);
            }

            return;
        }
        if ($next !== null && $next !== $status) {
            DB::table('store_orders')->where('id', $order->id)->update(['payment_status' => $next, 'updated_at' => now()]);
            $this->audit($order->store_id, 'order.payment_'.$next, (string) $order->id);
        }
    }

    // Refunds: only refund.processed changes state, and only for a fully
    // refunded order in a refundable state (paid/disputed/refund_due). Partial
    // refunds and in-flight statuses are audit-logged for
    // manual reconciliation. Non-order references (subscription charges) are
    // audit-logged and left for manual handling.
    private function refundEvent(string $event, array $data, string $key): void
    {
        if ($event !== 'refund.processed') {
            $this->audit(null, 'payment.'.$event, (string) ($data['id'] ?? $data['transaction_reference'] ?? 'unknown'));

            return;
        }
        $id = $data['id'] ?? null;
        if (! $id) {
            throw new RuntimeException('Refund event missing id');
        }
        $res = Paystack::request($key, 'GET', '/refund/'.rawurlencode((string) $id));
        $d = $res['data'] ?? $res;
        if (($d['domain'] ?? 'live') !== 'live') {
            throw new RuntimeException('Refund is not live mode');
        }
        $ref = $d['transaction_reference'] ?? null;
        if (! $ref) {
            $t = $d['transaction'] ?? null;
            $ref = is_array($t) ? ($t['reference'] ?? null) : $t;
        }
        if (! $ref || ! is_string($ref)) {
            return;
        }
        $order = DB::table('store_orders')->where('reference', $ref)->first();
        $this->audit($order->store_id ?? null, 'payment.refund_processed', $ref.':'.($d['status'] ?? '?'));
        if (! $order || ! OrderTransitions::refundable($order->payment_status)) {
            return;
        }
        $full = ($d['fully_refunded'] ?? false) || ! isset($d['amount']) || (int) $d['amount'] >= (int) $order->amount;
        if (! $full) {
            $this->audit($order->store_id, 'order.partial_refund', (string) $order->id);

            return;
        }
        // Central refund transition — also releases coupon usage and any
        // ad-reward shipping credit, matching the admin "mark refunded" path.
        if (OrderTransitions::refund($order, null, 'provider')) {
            $this->audit($order->store_id, 'order.payment_refunded', (string) $order->id);
        }
    }
}
