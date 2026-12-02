<?php

return [
    'checkout_enabled' => env('STRIPE_CHECKOUT_ENABLED', false),
    'live_mode' => env('STRIPE_LIVE_MODE', false),
    'secret' => env('STRIPE_SECRET'),
    'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
];
