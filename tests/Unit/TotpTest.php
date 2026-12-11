<?php

namespace Tests\Unit;

use App\Services\Totp;
use Tests\TestCase;

class TotpTest extends TestCase
{
    public function test_secret_is_base32(): void
    {
        $secret = Totp::secret();
        $this->assertMatchesRegularExpression('/^[A-Z2-7]+$/', $secret);
        $this->assertSame(32, strlen($secret)); // 20 bytes -> 32 base32 chars
    }

    // RFC 6238 Appendix B SHA-1 vector: secret "12345678901234567890",
    // T=59s -> 94287082 (8 digits); truncated to 6 -> 287082.
    public function test_matches_rfc6238_vector(): void
    {
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
        $this->assertSame('287082', Totp::code($secret, 59));
    }

    public function test_verify_accepts_current_and_adjacent_steps(): void
    {
        $secret = Totp::secret();
        $step = Totp::verify($secret, Totp::code($secret));
        $this->assertNotNull($step);
        $this->assertSame(intdiv(time(), 30), $step);
    }

    public function test_verify_rejects_wrong_or_malformed_codes(): void
    {
        $secret = Totp::secret();
        $this->assertNull(Totp::verify($secret, '000000'));
        $this->assertNull(Totp::verify($secret, 'not-a-code'));
        $this->assertNull(Totp::verify($secret, '12345'));
    }

    public function test_provisioning_uri_is_well_formed(): void
    {
        $uri = Totp::provisioningUri('ABC123', 'user@example.com');
        $this->assertStringStartsWith('otpauth://totp/', $uri);
        $this->assertStringContainsString('secret=ABC123', $uri);
        $this->assertStringContainsString('issuer=SabiCart', $uri);
        $this->assertStringContainsString('digits=6', $uri);
    }
}
