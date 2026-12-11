<?php

namespace Tests\Unit;

use App\Services\OrderCode;
use Tests\TestCase;

class OrderCodeTest extends TestCase
{
    private function order(string $code = '482913'): object
    {
        return (object) ['id' => 1, 'fulfillment_code' => $code];
    }

    public function test_fresh_is_six_digits(): void
    {
        $this->assertMatchesRegularExpression('/^\d{6}$/', OrderCode::fresh());
    }

    public function test_matches_exact_and_formatting(): void
    {
        $o = $this->order('482913');
        $this->assertTrue(OrderCode::matches($o, '482913'));
        $this->assertTrue(OrderCode::matches($o, '482 913'));
        $this->assertTrue(OrderCode::matches($o, '482-913'));
    }

    public function test_matches_rejects_wrong_or_malformed(): void
    {
        $o = $this->order('482913');
        $this->assertFalse(OrderCode::matches($o, '482914'));
        $this->assertFalse(OrderCode::matches($o, '48291'));
        $this->assertFalse(OrderCode::matches($o, ''));
        $this->assertFalse(OrderCode::matches($o, 'abcdefgh'));
    }

    public function test_issue_returns_existing_without_db_write(): void
    {
        $this->assertSame('482913', OrderCode::issue($this->order('482913')));
    }
}
