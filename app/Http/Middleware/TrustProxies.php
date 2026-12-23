<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Illuminate\Http\Middleware\TrustProxies as Middleware;

class TrustProxies extends Middleware
{
    /**
     * Only our own proxies (Cloudflare Tunnel, nginx ingress, docker, all on
     * private addresses) and Cloudflare's edge are trusted for X-Forwarded-*.
     *
     * This used to be '*'. That kept X-Forwarded-Proto working (https links,
     * no mixed content), but it also let any visitor choose their own IP by
     * sending X-Forwarded-For, which would defeat IP rate limiting. Private
     * ranges still cover the ingress hop, so HTTPS detection is unchanged.
     * If the ingress turns out to use another range, add it with
     * SECURITY_TRUSTED_PROXIES; "*" there restores the old behaviour.
     *
     * @var array|string|null
     */
    protected $proxies;

    protected function proxies()
    {
        $trusted = config('security.trusted_proxies', []);
        if (in_array('*', $trusted, true)) {
            return '*';
        }

        return array_values(array_unique(array_merge($trusted, config('security.cloudflare_ranges', []))));
    }

    /**
     * The headers that should be used to detect proxies.
     *
     * Deliberately excludes HEADER_X_FORWARDED_PORT: ingress-nginx forwards
     * its own internal listening port (80, plain HTTP) via X-Forwarded-Port,
     * which reflects the ingress<->pod hop, not the real public port (443,
     * terminated at Cloudflare and invisible to the origin). Trusting it
     * made every generated URL come out as "https://host:80/...".
     *
     * @var int
     */
    protected $headers =
    Request::HEADER_X_FORWARDED_FOR |
    Request::HEADER_X_FORWARDED_HOST |
    Request::HEADER_X_FORWARDED_PROTO |
    Request::HEADER_X_FORWARDED_AWS_ELB;
}
