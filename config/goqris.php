<?php

return [
    'key' => env('GOQRIS_API_KEY'),
    'secret' => env('GOQRIS_WEBHOOK_SECRET'),
    'project' => env('GOQRIS_PROJECT'),
    'amount' => (int) env('GOQRIS_PRODUCT_AMOUNT', 28000),
    'expiry_minutes' => (int) env('GOQRIS_EXPIRY_MINUTES', 30),
];
