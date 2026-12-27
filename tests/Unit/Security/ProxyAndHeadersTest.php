<?php

namespace Tests\Unit\Security;

use App\Http\Middleware\SecurityHeaders;
use App\Support\Security\ClientIp;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class ProxyAndHeadersTest extends TestCase
{
    public function test_appended_peer_stops_direct_origin_ip_spoofing(): void
    {
        $request = Request::create('/', 'GET', [], [], [], [
            'REMOTE_ADDR' => '127.0.0.1',
            'HTTP_X_FORWARDED_FOR' => '1.1.1.1, 198.51.100.9',
            'HTTP_CF_CONNECTING_IP' => '1.1.1.1',
        ]);
        $this->assertSame('198.51.100.9', ClientIp::resolve($request));
    }

    public function test_cloudflare_chain_resolves_visitor_ip(): void
    {
        $request = Request::create('/', 'GET', [], [], [], [
            'REMOTE_ADDR' => '127.0.0.1',
            'HTTP_X_FORWARDED_FOR' => '198.51.100.9, 104.16.0.10',
            'HTTP_CF_CONNECTING_IP' => '198.51.100.9',
        ]);
        $this->assertSame('198.51.100.9', ClientIp::resolve($request));
    }

    public function test_hsts_requires_https_and_explicit_configuration(): void
    {
        config(['traffic.hsts_max_age' => 300]);
        $middleware = new SecurityHeaders;
        $next = fn () => new Response('ok');
        $http = $middleware->handle(Request::create('http://example.test'), $next);
        $https = $middleware->handle(Request::create('https://example.test'), $next);
        $this->assertFalse($http->headers->has('Strict-Transport-Security'));
        $this->assertSame('max-age=300', $https->headers->get('Strict-Transport-Security'));
    }
}
