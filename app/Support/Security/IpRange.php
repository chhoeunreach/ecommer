<?php

namespace App\Support\Security;

use Symfony\Component\HttpFoundation\IpUtils;

class IpRange
{
    /**
     * Whether $ip is inside any of the given addresses or CIDR ranges.
     */
    public static function contains(?string $ip, array $ranges): bool
    {
        if (! self::isValid($ip) || $ranges === []) {
            return false;
        }

        return IpUtils::checkIp($ip, $ranges);
    }

    public static function isValid(?string $ip): bool
    {
        return is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP) !== false;
    }

    /**
     * A single address, or a CIDR range such as 203.0.113.0/24.
     */
    public static function isValidEntry(?string $entry): bool
    {
        if (! is_string($entry) || $entry === '') {
            return false;
        }

        if (! str_contains($entry, '/')) {
            return self::isValid($entry);
        }

        [$address, $bits] = explode('/', $entry, 2);
        if (! self::isValid($address) || ! ctype_digit($bits)) {
            return false;
        }

        $max = str_contains($address, ':') ? 128 : 32;

        return (int) $bits >= 0 && (int) $bits <= $max;
    }
}
