<?php

namespace App\Services;

class Money
{
    // All amounts are stored as integer subunits (minor units, /100). Every
    // supported currency is 2-decimal; the map keeps the formatter honest if a
    // zero-decimal currency is ever onboarded (storage would need revisiting too).
    private const MINOR_DIGITS = ['NGN' => 2, 'GHS' => 2, 'ZAR' => 2, 'KES' => 2, 'USD' => 2];

    public static function format(int $subunits, string $currency): string
    {
        $cur = strtoupper(trim($currency));

        return $cur.' '.number_format($subunits / 100, self::MINOR_DIGITS[$cur] ?? 2);
    }
}
