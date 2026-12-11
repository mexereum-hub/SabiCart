<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Worker;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class WebhookAndBillingTest extends TestCase
{
    // ---------- webhook transport security ----------

    public function test_meta_webhook_rejects_missing_or_bad_signature(): void
    {
        $raw = json_encode(['object' => 'whatsapp_business_account']);
        $this->call('POST', '/webhooks/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json'], $raw)
            ->assertForbidden();
        $this->call('POST', '/webhooks/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256=deadbeef',
        ], $raw)->assertForbidden();
        $this->assertSame(0, DB::table('webhook_events')->count());
    }

    public function test_meta_verify_handshake(): void
    {
        $this->get('/webhooks/whatsapp?hub_mode=subscribe&hub_verify_token=test-verify-token&hub_challenge=challenge123')
            ->assertOk()->assertSee('challenge123', false);
        $this->get('/webhooks/whatsapp?hub_mode=subscribe&hub_verify_token=wrong&hub_challenge=x')->assertForbidden();
    }

    public function test_platform_webhook_rejects_bad_signature(): void
    {
        $this->call('POST', '/webhooks/platform', [], [], [], ['CONTENT_TYPE' => 'application/json'], '{}')
            ->assertForbidden();
        $this->assertSame(0, DB::table('webhook_events')->count());
    }

    public function test_identical_webhook_payload_is_deduped(): void
    {
        $t = $this->makeTenant();
        $value = $this->metaValue([$this->textMessage('2348011111111', 'wamid.dup', 'MENU')], $t['store']);
        $this->postMetaWebhook($value)->assertOk();
        $this->postMetaWebhook($value)->assertOk(); // exact replay
        $this->assertSame(1, DB::table('webhook_events')->where('kind', 'meta')->count());
    }

    // ---------- WhatsApp commerce ----------

    public function test_menu_message_gets_reply_and_is_idempotent(): void
    {
        $t = $this->makeTenant();
        $this->makeProduct($t['store'], ['name' => 'Mug', 'stock' => 5]);
        $this->fakeProviders();

        $this->postMetaWebhook($this->metaValue([$this->textMessage('2348012345678', 'wamid.menu1', 'MENU')], $t['store']))->assertOk();
        (new Worker)->run();

        $this->assertSame(1, DB::table('message_receipts')->where('message_id', 'wamid.menu1')->count());
        $this->assertSame(1, DB::table('outbound_messages')->where('store_id', $t['store'])->count());
        $this->assertSame('sent', DB::table('outbound_messages')->value('status'));
        $this->assertNotNull(DB::table('conversations')->where('store_id', $t['store'])->where('phone', '2348012345678')->first());
    }

    public function test_same_whatsapp_message_id_is_processed_once(): void
    {
        $t = $this->makeTenant();
        $this->makeProduct($t['store']);
        $this->fakeProviders();

        // Two distinct webhook envelopes carrying the SAME WhatsApp message id.
        $msg = $this->textMessage('2348012345678', 'wamid.dup-msg', 'MENU');
        $value1 = $this->metaValue([$msg], $t['store']);
        $value2 = $this->metaValue([array_merge($msg, ['timestamp' => (string) (time() + 1)])], $t['store']);
        $this->postMetaWebhook($value1)->assertOk();
        $this->postMetaWebhook($value2)->assertOk();
        $this->assertSame(2, DB::table('webhook_events')->count());

        (new Worker)->run();
        $this->assertSame(1, DB::table('outbound_messages')->count());
    }

    public function test_cart_state_persists_between_messages(): void
    {
        $t = $this->makeTenant();
        $pid = $this->makeProduct($t['store'], ['name' => 'Notebook']);
        $this->fakeProviders();

        $this->postMetaWebhook($this->metaValue([$this->textMessage('2348012345678', 'wamid.add', 'add:'.$pid)], $t['store']))->assertOk();
        (new Worker)->run();

        $state = json_decode(DB::table('conversations')->where('store_id', $t['store'])->value('state'), true);
        $this->assertSame(1, $state['cart'][$pid] ?? null);
    }

    public function test_suspended_store_replies_unavailable(): void
    {
        $t = $this->makeTenant(['status' => 'suspended']);
        $this->fakeProviders();

        $this->postMetaWebhook($this->metaValue([$this->textMessage('2348012345678', 'wamid.susp', 'MENU')], $t['store']))->assertOk();
        (new Worker)->run();

        $payload = DB::table('outbound_messages')->value('payload');
        $this->assertStringContainsString('unavailable', $payload);
    }

    // ---------- customer order payments ----------

    private function pendingOrder(int $storeId, array $overrides = []): int
    {
        return $this->makeOrder($storeId, $overrides + [
            'payment_status' => 'pending',
            'checkout_url' => 'https://checkout.paystack.com/pay/x',
        ]);
    }

    public function test_verified_payment_marks_order_paid_once(): void
    {
        $t = $this->makeTenant();
        $pid = $this->makeProduct($t['store']);
        $orderId = $this->pendingOrder($t['store'], ['amount' => 50000]);
        $ref = DB::table('store_orders')->where('id', $orderId)->value('reference');
        $this->paystackTx = $this->paystackTx(['reference' => $ref, 'requested_amount' => 50000, 'amount' => 50000, 'currency' => 'NGN']);
        $this->fakeProviders();

        $this->postPlatformWebhook('charge.success', ['reference' => $ref])->assertOk();
        (new Worker)->run();
        (new Worker)->run(); // replay must not double-fulfill

        $order = DB::table('store_orders')->where('id', $orderId)->first();
        $this->assertSame('paid', $order->payment_status);
        $this->assertNotNull($order->fulfillment_code);
        // Order payments dedupe via payment_status, not provider_charges (that
        // table is for subscription charges), so a replayed run sends no receipt twice.
        $this->assertSame(0, DB::table('provider_charges')->count());
        $this->assertSame(1, DB::table('outbound_messages')->where('store_id', $t['store'])->count());
    }

    public function test_mismatched_amount_fails_closed(): void
    {
        $t = $this->makeTenant();
        $this->makeProduct($t['store']);
        $orderId = $this->pendingOrder($t['store'], ['amount' => 50000]);
        $ref = DB::table('store_orders')->where('id', $orderId)->value('reference');
        // Paystack reports a different amount than the order — must not fulfill.
        $this->paystackTx = $this->paystackTx(['reference' => $ref, 'requested_amount' => 1, 'amount' => 1]);
        $this->fakeProviders();

        $this->postPlatformWebhook('charge.success', ['reference' => $ref])->assertOk();
        (new Worker)->run();

        $this->assertSame('pending', DB::table('store_orders')->where('id', $orderId)->value('payment_status'));
        $this->assertSame('pending', DB::table('webhook_events')->value('status'));
        $this->assertSame(0, DB::table('provider_charges')->count());
    }

    public function test_reconcile_marks_late_payment_paid(): void
    {
        $t = $this->makeTenant();
        $this->makeProduct($t['store']);
        $orderId = $this->pendingOrder($t['store'], ['amount' => 50000]);
        $ref = DB::table('store_orders')->where('id', $orderId)->value('reference');
        $this->paystackTx = $this->paystackTx(['reference' => $ref, 'requested_amount' => 50000, 'amount' => 50000]);
        $this->fakeProviders();

        $result = (new Worker)->reconcilePendingOrders();

        $this->assertSame(1, $result['paid']);
        $this->assertSame('paid', DB::table('store_orders')->where('id', $orderId)->value('payment_status'));
    }

    // ---------- subscription billing ----------

    private function startSubscriptionCheckout(array $t): string
    {
        $this->fakeProviders();
        $response = $this->actingAs(User::find($t['user']))
            ->post('/merchant/subscription', ['plan_id' => $t['plan']]);
        $response->assertSessionHasNoErrors();
        $location = $response->headers->get('Location');
        $this->assertNotNull($location);
        $this->assertStringStartsWith('https://checkout.paystack.com/', $location);
        return DB::table('billing_attempts')->where('store_id', $t['store'])->value('reference');
    }

    public function test_subscription_payment_activates_pending_store(): void
    {
        $storeId = $this->makeStore(['status' => 'pending']);
        $planId = $this->makePlan();
        $userId = $this->makeMerchant($storeId);
        $t = ['store' => $storeId, 'user' => $userId, 'plan' => $planId];

        $ref = $this->startSubscriptionCheckout($t);
        $attempt = DB::table('billing_attempts')->where('reference', $ref)->first();
        $this->assertSame('pending', $attempt->status);

        // Verified charge.success for the subscription reference.
        $email = DB::table('users')->where('id', $userId)->value('email');
        $this->paystackTx = $this->paystackTx([
            'reference' => $ref,
            'requested_amount' => $attempt->amount,
            'amount' => $attempt->amount,
            'currency' => $attempt->currency,
            'customer' => ['customer_code' => 'CUST_sub', 'email' => $email],
        ]);
        $this->postPlatformWebhook('charge.success', ['reference' => $ref])->assertOk();
        (new Worker)->run();

        $this->assertSame('paid', DB::table('billing_attempts')->where('reference', $ref)->value('status'));
        $sub = DB::table('subscriptions')->where('store_id', $storeId)->first();
        $this->assertSame('active', $sub->status);
        $this->assertNotNull($sub->paid_until);
        $this->assertSame('active', DB::table('stores')->where('id', $storeId)->value('status'));
    }

    public function test_failed_subscription_charge_does_not_activate(): void
    {
        $storeId = $this->makeStore(['status' => 'pending']);
        $planId = $this->makePlan();
        $userId = $this->makeMerchant($storeId);
        $t = ['store' => $storeId, 'user' => $userId, 'plan' => $planId];

        $ref = $this->startSubscriptionCheckout($t);
        $this->paystackTx = $this->paystackTx(['reference' => $ref, 'status' => 'failed']);
        $this->postPlatformWebhook('charge.success', ['reference' => $ref])->assertOk();
        (new Worker)->run();

        $this->assertSame('pending', DB::table('stores')->where('id', $storeId)->value('status'));
        $this->assertSame(0, DB::table('subscriptions')->count());
    }
}
