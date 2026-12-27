<?php

namespace App\Http\Middleware;

use App\Support\Security\ClientIp;
use Closure;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Resource-specific buckets; no persistent IP ban and no session-ID bypass. */
class CommerceRateLimit
{
    public function __construct(private RateLimiter $limiter)
    {
    }

    private function matches(Request $request, string $name, array $paths): bool
    {
        if ($request->is($paths)) {
            return true;
        }
        if ($name === 'auth') {
            foreach (config('security.sensitive.routes', []) as [$method, $path]) {
                if (($method === '*' || $method === $request->method()) && $request->is($path)) {
                    return true;
                }
            }
        }
        return false;
    }

    public function handle(Request $request, Closure $next)
    {
        if (! config('traffic.enabled', true)) {
            return $next($request);
        }

        foreach (config('traffic.profiles', []) as $name => $profile) {
            if (! in_array($request->method(), $profile['methods'], true)
                || ! $this->matches($request, $name, $profile['paths'])) {
                continue;
            }

            $user = $request->user();
            if (! $user && $request->bearerToken()) {
                $user = $request->user('sanctum');
            }
            $identity = $user ? 'user:'.$user->getAuthIdentifier() : 'ip:'.ClientIp::resolve($request);
            $key = 'commerce:'.$name.':'.hash('sha256', $identity);
            // Increment first so concurrent requests cannot all pass a check-before-hit.
            if ($this->limiter->hit($key, 60) > $profile['max']) {
                $retry = max(1, $this->limiter->availableIn($key));
                $headers = ['Retry-After' => $retry, 'Cache-Control' => 'no-store'];
                $message = 'សំណើច្រើនពេក។ សូមរង់ចាំបន្តិច។ / Too many requests. Please try again shortly.';
                if ($request->expectsJson() || Str::startsWith($request->path(), 'api/')) {
                    return response()->json(['result' => false, 'message' => $message], 429, $headers);
                }

                return response($message, 429, $headers + ['Content-Type' => 'text/plain; charset=UTF-8']);
            }
            break;
        }

        return $next($request);
    }
}
