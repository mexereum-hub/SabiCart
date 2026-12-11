<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
{
    private array $a;
    private array $b;
    private int $productA;
    private int $productB;
    private int $orderA;
    private int $orderB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = $this->makeTenant(['name' => 'Store A']);
        $this->b = $this->makeTenant(['name' => 'Store B']);
        $this->productA = $this->makeProduct($this->a['store'], ['name' => 'A Product']);
        $this->productB = $this->makeProduct($this->b['store'], ['name' => 'B Product']);
        $this->orderA = $this->makeOrder($this->a['store'], ['payment_status' => 'paid']);
        $this->orderB = $this->makeOrder($this->b['store'], ['payment_status' => 'paid']);
    }

    public function test_merchant_cannot_view_other_tenants_order(): void
    {
        $this->actingAs(User::find($this->a['user']))
            ->get('/merchant/orders/'.$this->orderB)
            ->assertNotFound();
    }

    public function test_merchant_cannot_update_other_tenants_order_status(): void
    {
        $this->actingAs(User::find($this->a['user']))
            ->post('/merchant/orders/'.$this->orderB.'/status', ['status' => 'fulfilled'])
            ->assertNotFound();
        $this->assertSame('new', DB::table('store_orders')->where('id', $this->orderB)->value('fulfillment_status'));
    }

    public function test_merchant_cannot_resend_code_for_other_tenants_order(): void
    {
        $this->actingAs(User::find($this->a['user']))
            ->post('/merchant/orders/'.$this->orderB.'/code')
            ->assertNotFound();
    }

    public function test_merchant_cannot_edit_or_delete_other_tenants_product(): void
    {
        $this->actingAs(User::find($this->a['user']))
            ->post('/merchant/products/'.$this->productB, ['name' => 'Hijacked', 'price' => 1, 'active' => 1])
            ->assertNotFound();
        $this->actingAs(User::find($this->a['user']))
            ->post('/merchant/products/'.$this->productB.'/delete')
            ->assertNotFound();
        $this->assertSame('B Product', DB::table('products')->where('id', $this->productB)->value('name'));
    }

    public function test_merchant_cannot_change_other_tenants_store_settings(): void
    {
        // settings() writes to the merchant's own store only; confirm store B untouched
        $this->actingAs(User::find($this->a['user']))
            ->post('/merchant/settings', ['pickup_instructions' => 'A only', 'delivery_fee' => 100])
            ->assertRedirect();
        $this->assertSame(0, (int) DB::table('stores')->where('id', $this->b['store'])->value('delivery_fee'));
    }

    public function test_admin_order_endpoints_reject_merchants(): void
    {
        $this->actingAs(User::find($this->a['user']))->get('/admin/orders')->assertForbidden();
        $this->actingAs(User::find($this->a['user']))->get('/admin/orders/'.$this->orderB)->assertForbidden();
    }

    public function test_public_track_page_hides_customer_contact_details(): void
    {
        $ref = DB::table('store_orders')->where('id', $this->orderB)->value('reference');
        $response = $this->get('/track?reference='.$ref);
        $response->assertOk()->assertSee($ref);
        $response->assertDontSee('2348012345678')->assertDontSee('buyer@example.com');
    }
}
