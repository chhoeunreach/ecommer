<?php

namespace App\Support\Security;

use Illuminate\Http\Request;

/**
 * Works out the visitor's real IP behind Cloudflare.
 *
 * Starting from the TCP peer, hops are peeled off X-Forwarded-For only while
 * the current hop is one of our own proxies (config security.trusted_proxies).
 * The first hop that is not ours is the client, unless it is a Cloudflare edge
 * address, in which case Cloudflare's CF-Connecting-IP header names the
 * client. A visitor who reaches the origin directly cannot spoof either
 * header, because their own address is the first untrusted hop.
 */
class ClientIp
{
    public static function resolve(Request $request): string
    {
        $peer = (string) $request->server('REMOTE_ADDR', '');
        $trusted = config('security.trusted_proxies', []);
        $cloudflare = config('security.cloudflare_ranges', []);

        $candidate = $peer;
        if (IpRange::contains($peer, $trusted)) {
            $hops = array_reverse(self::forwardedFor($request));
            foreach ($hops as $hop) {
                $candidate = $hop;
                if (! IpRange::contains($hop, $trusted)) {
                    break;
                }
            }
        }

        if (IpRange::contains($candidate, $cloudflare)) {
            $connecting = trim((string) $request->headers->get('CF-Connecting-IP', ''));
            if (IpRange::isValid($connecting)) {
                return $connecting;
            }
        }

        return IpRange::isValid($candidate) ? $candidate : ($peer !== '' ? $peer : '0.0.0.0');
    }

    /**
     * Valid addresses from X-Forwarded-For, left to right.
     */
    private static function forwardedFor(Request $request): array
    {
        $header = (string) $request->headers->get('X-Forwarded-For', '');
        $ips = [];
        foreach (explode(',', $header) as $part) {
            $part = trim($part);
            if (IpRange::isValid($part)) {
                $ips[] = $part;
            }
        }

        return $ips;
    }
}
