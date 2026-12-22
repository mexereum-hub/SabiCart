<?php

return [
    'enabled' => env('FESTIVE_ENABLED', true),
    'timezone' => env('FESTIVE_TIMEZONE', 'Africa/Lagos'),
    // Recurring month-day boundaries, inclusive.
    'starts' => env('FESTIVE_STARTS', '12-01'),
    'ends' => env('FESTIVE_ENDS', '01-06'),
];
