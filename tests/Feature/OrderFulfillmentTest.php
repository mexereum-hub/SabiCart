<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OrderFulfillmentTest extends TestCase
{
    private array $t;
    private int $orderId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->t = $this->makeTenant();
        $this->makeProduct($this->t['store']); // physical
        $this->orderId = $this->makeOrder($this->t['store'], ['payment_status' => 'paid', 'fulfillment_code' => '482913']);
    }

    private function asMerchant()
    {
        return $this->actingAs(User::find($this->t['user']));
    }

    public function test_physical_order_cannot_be_fulfilled_without_code(): void
    {
        $this->asMerchant()->post('/merchant/orders/'.$this->orderId.'/status', ['status' => 'fulfilled'])
            ->assertSessionHasErrors('code');
        $this->assertSame('new', DB::table('store_orders')->where('id', $this->orderId)->value('fulfillment_status'));
    }

    public function test_physical_order_cannot_be_fulfilled_with_wrong_code(): void
    {
        $this->asMerchant()->post('/merchant/orders/'.$this->orderId.'/status', ['status' => 'fulfilled', 'code' => '000000'])
            ->assertSessionHasErrors('code');
        $this->assertSame('new', DB::table('store_orders')->where('id', $this->orderId)->value('fulfillment_status'));
    }

    public function test_physical_order_fulfills_with_correct_code(): void
    {
        $this->asMerchant()->post('/merchant/orders/'.$this->orderId.'/status', ['status' => 'fulfilled', 'code' => '482 913'])
            ->assertSessionHasNoErrors();
        $this->assertSame('fulfilled', DB::table('store_orders')->where('id', $this->orderId)->value('fulfillment_status'));
    }

    public function test_ready_transition_is_allowed_without_code(): void
    {
        $this->asMerchant()->post('/merchant/orders/'.$this->orderId.'/status', ['status' => 'ready'])
            ->assertSessionHasNoErrors();
        $this->assertSame('ready', DB::table('store_orders')->where('id', $this->orderId)->value('fulfillment_status'));
    }

    public function test_digital_order_fulfills_without_code(): void
    {
        $storeId = $this->makeStore();
        $planId = $this->makePlan();
        $this->makeSubscription($storeId, $planId);
        $userId = $this->makeMerchant($storeId);
        $pid = $this->makeProduct($storeId, ['type' => 'digital', 'stock' => null, 'file_path' => 'digital/'.$storeId.'/x.txt']);
        $orderId = $this->makeOrder($storeId, ['payment_status' => 'paid', 'method' => 'digital']);

        $this->actingAs(User::find($userId))
            ->post('/merchant/orders/'.$orderId.'/status', ['status' => 'fulfilled'])
            ->assertSessionHasNoErrors();
        $this->assertSame('fulfilled', DB::table('store_orders')->where('id', $orderId)->value('fulfillment_status'));
    }

    public function test_unpaid_order_cannot_change_status(): void
    {
        $orderId = $this->makeOrder($this->t['store'], ['payment_status' => 'pending']);
        $this->asMerchant()->post('/merchant/orders/'.$orderId.'/status', ['status' => 'fulfilled', 'code' => '482913'])
            ->assertStatus(422);
        $this->assertSame('new', DB::table('store_orders')->where('id', $orderId)->value('fulfillment_status'));
    }
}
