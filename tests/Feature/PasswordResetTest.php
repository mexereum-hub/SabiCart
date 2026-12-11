<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->fakeProviders();
    }

    public function test_forgot_is_silent_for_unknown_email(): void
    {
        $this->post('/forgot', ['email' => 'nobody@example.com'])
            ->assertSessionHas('message');
        $this->assertDatabaseMissing('users', ['email' => 'nobody@example.com']);
    }

    public function test_forgot_stores_hashed_code_for_known_user(): void
    {
        $t = $this->makeTenant();
        $email = DB::table('users')->where('id', $t['user'])->value('email');

        $this->post('/forgot', ['email' => $email])->assertSessionHas('message');

        $u = DB::table('users')->where('id', $t['user'])->first();
        $this->assertNotNull($u->password_reset_code);
        $this->assertNotNull($u->password_reset_expires_at);
        $this->assertTrue(now()->lt($u->password_reset_expires_at));
    }

    public function test_reset_with_valid_code_changes_password(): void
    {
        $t = $this->makeTenant();
        DB::table('users')->where('id', $t['user'])->update([
            'password_reset_code' => Hash::make('654321'),
            'password_reset_expires_at' => now()->addHour(),
        ]);
        $email = DB::table('users')->where('id', $t['user'])->value('email');

        $this->post('/reset', [
            'email' => $email,
            'code' => '654321',
            'password' => 'brand-new-password-1',
            'password_confirmation' => 'brand-new-password-1',
        ])->assertRedirect('/login');

        $this->assertTrue(Hash::check('brand-new-password-1', User::find($t['user'])->password));
        $u = DB::table('users')->where('id', $t['user'])->first();
        $this->assertNull($u->password_reset_code);
        $this->assertNull($u->password_reset_expires_at);
    }

    public function test_reset_rejects_wrong_and_expired_codes(): void
    {
        $t = $this->makeTenant();
        DB::table('users')->where('id', $t['user'])->update([
            'password_reset_code' => Hash::make('654321'),
            'password_reset_expires_at' => now()->subMinute(),
        ]);
        $email = DB::table('users')->where('id', $t['user'])->value('email');

        $this->post('/reset', [
            'email' => $email,
            'code' => '654321',
            'password' => 'brand-new-password-1',
            'password_confirmation' => 'brand-new-password-1',
        ])->assertSessionHasErrors('code');

        DB::table('users')->where('id', $t['user'])->update(['password_reset_expires_at' => now()->addHour()]);
        $this->post('/reset', [
            'email' => $email,
            'code' => '000000',
            'password' => 'brand-new-password-1',
            'password_confirmation' => 'brand-new-password-1',
        ])->assertSessionHasErrors('code');
    }

    public function test_reset_requires_twelve_character_password(): void
    {
        $t = $this->makeTenant();
        DB::table('users')->where('id', $t['user'])->update([
            'password_reset_code' => Hash::make('654321'),
            'password_reset_expires_at' => now()->addHour(),
        ]);
        $email = DB::table('users')->where('id', $t['user'])->value('email');

        $this->post('/reset', [
            'email' => $email,
            'code' => '654321',
            'password' => 'short',
            'password_confirmation' => 'short',
        ])->assertSessionHasErrors('password');
    }

    public function test_forgot_and_reset_pages_render_for_guests(): void
    {
        $this->get('/forgot')->assertOk();
        $this->get('/reset')->assertOk();
    }
}
