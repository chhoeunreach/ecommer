<?php

namespace App\Services\Security;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Confirms a request claiming to be Googlebot really comes from Google:
 * the IP's reverse DNS name must end in a Google domain, and that name must
 * resolve back to the same IP. Results are cached per IP.
 */
class GooglebotVerifier
{
    public function claimsGooglebot(?string $userAgent): bool
    {
        return $userAgent !== null && stripos($userAgent, 'Googlebot') !== false;
    }

    public function isGenuine(string $ip): bool
    {
        $cfg = config('security.googlebot');
        if (! ($cfg['enabled'] ?? false)) {
            return false;
        }

        return Cache::remember('secfw:googlebot:' . $ip, now()->addHours($cfg['cache_hours']), function () use ($ip, $cfg) {
            $host = $this->reverse($ip);
            if ($host === null || ! Str::endsWith(strtolower($host), $cfg['host_suffixes'])) {
                return false;
            }

            return in_array($ip, $this->forward($host), true);
        });
    }

    protected function reverse(string $ip): ?string
    {
        $host = @gethostbyaddr($ip);

        return ($host === false || $host === $ip) ? null : rtrim($host, '.');
    }

    protected function forward(string $host): array
    {
        $ips = [];
        foreach ([DNS_A, DNS_AAAA] as $type) {
            foreach (@dns_get_record($host, $type) ?: [] as $record) {
                $ips[] = $record['ip'] ?? $record['ipv6'] ?? null;
            }
        }

        return array_values(array_filter($ips));
    }
}
