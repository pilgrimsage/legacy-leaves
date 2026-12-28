<?php

return [
    'mode' => env('BILLING_MODE', 'off'),
    'amount' => (int) env('FAMILY_PRICE_PAISE', 0),
    'key' => env('RAZORPAY_TEST_KEY_ID'),
    'secret' => env('RAZORPAY_TEST_KEY_SECRET'),
    'webhook' => env('RAZORPAY_TEST_WEBHOOK_SECRET'),
];
