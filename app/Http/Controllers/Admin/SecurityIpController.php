<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SecurityIpAllow;
use App\Models\SecurityIpBlock;
use App\Services\Security\IpBlocker;
use App\Support\Security\IpRange;
use Illuminate\Http\Request;

/**
 * Admin page for the IP firewall: blocked IPs, unblock, and the allowlist.
 * Super admins only (user_type admin), not staff: unblocking an attacker or
 * allowlisting an address turns protection off for it.
 */
class SecurityIpController extends Controller
{
    public function __construct(private IpBlocker $blocker)
    {
        $this->middleware(function ($request, $next) {
            abort_unless(auth()->user()?->user_type === 'admin', 403);
            return $next($request);
        });
    }

    public function index(Request $request)
    {
        return view('backend.security.ip_firewall', [
            'active' => SecurityIpBlock::active()->latest()->get(),
            'history' => SecurityIpBlock::latest()->paginate(25),
            'allowlist' => SecurityIpAllow::latest()->get(),
            'myIp' => $request->attributes->get('client_ip') ?? $request->ip(),
        ]);
    }

    public function unblock(Request $request)
    {
        $data = $request->validate(['ip' => ['required', 'ip']]);
        $count = $this->blocker->unblock($data['ip'], $this->actor());
        flash($count ? translate('IP unblocked') : translate('That IP had no active block'))->success();

        return back();
    }

    public function allow(Request $request)
    {
        $data = $request->validate([
            'ip' => ['required', 'string', 'max:64'],
            'note' => ['nullable', 'string', 'max:150'],
        ]);
        if (! IpRange::isValidEntry($data['ip'])) {
            return back()->withErrors(['ip' => translate('Enter an IP address or a CIDR range such as 203.0.113.0/24')])->withInput();
        }

        $this->blocker->allow($data['ip'], $data['note'] ?? null, $this->actor());
        if (IpRange::isValid($data['ip'])) {
            $this->blocker->unblock($data['ip'], $this->actor());
        }
        flash(translate('Added to the allowlist'))->success();

        return back();
    }

    public function disallow(SecurityIpAllow $allow)
    {
        $this->blocker->disallow($allow, $this->actor());
        flash(translate('Removed from the allowlist'))->success();

        return back();
    }

    private function actor(): string
    {
        $user = auth()->user();

        return 'admin #' . $user->id . ' (' . $user->email . ')';
    }
}
