<?php

namespace Tests\Unit\Security;

use App\Http\Middleware\CommerceRateLimit;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\RateLimiter;
use Illuminate\Cache\Repository;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class CommerceRateLimitTest extends TestCase
{
    private CommerceRateLimit $middleware;

    protected function setUp(): void
    {
        parent::setUp();
        $this->middleware = new CommerceRateLimit(new RateLimiter(new Repository(new ArrayStore)));
        config(['traffic.enabled' => true, 'traffic.profiles.search.max' => 2]);
    }

    private function send(string $path, string $ip = '198.51.100.9', ?int $userId = null): Response
    {
        $request = Request::create($path, 'GET', [], [], [], ['REMOTE_ADDR' => $ip, 'HTTP_ACCEPT' => 'application/json']);
        $request->setUserResolver(fn () => $userId ? new class($userId) {
            public function __construct(private int $id) {}
            public function getAuthIdentifier() { return $this->id; }
        } : null);
        return $this->middleware->handle($request, fn () => new Response('ok'));
    }

    public function test_limit_returns_retry_header_and_other_ip_can_continue(): void
    {
        $this->assertSame(200, $this->send('/search')->getStatusCode());
        $this->assertSame(200, $this->send('/search')->getStatusCode());
        $limited = $this->send('/search');
        $this->assertSame(429, $limited->getStatusCode());
        $this->assertGreaterThan(0, (int) $limited->headers->get('Retry-After'));
        $this->assertStringContainsString('no-store', $limited->headers->get('Cache-Control'));
        $this->assertSame(200, $this->send('/search', '198.51.100.10')->getStatusCode());
        $this->assertSame(200, $this->send('/product/example')->getStatusCode());
    }

    public function test_users_sharing_ip_have_separate_buckets_and_identity_survives_ip_change(): void
    {
        $this->send('/search', userId: 1);
        $this->send('/search', userId: 1);
        $this->assertSame(429, $this->send('/search', '198.51.100.10', 1)->getStatusCode());
        $this->assertSame(200, $this->send('/search', userId: 2)->getStatusCode());
    }

    public function test_expiration_and_rollback(): void
    {
        $this->send('/search');
        $this->send('/search');
        $this->travel(61)->seconds();
        $this->assertSame(200, $this->send('/search')->getStatusCode());
        config(['traffic.enabled' => false]);
        for ($i = 0; $i < 5; $i++) {
            $this->assertSame(200, $this->send('/search')->getStatusCode());
        }
    }

    public function test_callback_is_not_matched_by_checkout_bucket(): void
    {
        config(['traffic.profiles.checkout.max' => 0]);
        $this->assertSame(200, $this->send('/payhere/checkout/notify')->getStatusCode());
    }
}
