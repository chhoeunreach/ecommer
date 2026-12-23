<?php

namespace Tests\Feature\Security;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TurnstileTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config([
            'security.enabled' => false,
            'security.turnstile.site_key' => 'site-test',
            'security.turnstile.secret_key' => 'secret-test',
            'logging.channels.security' => ['driver' => 'single', 'path' => storage_path('logs/security-test.log')],
        ]);
    }

    private function login(array $extra = [])
    {
        return $this->from('/users/login')->post('/login', array_merge(
            ['email' => 'nobody@test.local', 'password' => 'Wrong-pass-1'], $extra));
    }

    public function test_missing_token_is_rejected_without_calling_cloudflare(): void
    {
        Http::fake();
        $this->login()->assertSessionHasErrors('turnstile');
        Http::assertNothingSent();
    }

    public function test_failed_token_is_rejected(): void
    {
        Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => false, 'error-codes' => ['invalid-input-response']])]);
        $this->login(['cf-turnstile-response' => 'bad'])->assertSessionHasErrors('turnstile');
    }

    public function test_valid_token_reaches_the_login_controller(): void
    {
        Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => true])]);
        $response = $this->login(['cf-turnstile-response' => 'good']);
        $response->assertSessionDoesntHaveErrors('turnstile');
        Http::assertSent(fn ($r) => $r['secret'] === 'secret-test' && $r['response'] === 'good');
    }

    public function test_cloudflare_unreachable_fails_closed(): void
    {
        Http::fake(fn () => throw new ConnectionException('timeout'));
        $this->login(['cf-turnstile-response' => 'x'])->assertSessionHasErrors('turnstile');
    }

    public function test_json_requests_get_422(): void
    {
        Http::fake();
        $this->postJson('/login', ['email' => 'a@b.c', 'password' => 'x'])->assertStatus(422);
    }

    public function test_disabled_when_keys_missing(): void
    {
        config(['security.turnstile.secret_key' => null]);
        Http::fake();
        $this->login()->assertSessionDoesntHaveErrors('turnstile');
        Http::assertNothingSent();
    }

    public function test_password_is_not_flashed_back(): void
    {
        Http::fake();
        $this->login();
        $this->assertArrayNotHasKey('password', session()->getOldInput());
    }
}
