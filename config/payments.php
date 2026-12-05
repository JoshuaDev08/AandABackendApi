<?php

use App\Payments\Gateways\PayMongoGateway;

return [
    'deposit_percent' => (int) env('PAYMENT_DEPOSIT_PERCENT', 50),
    'frontend_url' => env('FRONTEND_URL', 'http://localhost:5173'),
    'gateways' => [
        'paymongo' => PayMongoGateway::class,
        // Register another adapter here when a gateway is selected.
        'xendit' => null,
        'stripe' => null,
    ],
    'paymongo' => [
        'mode' => env('PAYMONGO_MODE', 'test'),
        'secret_key' => env('PAYMONGO_SECRET_KEY'),
        'webhook_secret' => env('PAYMONGO_WEBHOOK_SECRET'),
        'api_url' => env('PAYMONGO_API_URL', 'https://api.paymongo.com'),
        'payment_methods' => ['card', 'gcash', 'qrph'],
    ],
];
