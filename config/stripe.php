<?php

return [
    'checkout_enabled' => env('STRIPE_CHECKOUT_ENABLED', false),
    'payment_grace_days' => (int) env('SAAS_PAYMENT_GRACE_DAYS', 3),
    'live_mode' => env('STRIPE_LIVE_MODE', false),
    'secret' => env('STRIPE_SECRET'),
    'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
];
