<?php

namespace App\Http\Middleware;

use App\Services\Security\TwoFactor;
use Closure;
use Auth;

class IsAdmin
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return mixed
     */
    public function handle($request, Closure $next)
    {
        if (Auth::check() && (Auth::user()->user_type == 'admin' || Auth::user()->user_type == 'staff')) {
            if (Auth::user()->user_type == 'staff' && TwoFactor::enforced()) {
                $twoFactor = app(TwoFactor::class);
                $user = Auth::user();
                if (! $twoFactor->passed($user)) {
                    if ($request->expectsJson()) {
                        return response()->json(['message' => 'Two-factor authentication required.'], 403);
                    }
                    session()->put('url.intended', $request->fullUrl());

                    return redirect()->route($twoFactor->isEnabled($user) ? 'admin.2fa.challenge' : 'admin.2fa.setup');
                }
            }

            return $next($request);
        }
        else{
            abort(404);
        }
    }
}
