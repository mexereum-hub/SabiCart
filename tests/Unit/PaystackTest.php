<?php

namespace Tests\Unit;

use App\Services\Paystack;
use RuntimeException;
use Tests\TestCase;

class PaystackTest extends TestCase
{
    public function test_key_requires_live_secret(): void
    {
        $this->expectException(RuntimeException::class);
        Paystack::key('sk_test_abc');
    }

    public function test_key_rejects_missing(): void
    {
        $this->expectException(RuntimeException::class);
        Paystack::key(null);
    }

    public function test_key_accepts_live(): void
    {
        $this->assertSame('sk_live_abc', Paystack::key('sk_live_abc'));
    }

    public function test_valid_legacy_signature(): void
    {
        $body = '{"event":"charge.success"}';
        $sig = hash_hmac('sha512', $body, 'sk_live_testkey123');
        $this->assertTrue(Paystack::valid($body, null, $sig, null, 'sk_live_testkey123'));
        $this->assertFalse(Paystack::valid($body.'x', null, $sig, null, 'sk_live_testkey123'));
    }

    public function test_valid_new_signature_format(): void
    {
        $body = '{"event":"charge.success"}';
        $t = time();
        $sig = 't='.$t.',v1=whk_abc123:'.hash_hmac('sha512', $t.'.'.$body, 'whsec_test');
        $this->assertTrue(Paystack::valid($body, $sig, null, 'whsec_test', 'sk_live_testkey123'));
    }

    public function test_valid_rejects_expired_timestamp(): void
    {
        $body = '{}';
        $t = time() - 400;
        $sig = 't='.$t.',v1=whk_abc:'.hash_hmac('sha512', $t.'.'.$body, 'whsec_test');
        $this->assertFalse(Paystack::valid($body, $sig, null, 'whsec_test', 'sk_live_testkey123'));
    }

    public function test_valid_rejects_tampered_body(): void
    {
        $body = '{"amount":100}';
        $t = time();
        $sig = 't='.$t.',v1=whk_abc:'.hash_hmac('sha512', $t.'.'.$body, 'whsec_test');
        $this->assertFalse(Paystack::valid('{"amount":999}', $sig, null, 'whsec_test', 'sk_live_testkey123'));
    }

    public function test_valid_requires_signing_secret_for_new_format(): void
    {
        $body = '{}';
        $t = time();
        $sig = 't='.$t.',v1=whk_abc:'.hash_hmac('sha512', $t.'.'.$body, 'whsec_test');
        $this->assertFalse(Paystack::valid($body, $sig, null, null, 'sk_live_testkey123'));
    }

    public function test_checkout_url_accepts_paystack(): void
    {
        $url = Paystack::checkoutUrl(
            ['reference' => 'ref1', 'authorization_url' => 'https://checkout.paystack.com/pay/ref1'],
            'ref1'
        );
        $this->assertSame('https://checkout.paystack.com/pay/ref1', $url);
    }

    public function test_checkout_url_rejects_wrong_host(): void
    {
        $this->expectException(RuntimeException::class);
        Paystack::checkoutUrl(
            ['reference' => 'ref1', 'authorization_url' => 'https://evil.example.com/pay/ref1'],
            'ref1'
        );
    }

    public function test_checkout_url_rejects_reference_mismatch(): void
    {
        $this->expectException(RuntimeException::class);
        Paystack::checkoutUrl(
            ['reference' => 'other', 'authorization_url' => 'https://checkout.paystack.com/pay/other'],
            'ref1'
        );
    }
}
