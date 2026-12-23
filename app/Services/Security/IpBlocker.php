<?php

namespace App\Services\Security;

use App\Models\SecurityIpAllow;
use App\Models\SecurityIpBlock;
use App\Support\Security\IpRange;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Site-wide IP blocks and the allowlist.
 *
 * The database holds the record; the cache answers "is this IP blocked?" on
 * every request without a query. A cache miss reads the database once and
 * remembers a negative answer for a minute.
 */
class IpBlocker
{
    private const BLOCK_KEY = 'secfw:block:';
    private const ALLOW_KEY = 'secfw:allowlist';
    private const NEGATIVE_TTL = 60;

    /**
     * When the IP's current block ends, or null if it is not blocked.
     */
    public function blockedUntil(string $ip): ?Carbon
    {
        $cached = Cache::get(self::BLOCK_KEY . $ip);
        if ($cached !== null) {
            return $cached > time() ? Carbon::createFromTimestamp($cached) : null;
        }

        try {
            $until = SecurityIpBlock::active()->where('ip', $ip)->max('blocked_until');
        } catch (Throwable $e) {
            // Table missing (migration not run yet) or database down: fail open.
            report($e);
            return null;
        }

        if ($until === null) {
            Cache::put(self::BLOCK_KEY . $ip, 0, self::NEGATIVE_TTL);
            return null;
        }

        $until = Carbon::parse($until);
        Cache::put(self::BLOCK_KEY . $ip, $until->getTimestamp(), $until);

        return $until;
    }

    /**
     * Never blocked: the allowlist and Cloudflare's own edge addresses.
     */
    public function isProtected(string $ip): bool
    {
        return $this->isAllowlisted($ip)
            || IpRange::contains($ip, config('security.cloudflare_ranges', []));
    }

    public function isAllowlisted(string $ip): bool
    {
        return IpRange::contains($ip, $this->allowlistEntries());
    }

    /**
     * Block an IP for the whole site. A second block within the repeat window
     * lasts longer. Returns null when the IP is protected.
     */
    public function block(string $ip, string $reason, ?Request $request = null): ?SecurityIpBlock
    {
        if ($this->isProtected($ip)) {
            return null;
        }

        $cfg = config('security.sensitive');
        $isRepeat = SecurityIpBlock::where('ip', $ip)
            ->where('created_at', '>=', now()->subHours($cfg['repeat_window_hours']))
            ->exists();
        $minutes = $isRepeat ? $cfg['repeat_block_minutes'] : $cfg['block_minutes'];

        $block = SecurityIpBlock::create([
            'ip' => $ip,
            'reason' => Str::limit(($isRepeat ? 'Repeat: ' : '') . $reason, 188),
            'method' => $request?->method(),
            'path' => $request ? Str::limit('/' . ltrim($request->path(), '/'), 188) : null,
            'user_agent' => $request ? Str::limit((string) $request->userAgent(), 252) : null,
            'duration_minutes' => $minutes,
            'blocked_until' => now()->addMinutes($minutes),
        ]);

        Cache::put(self::BLOCK_KEY . $ip, $block->blocked_until->getTimestamp(), $block->blocked_until);

        // Never log request input: it can hold passwords and OTP codes.
        Log::channel('security')->warning('IP blocked', [
            'ip' => $ip,
            'reason' => $block->reason,
            'minutes' => $minutes,
            'method' => $block->method,
            'path' => $block->path,
            'user_agent' => $block->user_agent,
        ]);

        return $block;
    }

    /**
     * Lift every active block on the IP. Returns how many were lifted.
     */
    public function unblock(string $ip, string $by): int
    {
        $count = SecurityIpBlock::active()->where('ip', $ip)->update([
            'unblocked_at' => now(),
            'unblocked_by' => Str::limit($by, 188),
        ]);

        Cache::put(self::BLOCK_KEY . $ip, 0, self::NEGATIVE_TTL);
        Log::channel('security')->info('IP unblocked', ['ip' => $ip, 'by' => $by, 'blocks' => $count]);

        return $count;
    }

    public function allow(string $entry, ?string $note, string $by): SecurityIpAllow
    {
        $allow = SecurityIpAllow::updateOrCreate(
            ['ip' => $entry],
            ['note' => $note ? Str::limit($note, 188) : null, 'created_by' => Str::limit($by, 188)]
        );
        $this->forgetAllowlist();
        Log::channel('security')->info('IP allowlisted', ['entry' => $entry, 'by' => $by]);

        return $allow;
    }

    public function disallow(SecurityIpAllow $allow, string $by): void
    {
        $allow->delete();
        $this->forgetAllowlist();
        Log::channel('security')->info('IP removed from allowlist', ['entry' => $allow->ip, 'by' => $by]);
    }

    private function allowlistEntries(): array
    {
        return Cache::rememberForever(self::ALLOW_KEY, function () {
            try {
                return SecurityIpAllow::pluck('ip')->all();
            } catch (Throwable $e) {
                report($e);
                return [];
            }
        });
    }

    private function forgetAllowlist(): void
    {
        Cache::forget(self::ALLOW_KEY);
    }
}
