<?php

namespace App\Http\Middleware;

use App\Services\Security\GooglebotVerifier;
use App\Services\Security\IpBlocker;
use App\Support\Security\ClientIp;
use Closure;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Site-wide rate limiting and IP blocking. Runs as global middleware, before
 * sessions start, so a blocked IP costs no more than a cache lookup.
 *
 * - Sensitive endpoints (config security.sensitive.routes): over the limit,
 *   the IP is blocked from the whole site (1 hour, 24 hours if repeated).
 * - Everything else: over the general limit, 429 until the minute is over.
 * - Static files, payment callbacks, allowlisted IPs, Cloudflare edge IPs and
 *   verified Googlebot are not limited (Googlebot only skips the general one).
 */
class IpFirewall
{
    public function __construct(
        private IpBlocker $blocker,
        private RateLimiter $limiter,
        private GooglebotVerifier $googlebot,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (! config('security.enabled') || $this->isStatic($request)) {
            return $next($request);
        }

        $ip = ClientIp::resolve($request);
        $request->attributes->set('client_ip', $ip);

        if ($this->isExempt($request) || $this->blocker->isProtected($ip)) {
            return $next($request);
        }

        if ($until = $this->blocker->blockedUntil($ip)) {
            return $this->tooMany($request, max(1, $until->getTimestamp() - time()), true);
        }

        if (config('security.automatic_ip_blocks', false) && $this->isSensitive($request)) {
            $cfg = config('security.sensitive');
            $count = $this->limiter->hit('secfw:s:' . $ip, $cfg['per_seconds']);
            if ($count > $cfg['max']) {
                $block = $this->blocker->block(
                    $ip,
                    sprintf('More than %d requests in %ds to %s', $cfg['max'], $cfg['per_seconds'], $this->label($request)),
                    $request
                );
                if ($block) {
                    $this->limiter->clear('secfw:s:' . $ip);
                    return $this->tooMany($request, $block->duration_minutes * 60, true);
                }
            }
        }

        $general = config('security.general');
        $key = 'secfw:g:' . $ip;
        if ($this->limiter->attempts($key) >= $general['max'] && $this->isGenuineGooglebot($request, $ip)) {
            return $next($request);
        }
        if ($this->limiter->hit($key, $general['per_seconds']) > $general['max']) {
            if (Cache::add('secfw:g-logged:' . $ip, 1, $general['per_seconds'])) {
                Log::channel('security')->notice('General rate limit exceeded', [
                    'ip' => $ip,
                    'path' => $this->label($request),
                    'user_agent' => Str::limit((string) $request->userAgent(), 200),
                ]);
            }

            return $this->tooMany($request, max(1, $this->limiter->availableIn($key)), false);
        }

        return $next($request);
    }

    private function isStatic(Request $request): bool
    {
        $extension = strtolower(pathinfo($request->path(), PATHINFO_EXTENSION));

        return $extension !== '' && in_array($extension, config('security.static_extensions', []), true);
    }

    private function isExempt(Request $request): bool
    {
        $patterns = config('security.exempt_paths', []);

        return $patterns !== [] && Str::is($patterns, ltrim($request->path(), '/'));
    }

    private function isSensitive(Request $request): bool
    {
        $path = ltrim($request->path(), '/');
        $method = $request->method();

        foreach (config('security.sensitive.routes', []) as [$routeMethod, $pattern]) {
            if (($routeMethod === '*' || $routeMethod === $method) && Str::is($pattern, $path)) {
                return true;
            }
        }

        return false;
    }

    private function isGenuineGooglebot(Request $request, string $ip): bool
    {
        return $this->googlebot->claimsGooglebot($request->userAgent()) && $this->googlebot->isGenuine($ip);
    }

    private function label(Request $request): string
    {
        return $request->method() . ' /' . Str::limit(ltrim($request->path(), '/'), 150);
    }

    private function tooMany(Request $request, int $retryAfter, bool $blocked): Response
    {
        $headers = ['Retry-After' => $retryAfter, 'Cache-Control' => 'no-store'];
        $message = $blocked
            ? 'Too many attempts. Your IP has been blocked temporarily.'
            : 'Too many requests. Please slow down and try again shortly.';

        if ($request->expectsJson() || Str::startsWith($request->path(), 'api/')) {
            return response()->json(['result' => false, 'message' => $message], 429, $headers);
        }

        $minutes = (int) ceil($retryAfter / 60);
        $html = '<!DOCTYPE html><html lang="km"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1"><title>429</title>'
            . '<style>body{font-family:system-ui,sans-serif;display:grid;place-items:center;min-height:100vh;margin:0;background:#f6f7f9;color:#101828}'
            . 'main{max-width:420px;padding:24px;text-align:center}h1{font-size:22px;margin:0 0 8px}p{color:#475467;line-height:1.6}</style></head>'
            . '<body><main><h1>សំណើច្រើនពេក / Too many requests</h1>'
            . '<p>' . e($message) . '</p>'
            . '<p>សូមព្យាយាមម្ដងទៀតក្នុងរយៈពេលប្រហែល ' . $minutes . ' នាទី។<br>Please try again in about ' . $minutes . ' minute(s).</p>'
            . '</main></body></html>';

        return response($html, 429, $headers + ['Content-Type' => 'text/html; charset=UTF-8']);
    }
}
