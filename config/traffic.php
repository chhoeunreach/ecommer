<?php

return [
    'catalog_cache_enabled' => env('PUBLIC_CATALOG_CACHE_ENABLED', false),
    'enabled' => env('COMMERCE_RATE_LIMIT_ENABLED', true),
    'api_per_minute' => (int) env('API_RATE_PER_MINUTE', 300),
    // Enable only after HTTPS and the origin certificate have been verified.
    'hsts_max_age' => (int) env('SECURITY_HSTS_MAX_AGE', 0),
    // Separate buckets prevent expensive actions from blocking browsing.
    'profiles' => [
        'verification' => ['max' => 10, 'methods' => ['GET'], 'paths' => [
            'resend-otp/*', 'verification/phone/code/resend', 'email/resend', 'api/v2/auth/resend_code',
        ]],
        'auth' => ['max' => 10, 'methods' => ['POST'], 'paths' => [
            'login', 'register', 'users/login/cart', 'password/*', 'api/v2/auth/*',
        ]],
        'search' => ['max' => 40, 'methods' => ['GET', 'POST'], 'paths' => [
            'search', 'search2', 'ajax-search', 'api/v2/products/search', 'api/v2/get-search-suggestions',
        ]],
        'catalog' => ['max' => 120, 'methods' => ['GET', 'POST'], 'paths' => [
            '/', 'product/*', 'category/*', 'brand/*', 'shop/*', 'home/section/*', 'api/v2/products*',
        ]],
        'cart' => ['max' => 60, 'methods' => ['GET', 'POST', 'DELETE'], 'paths' => [
            'cart', 'cart/*', 'api/v2/carts', 'api/v2/carts/*', 'api/v2/cart-summary', 'api/v2/cart-count',
        ]],
        'checkout' => ['max' => 20, 'methods' => ['GET', 'POST'], 'paths' => [
            'checkout', 'checkout/*', 'api/v2/order/store', 'order/re-payment',
        ]],
        'contact' => ['max' => 5, 'methods' => ['POST'], 'paths' => ['contact', 'subscribers', 'pre-orders']],
    ],
];
