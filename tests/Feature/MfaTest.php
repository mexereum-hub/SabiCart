<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Mfa;
use App\Services\Totp;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MfaTest extends TestCase
{
    private function enableMfa(int $userId, ?string $secret = null, array $backupCodes = []): string
    {
        $secret ??= Totp::secret();
        DB::table('users')->where('id', $userId)->update([
            'mfa_secret' => Crypt::encryptString($secret),
            'mfa_enabled_at' => now(),
            'mfa_last_step' => null,
            'mfa_backup_codes' => $backupCodes ? json_encode(Mfa::backupCodeHashes($backupCodes)) : null,
        ]);
        return $secret;
    }

    public function test_mfa_user_is_challenged_until_code_verified(): void
    {
        $t = $this->makeTenant();
        $secret = $this->enableMfa($t['user']);

        $this->actingAs(User::find($t['user']))->get('/merchant')->assertRedirect('/mfa');
        $this->actingAs(User::find($t['user']))->get('/account')->assertRedirect('/mfa');
        $this->actingAs(User::find($t['user']))->get('/mfa')->assertOk();

        $this->actingAs(User::find($t['user']))
            ->post('/mfa', ['code' => Totp::code($secret)])
            ->assertRedirect('/merchant');

        $this->actingAs(User::find($t['user']))
            ->get('/merchant')->assertOk();
    }

    public function test_wrong_mfa_code_is_rejected(): void
    {
        $t = $this->makeTenant();
        $this->enableMfa($t['user']);

        $this->actingAs(User::find($t['user']))
            ->post('/mfa', ['code' => '000000'])
            ->assertSessionHasErrors('code');
    }

    public function test_same_totp_code_cannot_be_replayed(): void
    {
        $t = $this->makeTenant();
        $secret = $this->enableMfa($t['user']);
        $code = Totp::code($secret);
        $user = User::find($t['user']);

        $this->actingAs($user)->post('/mfa', ['code' => $code])->assertRedirect('/merchant');
        // New session (no mfa_passed), same code -> rejected by replay guard.
        $this->flushSession();
        $this->actingAs(User::find($t['user']))
            ->post('/mfa', ['code' => $code])
            ->assertSessionHasErrors('code');
    }

    public function test_backup_code_works_once(): void
    {
        $t = $this->makeTenant();
        $this->enableMfa($t['user'], null, ['ABCD-EFGH', 'WXYZ-2345']);
        $user = User::find($t['user']);

        $this->actingAs($user)->post('/mfa', ['code' => 'abcd efgh'])->assertRedirect('/merchant');

        $codes = json_decode(DB::table('users')->where('id', $t['user'])->value('mfa_backup_codes'), true);
        $this->assertCount(1, $codes);

        $this->flushSession();
        $this->actingAs(User::find($t['user']))
            ->post('/mfa', ['code' => 'ABCD-EFGH'])
            ->assertSessionHasErrors('code');
    }

    public function test_mfa_setup_confirm_and_backup_codes_shown(): void
    {
        $t = $this->makeTenant();
        $secret = Totp::secret();
        $user = User::find($t['user']);

        $this->actingAs($user)->get('/account/mfa/setup')->assertOk();

        $this->withSession(['mfa_pending_secret' => $secret])
            ->actingAs(User::find($t['user']))
            ->post('/account/mfa/confirm', ['code' => Totp::code($secret)])
            ->assertRedirect('/account')
            ->assertSessionHas('mfa_backup_codes');

        $u = DB::table('users')->where('id', $t['user'])->first();
        $this->assertNotNull($u->mfa_enabled_at);
        $this->assertNotNull($u->mfa_secret);
        $this->assertCount(8, json_decode($u->mfa_backup_codes, true));
    }

    public function test_mfa_disable_requires_password_and_valid_code(): void
    {
        $t = $this->makeTenant();
        $secret = $this->enableMfa($t['user']);

        $this->withSession(['mfa_passed' => true])
            ->actingAs(User::find($t['user']))
            ->post('/account/mfa/disable', ['current_password' => 'wrong-password', 'code' => Totp::code($secret)])
            ->assertSessionHasErrors('current_password');

        $this->withSession(['mfa_passed' => true])
            ->actingAs(User::find($t['user']))
            ->post('/account/mfa/disable', ['current_password' => 'password', 'code' => '000000'])
            ->assertSessionHasErrors('code');

        $this->withSession(['mfa_passed' => true])
            ->actingAs(User::find($t['user']))
            ->post('/account/mfa/disable', ['current_password' => 'password', 'code' => Totp::code($secret)])
            ->assertSessionHasNoErrors();

        $this->assertNull(DB::table('users')->where('id', $t['user'])->value('mfa_enabled_at'));
    }

    public function test_users_without_mfa_are_not_challenged(): void
    {
        $t = $this->makeTenant();
        $this->actingAs(User::find($t['user']))->get('/merchant')->assertOk();
        $this->actingAs(User::find($t['user']))->get('/account')->assertOk();
    }

    public function test_superadmin_mfa_gates_admin_routes(): void
    {
        $adminId = $this->makeSuperadmin();
        $secret = $this->enableMfa($adminId);

        $this->actingAs(User::find($adminId))
            ->get('/admin')->assertRedirect('/mfa');

        $this->actingAs(User::find($adminId))
            ->post('/mfa', ['code' => Totp::code($secret)])
            ->assertRedirect('/admin');
    }
}
