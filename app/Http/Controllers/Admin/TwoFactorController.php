<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Security\TwoFactor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class TwoFactorController extends Controller
{
    public function __construct(private TwoFactor $twoFactor)
    {
        $this->middleware(function ($request, $next) {
            abort_unless(TwoFactor::requiredFor(Auth::user()), 404);

            return $next($request);
        });
    }

    public function setup(Request $request)
    {
        $user = Auth::user();
        if ($this->twoFactor->isEnabled($user)) {
            return redirect()->route('admin.2fa.challenge');
        }
        $secret = session(TwoFactor::SETUP_SECRET_KEY);
        if (! $secret) {
            $secret = $this->twoFactor->generateSecret();
            session([TwoFactor::SETUP_SECRET_KEY => $secret]);
        }

        return view('auth.two_factor.setup', [
            'secret' => $secret,
            'qr' => $this->twoFactor->qrSvg($user, $secret),
        ]);
    }

    public function confirm(Request $request)
    {
        $request->validate(['code' => 'required|string|max:10']);
        $user = Auth::user();
        $secret = session(TwoFactor::SETUP_SECRET_KEY);
        if ($this->twoFactor->isEnabled($user) || ! $secret) {
            return redirect()->route('admin.2fa.setup');
        }
        if (! $this->twoFactor->verifyCode($secret, $request->input('code'), $user->id)) {
            return back()->withErrors(['code' => 'Invalid code. Check the time on your phone and try again.']);
        }

        $codes = $this->twoFactor->enable($user, $secret);
        session()->forget(TwoFactor::SETUP_SECRET_KEY);
        $this->twoFactor->markPassed($user);
        Log::channel('security')->info('2FA enabled', ['user_id' => $user->id, 'ip' => $request->ip()]);

        return view('auth.two_factor.recovery_codes', ['codes' => $codes]);
    }

    public function challenge()
    {
        $user = Auth::user();
        if (! $this->twoFactor->isEnabled($user)) {
            return redirect()->route('admin.2fa.setup');
        }
        if ($this->twoFactor->passed($user)) {
            return redirect()->route('admin.dashboard');
        }

        return view('auth.two_factor.challenge');
    }

    public function verify(Request $request)
    {
        $request->validate(['code' => 'nullable|string|max:10', 'recovery_code' => 'nullable|string|max:20']);
        $user = Auth::user();
        if (! $this->twoFactor->isEnabled($user)) {
            return redirect()->route('admin.2fa.setup');
        }

        $ok = false;
        $method = 'totp';
        if ($request->filled('recovery_code')) {
            $method = 'recovery';
            $ok = $this->twoFactor->useRecoveryCode($user, $request->input('recovery_code'));
        } elseif ($request->filled('code')) {
            $ok = $this->twoFactor->verifyCode($this->twoFactor->secretOf($user), $request->input('code'), $user->id);
        }

        if (! $ok) {
            Log::channel('security')->warning('2FA failed', ['user_id' => $user->id, 'ip' => $request->ip(), 'method' => $method]);

            return back()->withErrors(['code' => 'Invalid code.']);
        }

        $this->twoFactor->markPassed($user);
        Log::channel('security')->info('2FA passed', ['user_id' => $user->id, 'ip' => $request->ip(), 'method' => $method]);

        return redirect()->intended(route('admin.dashboard'));
    }
}
