<?php

return [
    // The public policy pages are published once preview is enabled (default true in production).
    'preview' => env('POLICY_PREVIEW', true),
    'operator' => env('POLICY_OPERATOR', 'SabiCart'),
    'address' => env('POLICY_ADDRESS', ''),
    'jurisdiction' => env('POLICY_JURISDICTION', 'the Federal Republic of Nigeria'),
    'contact_email' => env('POLICY_CONTACT_EMAIL', env('MAIL_FROM_ADDRESS')),
    'updated' => env('POLICY_UPDATED', '10 December 2026'),
];
