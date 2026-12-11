<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

class AuthAccessTest extends TestCase
{
    public function test_guests_are_redirected_to_login(): void
    {
        $this->get('/merchant')->assertRedirect('/login');
        $this->get('/admin')->assertRedirect('/login');
        $this->get('/account')->assertRedirect('/login');
    }

    public function test_unactivated_merchant_is_sent_to_activation(): void
    {
        $t = $this->makeTenant([], ['activated_at' => null]);
        $this->actingAs(User::find($t['user']))
            ->get('/merchant')
            ->assertRedirect('/activate');
    }

    public function test_activated_merchant_without_subscription_is_locked(): void
    {
        $storeId = $this->makeStore();
        $userId = $this->makeMerchant($storeId); // activated, but no subscription row
        $this->actingAs(User::find($userId))
            ->get('/merchant')
            ->assertRedirect('/merchant/subscription');
    }

    public function test_expired_subscription_locks_dashboard(): void
    {
        $t = $this->makeTenant();
        \Illuminate\Support\Facades\DB::table('subscriptions')
            ->where('store_id', $t['store'])->update(['paid_until' => now()->subDay()]);
        $this->actingAs(User::find($t['user']))
            ->get('/merchant')
            ->assertRedirect('/merchant/subscription');
    }

    public function test_subscribed_merchant_reaches_dashboard(): void
    {
        $t = $this->makeTenant(['name' => 'Acme Store']);
        $this->actingAs(User::find($t['user']))
            ->get('/merchant')
            ->assertOk()
            ->assertSee('Acme Store');
    }

    public function test_superadmin_reaches_admin_but_merchant_does_not(): void
    {
        $t = $this->makeTenant();
        $adminId = $this->makeSuperadmin();

        $this->actingAs(User::find($adminId))->get('/admin')->assertOk();
        $this->actingAs(User::find($t['user']))->get('/admin')->assertForbidden();
    }

    public function test_disabled_user_cannot_login_or_use_session(): void
    {
        $t = $this->makeTenant();
        \Illuminate\Support\Facades\DB::table('users')->where('id', $t['user'])->update(['enabled' => 0]);
        $this->actingAs(User::find($t['user']))->get('/merchant')->assertForbidden();
    }
}
