<?php

namespace Tests;

use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    public function createApplication()
    {
        $app = require __DIR__.'/../bootstrap/app.php';
        $app->make(Kernel::class)->bootstrap();
        // PHP 8.6 requires create_sid()/validateId() on session handlers; Laravel
        // 12's built-in drivers lack them, so tests use a compliant handler.
        $app->make('session')->extend('test', fn () => new \Tests\Support\TestSessionHandler);
        return $app;
    }

    // ---------- factories (DB::table style, matching the app) ----------

    protected function makeStore(array $overrides = []): int
    {
        return DB::table('stores')->insertGetId(array_merge([
            'name' => 'Test Store',
            'status' => 'active',
            'currency' => 'NGN',
            'delivery_fee' => 0,
            'phone_number_id' => (string) random_int(100000000, 999999999),
            'whatsapp_token' => encrypt('test-wa-token'),
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    protected function makePlan(array $overrides = []): int
    {
        return DB::table('plans')->insertGetId(array_merge([
            'name' => 'Monthly',
            'currency' => 'NGN',
            'amount' => 500000,
            'interval' => 'monthly',
            'duration_months' => 1,
            'paystack_plan' => 'PLN_TEST_'.Str::lower(Str::random(6)),
            'active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    protected function makeSubscription(int $storeId, ?int $planId = null, array $overrides = []): int
    {
        $planId ??= $this->makePlan();
        return DB::table('subscriptions')->insertGetId(array_merge([
            'store_id' => $storeId,
            'plan_id' => $planId,
            'status' => 'active',
            'paid_until' => now()->addDays(30),
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    protected function makeMerchant(int $storeId, array $overrides = []): int
    {
        static $n = 0;
        $n++;
        return DB::table('users')->insertGetId(array_merge([
            'name' => 'Merchant '.$n,
            'email' => 'merchant'.$n.'-'.Str::lower(Str::random(6)).'@example.com',
            'password' => Hash::make('password'),
            'role' => 'merchant',
            'store_id' => $storeId,
            'enabled' => 1,
            'phone' => '234801000000'.$n,
            'activated_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    protected function makeSuperadmin(array $overrides = []): int
    {
        static $n = 0;
        $n++;
        return DB::table('users')->insertGetId(array_merge([
            'name' => 'Admin '.$n,
            'email' => 'admin'.$n.'-'.Str::lower(Str::random(6)).'@example.com',
            'password' => Hash::make('password'),
            'role' => 'superadmin',
            'enabled' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    protected function makeProduct(int $storeId, array $overrides = []): int
    {
        return DB::table('products')->insertGetId(array_merge([
            'store_id' => $storeId,
            'name' => 'Test Product',
            'type' => 'physical',
            'price' => 50000,
            'stock' => 10,
            'active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    protected function makeOrder(int $storeId, array $overrides = []): int
    {
        $product = DB::table('products')->where('store_id', $storeId)->first();
        return DB::table('store_orders')->insertGetId(array_merge([
            'store_id' => $storeId,
            'reference' => 'ord'.Str::lower(Str::random(30)),
            'phone' => '2348012345678',
            'email' => 'buyer@example.com',
            'amount' => 50000,
            'currency' => 'NGN',
            'method' => 'pickup',
            'items' => json_encode([[
                'id' => $product->id ?? 0,
                'name' => $product->name ?? 'Item',
                'type' => $product->type ?? 'physical',
                'price' => $product->price ?? 50000,
                'quantity' => 1,
                'file_path' => $product->file_path ?? null,
            ]]),
            'payment_status' => 'pending',
            'fulfillment_status' => 'new',
            'fulfillment_code' => '123456',
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    // A fully wired tenant: store + subscribed merchant.
    protected function makeTenant(array $storeOverrides = [], array $userOverrides = []): array
    {
        $storeId = $this->makeStore($storeOverrides);
        $planId = $this->makePlan(['currency' => $storeOverrides['currency'] ?? 'NGN']);
        $this->makeSubscription($storeId, $planId);
        $userId = $this->makeMerchant($storeId, $userOverrides);
        return ['store' => $storeId, 'user' => $userId, 'plan' => $planId];
    }

    // ---------- provider fakes ----------

    // Fakes Paystack + Meta Graph API. Verify payload is read from $this->paystackTx.
    protected array $paystackTx = [];

    protected function fakeProviders(): void
    {
        Http::fake(function (\Illuminate\Http\Client\Request $request) {
            $url = $request->url();
            if (str_contains($url, 'graph.facebook.com')) {
                return Http::response(['messages' => [['id' => 'wamid.out-'.Str::random(8)]]], 200);
            }
            if (str_contains($url, '/transaction/initialize')) {
                $ref = $request->data()['reference'] ?? '';
                return Http::response(['status' => true, 'data' => [
                    'reference' => $ref,
                    'authorization_url' => 'https://checkout.paystack.com/pay/'.$ref,
                ]], 200);
            }
            if (str_contains($url, '/transaction/verify/')) {
                return Http::response(['status' => true, 'data' => $this->paystackTx], 200);
            }
            if (str_contains($url, '/subscription/')) {
                return Http::response(['status' => true, 'data' => [
                    'status' => 'active', 'domain' => 'live',
                    'customer' => ['customer_code' => 'CUST_test'],
                    'plan' => ['plan_code' => 'PLN_TEST'],
                ]], 200);
            }
            return Http::response(['status' => true, 'data' => []], 200);
        });
    }

    // ---------- signed webhook helpers ----------

    protected function metaValue(array $messages, int $storeId): array
    {
        $pnd = DB::table('stores')->where('id', $storeId)->value('phone_number_id');
        return [
            'messaging_product' => 'whatsapp',
            'metadata' => ['display_phone_number' => '2340000000000', 'phone_number_id' => $pnd],
            'contacts' => [],
            'messages' => $messages,
        ];
    }

    protected function postMetaWebhook(array $value)
    {
        $raw = json_encode(['object' => 'whatsapp_business_account', 'entry' => [[
            'id' => 'E1',
            'changes' => [['field' => 'messages', 'value' => $value]],
        ]]]);
        return $this->call('POST', '/webhooks/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $raw, 'test-meta-secret'),
        ], $raw);
    }

    protected function textMessage(string $from, string $id, string $body): array
    {
        return ['from' => $from, 'id' => $id, 'timestamp' => (string) time(), 'type' => 'text', 'text' => ['body' => $body]];
    }

    protected function postPlatformWebhook(string $event, array $data)
    {
        $raw = json_encode(['event' => $event, 'data' => $data]);
        $t = time();
        $sig = 't='.$t.',v1=whk_test:'.hash_hmac('sha512', $t.'.'.$raw, 'whsec_test');
        return $this->call('POST', '/webhooks/platform', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_PAYSTACK_SIGNATURE' => $sig,
        ], $raw);
    }

    protected function paystackTx(array $overrides = []): array
    {
        return array_merge([
            'id' => 12345,
            'reference' => 'ref_test',
            'status' => 'success',
            'domain' => 'live',
            'requested_amount' => 50000,
            'amount' => 50000,
            'currency' => 'NGN',
            'customer' => ['customer_code' => 'CUST_test', 'email' => 'buyer@example.com'],
        ], $overrides);
    }
}
