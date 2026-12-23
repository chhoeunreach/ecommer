<?php

namespace App\Http\Middleware;

use App\Services\Security\Turnstile;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Requires a valid Cloudflare Turnstile token on POSTs to the paths in
 * config security.turnstile.paths (login, registration, password reset).
 * Does nothing until both Turnstile keys are configured.
 */
class VerifyTurnstile
{
    public function __construct(private Turnstile $turnstile)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('POST') || ! $this->turnstile->enabled()) {
            return $next($request);
        }

        if (! Str::is(config('security.turnstile.paths', []), ltrim($request->path(), '/'))) {
            return $next($request);
        }

        $ip = $request->attributes->get('client_ip') ?? $request->ip();
        if ($this->turnstile->verify($request->input('cf-turnstile-response'), $ip)) {
            return $next($request);
        }

        $message = translate('Please complete the security check and try again.');

        if ($request->expectsJson()) {
            return response()->json(['result' => false, 'message' => $message], 422);
        }

        flash($message)->error();

        return back()
            ->withInput($request->except(['password', 'password_confirmation', 'cf-turnstile-response']))
            ->withErrors(['email' => $message, 'turnstile' => $message]);
    }
}
