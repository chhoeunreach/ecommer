<?php

namespace App\Console\Commands;

use App\Models\SecurityIpBlock;
use App\Services\Security\IpBlocker;
use App\Support\Security\IpRange;
use Illuminate\Console\Command;

/**
 * Lift IP blocks from the server, e.g. after blocking yourself:
 *   php artisan security:unblock 203.0.113.7
 *   php artisan security:unblock 203.0.113.7 --allow --note="My office"
 *   php artisan security:unblock --all
 *   php artisan security:unblock --list
 */
class SecurityUnblock extends Command
{
    protected $signature = 'security:unblock
        {ip? : The IP address to unblock}
        {--all : Unblock every currently blocked IP}
        {--list : Only list currently blocked IPs}
        {--allow : Also add the IP to the allowlist so it is never blocked again}
        {--note= : Note for the allowlist entry}';

    protected $description = 'Unblock IP addresses blocked by the IP firewall';

    public function handle(IpBlocker $blocker): int
    {
        if ($this->option('list')) {
            $rows = SecurityIpBlock::active()->orderByDesc('blocked_until')->get(['ip', 'reason', 'blocked_until']);
            $this->table(['IP', 'Reason', 'Blocked until'], $rows->map(fn ($b) => [$b->ip, $b->reason, $b->blocked_until])->all());
            return self::SUCCESS;
        }

        if ($this->option('all')) {
            $ips = SecurityIpBlock::active()->distinct()->pluck('ip');
            foreach ($ips as $ip) {
                $blocker->unblock($ip, 'artisan');
            }
            $this->info("Unblocked {$ips->count()} IP(s).");
            return self::SUCCESS;
        }

        $ip = (string) $this->argument('ip');
        if (! IpRange::isValid($ip)) {
            $this->error('Give a valid IP address, or use --all / --list.');
            return self::INVALID;
        }

        $count = $blocker->unblock($ip, 'artisan');
        $this->info($count > 0 ? "Unblocked {$ip}." : "{$ip} had no active block (cache cleared anyway).");

        if ($this->option('allow')) {
            $blocker->allow($ip, $this->option('note') ?: 'Added from artisan', 'artisan');
            $this->info("{$ip} added to the allowlist.");
        }

        return self::SUCCESS;
    }
}
