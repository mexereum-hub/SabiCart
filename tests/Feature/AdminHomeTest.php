<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminHomeTest extends TestCase
{
    public function test_admin_dashboard_shows_owner_and_balance_per_store(): void
    {
        $t = $this->makeTenant(['name' => 'Acme Traders']);
        $this->makeProduct($t['store']);
        $orderId = $this->makeOrder($t['store'], ['payment_status' => 'paid', 'amount' => 75000]);
        $adminId = $this->makeSuperadmin();
        $email = DB::table('users')->where('id', $t['user'])->value('email');

        $this->actingAs(User::find($adminId))
            ->get('/admin')
            ->assertOk()
            ->assertSee('Acme Traders')
            ->assertSee($email)
            ->assertSee('750.00');
    }

    public function test_store_without_owner_or_orders_renders(): void
    {
        $this->makeStore(['name' => 'Empty Store']);
        $adminId = $this->makeSuperadmin();

        $this->actingAs(User::find($adminId))
            ->get('/admin')
            ->assertOk()
            ->assertSee('Empty Store');
    }
}
