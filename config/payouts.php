<?php

return [
    // Hours a paid order must age before it becomes withdrawable. Covers the
    // chargeback/dispute window — Nigerian best practice is 24-72h.
    'clearing_hours' => env('PAYOUT_CLEARING_HOURS', 36),

    // Flat transfer fee per withdrawal, in kobo, per store currency.
    // NGN is the primary market; adjust the other currencies to taste.
    'fee_kobo' => [
        'NGN' => 12000,  // ₦120
        'GHS' => 1000,   // GH₵10
        'ZAR' => 1500,   // R15
        'KES' => 1500,   // KSh15
        'USD' => 30,     // $0.30
    ],

    // Minimum withdrawable amount (after the fee), in kobo, per currency.
    'min_kobo' => [
        'NGN' => 100000, // ₦1,000
        'GHS' => 10000,  // GH₵100
        'ZAR' => 15000,  // R150
        'KES' => 15000,  // KSh150
        'USD' => 1000,   // $10
    ],
];
