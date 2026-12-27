<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Adds browser security headers. CSP is sent as Report-Only first, so nothing
 * breaks: violations are posted to /csp-report and logged in security.log.
 * Rollback: SECURITY_HEADERS_ENABLED=false.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        if (! config('security.headers.enabled', true)) {
            return $response;
        }

        $headers = $response->headers;
        if ($request->isSecure() && config('traffic.hsts_max_age', 0) > 0) {
            $headers->set('Strict-Transport-Security', 'max-age='.(int) config('traffic.hsts_max_age'));
        }
        if (! $headers->has('X-Frame-Options')) {
            $headers->set('X-Frame-Options', 'SAMEORIGIN');
        }
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(self), payment=(self)');

        $csp = config('security.headers.csp');
        if ($csp) {
            $name = config('security.headers.csp_report_only', true)
                ? 'Content-Security-Policy-Report-Only'
                : 'Content-Security-Policy';
            $headers->set($name, $csp);
        }

        return $response;
    }
}
