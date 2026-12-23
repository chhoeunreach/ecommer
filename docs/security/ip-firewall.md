# IP firewall

Global middleware `App\Http\Middleware\IpFirewall`, configured in `config/security.php`.

## Rules

| Traffic | Limit | Over the limit |
|---|---|---|
| Sensitive endpoints: login, register, password reset, OTP, coupon, newsletter (`security.sensitive.routes`) | 10 requests / minute / IP | IP blocked from the **whole site** for 1 hour; a second block within 24 hours lasts 24 hours. HTTP 429. |
| Everything else | 120 requests / minute / IP | HTTP 429 until the minute is over. No block. |
| Static files (css, js, images, fonts) | not counted | — |
| `security.exempt_paths` (payment callbacks) | not counted | — |
| Allowlisted IPs, Cloudflare edge IPs | not counted, never blocked | — |
| Verified Googlebot (reverse + forward DNS) | skips the general limit | — |

A normal visit to the homepage makes 7 PHP requests (page + 6 AJAX sections).

## Real client IP

`App\Support\Security\ClientIp` peels `X-Forwarded-For` only while the hop is one
of our own proxies (private/loopback ranges, plus `SECURITY_TRUSTED_PROXIES`).
`CF-Connecting-IP` is believed only when the hop reaching us is a Cloudflare edge
address (`security.cloudflare_ranges`). A visitor who reaches the origin directly
cannot choose their IP with either header.

`App\Http\Middleware\TrustProxies` trusts the same set, so `$request->ip()` is
correct everywhere in the app (orders, logs).

Cloudflare's ranges change rarely; refresh them from https://www.cloudflare.com/ips/
when Cloudflare announces a change.

## Payment callbacks

Only add a gateway's callback path to `security.exempt_paths` after checking that
its controller verifies the callback's signature or re-queries the gateway's API.
An exempt path is never rate limited, so an unverified one is an open door.

## Operating it

- Admin page: **System → IP Firewall** (`/admin/security/ip-firewall`), super admin only.
  Shows blocked IPs, reason and time, has Unblock, and manages the allowlist.
- Locked out: on the server, `php artisan security:unblock YOUR_IP --allow`.
  Also `--list` and `--all`.
- Log: `storage/logs/security-YYYY-MM-DD.log` (90 days). Never contains request input.
- Turn it off without a deploy: `SECURITY_FIREWALL_ENABLED=false` then `php artisan config:clear`.
- Counters live in the cache. Use Redis in production (`CACHE_DRIVER=redis`) so all
  PHP workers share them.

## Known trade-off

Mobile carriers put many customers behind one shared IP (CGNAT). 10 login attempts a
minute from one carrier IP could block real customers for an hour. Watch the admin
page after launch; raise `SECURITY_SENSITIVE_MAX` if real customers are being blocked.
