<?php

/*
|--------------------------------------------------------------------------
| IP firewall
|--------------------------------------------------------------------------
|
| Read by App\Http\Middleware\IpFirewall and App\Services\Security\IpBlocker.
| See docs/security/ip-firewall.md for how the limits behave.
|
*/

return [

    // Turn the whole firewall off without a deploy (rollback switch).
    'enabled' => env('SECURITY_FIREWALL_ENABLED', true),

    /*
    | Sensitive endpoints: login, registration, password reset, OTP, coupon and
    | newsletter. More than `max` requests in `per_seconds` from one IP blocks
    | that IP for the whole site. A second block within `repeat_window` hours
    | lasts `repeat_block_minutes` instead.
    */
    'sensitive' => [
        'max' => (int) env('SECURITY_SENSITIVE_MAX', 10),
        'per_seconds' => 60,
        'block_minutes' => 60,
        'repeat_window_hours' => 24,
        'repeat_block_minutes' => 60 * 24,

        // [method, path pattern]. Patterns use Str::is (`*` is a wildcard) on
        // the path without a leading slash. Method '*' matches any method.
        'routes' => [
            ['POST', 'login'],
            ['POST', 'register'],
            ['POST', 'users/login/cart'],
            ['POST', 'password/*'],
            ['POST', 'send-otp'],
            ['GET',  'resend-otp/*'],
            ['POST', 'validate-otp-code'],
            ['POST', 'verification'],
            ['GET',  'verification/phone/code/resend'],
            ['GET',  'email/resend'],
            ['POST', 'registration/verification-code-*'],
            ['POST', 'shop/registration/verification-code-*'],
            ['POST', 'checkout/send-*-otp'],
            ['POST', 'checkout/verify-*-otp'],
            ['POST', 'checkout/apply-coupon-code'],
            ['POST', 'preorder/apply-coupon-code'],
            ['POST', 'subscribers'],
            ['POST', 'admin-2fa/*'],
            ['POST', 'send-otp-update-email'],
            ['POST', 'api/v2/auth/login'],
            ['POST', 'api/v2/auth/signup'],
            ['POST', 'api/v2/auth/social-login'],
            ['POST', 'api/v2/auth/password/*'],
            ['GET',  'api/v2/auth/resend_code'],
            ['POST', 'api/v2/coupon-apply'],
        ],
    ],

    /*
    | Every other page: more than `max` requests a minute from one IP gets 429
    | until the minute is over. No long block.
    */
    'general' => [
        'max' => (int) env('SECURITY_GENERAL_MAX', 120),
        'per_seconds' => 60,
    ],

    // Never counted or blocked: static files (normally served by nginx).
    'static_extensions' => [
        'css', 'js', 'mjs', 'map', 'png', 'jpg', 'jpeg', 'gif', 'webp', 'avif', 'svg', 'ico',
        'bmp', 'woff', 'woff2', 'ttf', 'otf', 'eot', 'mp4', 'webm', 'txt', 'xml',
    ],

    /*
    | Payment gateway callbacks and webhooks. Never counted or blocked, so a
    | gateway is never cut off. Only list a gateway here if its controller
    | verifies the callback's signature (see docs/security/ip-firewall.md).
    */
    'exempt_paths' => [
        // e.g. 'proxypay/webhook*',
    ],

    // Requests whose user agent claims to be Googlebot skip the general limit
    // once reverse + forward DNS confirms the IP belongs to Google.
    'googlebot' => [
        'enabled' => true,
        'host_suffixes' => ['.googlebot.com', '.google.com', '.googleusercontent.com'],
        'cache_hours' => 24,
    ],

    /*
    | Cloudflare Turnstile on login, registration and password reset. Off until
    | both keys are set in .env. Verified on the server by
    | App\Http\Middleware\VerifyTurnstile for POSTs to these paths; the widget
    | is added to every matching form by resources/views/partials/turnstile.blade.php.
    */
    'turnstile' => [
        'site_key' => env('TURNSTILE_SITE_KEY'),
        'secret_key' => env('TURNSTILE_SECRET_KEY'),
        'verify_url' => 'https://challenges.cloudflare.com/turnstile/v0/siteverify',
        'timeout' => 5,
        'paths' => ['login', 'register', 'password/email', 'users/login/cart'],
    ],

    /*
    | Proxies between Cloudflare and PHP (Cloudflare Tunnel, nginx ingress,
    | docker). Their X-Forwarded-* headers are trusted. Private and loopback
    | ranges cover the usual setups; add more with SECURITY_TRUSTED_PROXIES
    | (comma separated). Setting it to "*" restores the old trust-everything
    | behaviour (rollback only: it makes the client IP spoofable).
    */
    'trusted_proxies' => array_values(array_filter(array_map('trim', array_merge([
        '127.0.0.0/8',
        '10.0.0.0/8',
        '172.16.0.0/12',
        '192.168.0.0/16',
        '100.64.0.0/10',
        '::1/128',
        'fc00::/7',
    ], explode(',', (string) env('SECURITY_TRUSTED_PROXIES', '')))))),

    /*
    | Cloudflare's published ranges (https://www.cloudflare.com/ips/, fetched
    | 2026-12-23). CF-Connecting-IP is only believed when the request reaches
    | us from one of these, and these addresses are never blocked.
    */
    'cloudflare_ranges' => [
        '173.245.48.0/20',
        '103.21.244.0/22',
        '103.22.200.0/22',
        '103.31.4.0/22',
        '141.101.64.0/18',
        '108.162.192.0/18',
        '190.93.240.0/20',
        '188.114.96.0/20',
        '197.234.240.0/22',
        '198.41.128.0/17',
        '162.158.0.0/15',
        '104.16.0.0/13',
        '104.24.0.0/14',
        '172.64.0.0/13',
        '131.0.72.0/22',
        '2400:cb00::/32',
        '2606:4700::/32',
        '2803:f800::/32',
        '2405:b500::/32',
        '2405:8100::/32',
        '2a06:98c0::/29',
        '2c0f:f248::/32',
    ],

    /*
    | Two-factor authentication (TOTP) for admin and staff.
    | Rollback: SECURITY_2FA_ENFORCE=false (admins can log in without a code).
    */
    'two_factor' => [
        'enforce' => env('SECURITY_2FA_ENFORCE', true),
        'issuer' => env('SECURITY_2FA_ISSUER', 'Kneayerng VIP Phone Shop'),
    ],

    /*
    | Browser security headers (app/Http/Middleware/SecurityHeaders.php).
    | CSP starts in Report-Only mode: read "CSP violation" lines in
    | storage/logs/security-*.log, adjust, then set SECURITY_CSP_REPORT_ONLY=false.
    */
    'headers' => [
        'enabled' => env('SECURITY_HEADERS_ENABLED', true),
        'csp_report_only' => env('SECURITY_CSP_REPORT_ONLY', true),
        'csp' => implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'unsafe-inline' 'unsafe-eval' https:",
            "style-src 'self' 'unsafe-inline' https:",
            "font-src 'self' data: https:",
            "img-src 'self' data: blob: https:",
            "media-src 'self' blob: https:",
            "connect-src 'self' https:",
            "frame-src 'self' https:",
            "frame-ancestors 'self'",
            "form-action 'self' https:",
            "base-uri 'self'",
            "object-src 'none'",
            'report-uri /csp-report',
        ]),
    ],

    /*
    | POST admin/import-data wipes the database with public/demo.sql. Keep false.
    */
    'allow_demo_import' => env('SECURITY_ALLOW_DEMO_IMPORT', false),

];
