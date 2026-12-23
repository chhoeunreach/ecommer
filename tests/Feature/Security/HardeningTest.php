<?php

namespace Tests\Feature\Security;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class HardeningTest extends TestCase
{
    use DatabaseTransactions;

    private string $logPath;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['security.enabled' => false]);
        $this->logPath = storage_path('logs/security-test-' . uniqid() . '.log');
        config(['logging.channels.security' => ['driver' => 'single', 'path' => $this->logPath, 'level' => 'info']]);
    }

    protected function tearDown(): void
    {
        File::delete($this->logPath);
        parent::tearDown();
    }

    public function test_security_headers_are_sent(): void
    {
        $response = $this->get('/users/login');
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString("frame-ancestors 'self'", $response->headers->get('Content-Security-Policy-Report-Only'));
        $this->assertFalse($response->headers->has('Content-Security-Policy'), 'CSP must stay report-only for now');
    }

    public function test_session_cookie_is_lax_and_secure_in_production(): void
    {
        $this->assertSame('lax', config('session.same_site'));
        $this->assertTrue(config('session.http_only'));

        $response = $this->get('/users/login');
        $cookie = collect($response->headers->getCookies())->first(fn ($c) => $c->getName() === config('session.cookie'));
        $this->assertSame('lax', $cookie->getSameSite());

        config(['session.secure' => true]);
        $cookie = collect($this->get('/users/login')->headers->getCookies())->first(fn ($c) => $c->getName() === config('session.cookie'));
        $this->assertTrue($cookie->isSecure());
    }

    public function test_sitemap_is_real_xml_and_does_not_leak_server_path(): void
    {
        $response = $this->get('/sitemap.xml');
        $response->assertOk();
        $this->assertStringStartsWith('application/xml', $response->headers->get('Content-Type'));
        $body = $response->getContent();
        $this->assertStringNotContainsString(base_path(), $body);
        $xml = simplexml_load_string($body);
        $this->assertNotFalse($xml, 'sitemap must be valid XML');
        $this->assertGreaterThan(0, count($xml->url));
    }

    public function test_csp_report_endpoint_accepts_reports_without_csrf(): void
    {
        $report = ['csp-report' => [
            'document-uri' => 'https://example.test/cart?token=secret',
            'violated-directive' => 'script-src',
            'blocked-uri' => 'https://evil.test/x.js',
        ]];
        $this->call('POST', '/csp-report', [], [], [], ['CONTENT_TYPE' => 'application/csp-report'], json_encode($report))
            ->assertNoContent();

        $log = File::get($this->logPath);
        $this->assertStringContainsString('evil.test', $log);
        $this->assertStringNotContainsString('token=secret', $log, 'query strings must not be logged');
    }

    public function test_sweetalert_is_self_hosted(): void
    {
        $html = $this->get('/users/login')->getContent();
        $this->assertStringNotContainsString('cdn.jsdelivr.net/npm/sweetalert2', $html);
        $this->assertFileExists(public_path('vendor-pinned/sweetalert2-11.26.28/sweetalert2.all.min.js'));
    }
}
