<?php

namespace Tests\Feature\Security;

use App\Models\SecurityIpAllow;
use App\Models\SecurityIpBlock;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class IpFirewallTest extends TestCase
{
    use DatabaseTransactions;

    private const ATTACKER = '203.0.113.10';
    private const OTHER = '198.51.100.20';
    private const CLOUDFLARE_EDGE = '104.16.0.10';

    private string $logPath;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['security.enabled' => true, 'security.automatic_ip_blocks' => true, 'security.general.max' => 120, 'traffic.enabled' => false]);

        $this->logPath = storage_path('logs/security-test-' . uniqid() . '.log');
        config(['logging.channels.security' => ['driver' => 'single', 'path' => $this->logPath, 'level' => 'info']]);
    }

    protected function tearDown(): void
    {
        File::delete($this->logPath);
        parent::tearDown();
    }

    private function fromIp(string $ip, array $headers = []): static
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->withHeaders($headers);
    }

    private function postLogin(string $ip, array $headers = [])
    {
        return $this->fromIp($ip, $headers)->post('/login', ['email' => 'a@b.test', 'password' => 'SuperSecret-123']);
    }

    public function test_requests_one_to_ten_pass_and_the_eleventh_is_blocked(): void
    {
        for ($i = 1; $i <= 10; $i++) {
            $this->assertNotSame(429, $this->postLogin(self::ATTACKER)->status(), "request {$i} should pass");
        }

        $response = $this->postLogin(self::ATTACKER);
        $response->assertStatus(429);
        $this->assertGreaterThan(3500, (int) $response->headers->get('Retry-After'));

        $block = SecurityIpBlock::where('ip', self::ATTACKER)->sole();
        $this->assertSame(60, $block->duration_minutes);
        $this->assertSame('/login', $block->path);
    }

    public function test_a_block_covers_the_whole_site(): void
    {
        for ($i = 0; $i < 11; $i++) {
            $this->postLogin(self::ATTACKER);
        }

        $this->fromIp(self::ATTACKER)->get('/search')->assertStatus(429);
        $this->fromIp(self::ATTACKER)->getJson('/api/v2/products')->assertStatus(429);
    }

    public function test_another_ip_is_unaffected(): void
    {
        for ($i = 0; $i < 11; $i++) {
            $this->postLogin(self::ATTACKER);
        }

        $this->assertNotSame(429, $this->postLogin(self::OTHER)->status());
        $this->assertNotSame(429, $this->fromIp(self::OTHER)->get('/search')->status());
    }

    public function test_unblock_command_lifts_the_block(): void
    {
        for ($i = 0; $i < 11; $i++) {
            $this->postLogin(self::ATTACKER);
        }
        $this->fromIp(self::ATTACKER)->get('/search')->assertStatus(429);

        $this->artisan('security:unblock', ['ip' => self::ATTACKER])->assertSuccessful();

        $this->assertNotSame(429, $this->fromIp(self::ATTACKER)->get('/search')->status());
        $this->assertNotNull(SecurityIpBlock::where('ip', self::ATTACKER)->sole()->unblocked_at);
    }

    public function test_a_second_block_within_24_hours_lasts_24_hours(): void
    {
        for ($i = 0; $i < 11; $i++) {
            $this->postLogin(self::ATTACKER);
        }
        $this->artisan('security:unblock', ['ip' => self::ATTACKER]);

        for ($i = 0; $i < 11; $i++) {
            $this->postLogin(self::ATTACKER);
        }

        $latest = SecurityIpBlock::where('ip', self::ATTACKER)->latest('id')->first();
        $this->assertSame(60 * 24, $latest->duration_minutes);
        $this->assertStringStartsWith('Repeat:', $latest->reason);
    }

    public function test_other_sensitive_endpoints_are_counted(): void
    {
        foreach (['/subscribers', '/checkout/apply-coupon-code', '/send-otp', '/password/email'] as $path) {
            Cache::flush();
            for ($i = 0; $i < 10; $i++) {
                $this->fromIp(self::ATTACKER)->post($path);
            }
            $this->fromIp(self::ATTACKER)->post($path)->assertStatus(429);
            $this->artisan('security:unblock', ['ip' => self::ATTACKER]);
        }
    }

    public function test_general_pages_get_429_without_a_long_block(): void
    {
        config(['security.general.max' => 5]);

        for ($i = 1; $i <= 5; $i++) {
            $this->assertNotSame(429, $this->fromIp(self::ATTACKER)->get('/search')->status());
        }
        $response = $this->fromIp(self::ATTACKER)->get('/search');
        $response->assertStatus(429);
        $this->assertLessThanOrEqual(60, (int) $response->headers->get('Retry-After'));
        $this->assertSame(0, SecurityIpBlock::where('ip', self::ATTACKER)->count());
    }

    public function test_static_files_are_not_counted(): void
    {
        config(['security.general.max' => 3]);

        for ($i = 0; $i < 10; $i++) {
            $this->assertNotSame(429, $this->fromIp(self::ATTACKER)->get('/assets/css/missing-' . $i . '.css')->status());
        }
    }

    public function test_allowlisted_ip_is_never_blocked(): void
    {
        SecurityIpAllow::create(['ip' => '203.0.113.0/24', 'note' => 'test']);

        for ($i = 0; $i < 15; $i++) {
            $this->assertNotSame(429, $this->postLogin(self::ATTACKER)->status());
        }
        $this->assertSame(0, SecurityIpBlock::count());
    }

    public function test_cloudflare_connecting_ip_is_used_and_cloudflare_is_never_blocked(): void
    {
        $viaCloudflare = ['CF-Connecting-IP' => self::ATTACKER];
        for ($i = 0; $i < 11; $i++) {
            $this->postLogin(self::CLOUDFLARE_EDGE, $viaCloudflare);
        }

        $this->assertSame(1, SecurityIpBlock::where('ip', self::ATTACKER)->count());
        $this->assertSame(0, SecurityIpBlock::where('ip', self::CLOUDFLARE_EDGE)->count());
        // Another visitor arriving through the same Cloudflare edge still gets in.
        $this->assertNotSame(429, $this->postLogin(self::CLOUDFLARE_EDGE, ['CF-Connecting-IP' => self::OTHER])->status());
    }

    public function test_headers_from_a_direct_visitor_are_ignored(): void
    {
        $spoof = ['CF-Connecting-IP' => '192.0.2.99', 'X-Forwarded-For' => '192.0.2.98'];
        for ($i = 0; $i < 11; $i++) {
            $this->postLogin(self::ATTACKER, $spoof);
        }

        $this->assertSame(1, SecurityIpBlock::where('ip', self::ATTACKER)->count());
        $this->assertSame(0, SecurityIpBlock::whereIn('ip', ['192.0.2.99', '192.0.2.98'])->count());
    }

    public function test_client_ip_behind_tunnel_and_ingress(): void
    {
        // Cloudflare Tunnel -> nginx ingress -> app: both internal hops are private.
        $headers = ['X-Forwarded-For' => '192.0.2.50, ' . self::ATTACKER . ', 10.42.0.7'];
        for ($i = 0; $i < 11; $i++) {
            $this->postLogin('10.42.0.9', $headers);
        }

        $this->assertSame(1, SecurityIpBlock::where('ip', self::ATTACKER)->count());
        $this->assertSame(0, SecurityIpBlock::whereIn('ip', ['192.0.2.50', '10.42.0.9', '10.42.0.7'])->count());
    }

    public function test_block_log_never_contains_the_password(): void
    {
        for ($i = 0; $i < 11; $i++) {
            $this->postLogin(self::ATTACKER);
        }

        $log = File::get($this->logPath);
        $this->assertStringContainsString('IP blocked', $log);
        $this->assertStringContainsString(self::ATTACKER, $log);
        $this->assertStringNotContainsString('SuperSecret-123', $log);
    }

    public function test_admin_can_see_and_unblock_but_staff_cannot(): void
    {
        for ($i = 0; $i < 11; $i++) {
            $this->postLogin(self::ATTACKER);
        }

        $admin = User::where('user_type', 'admin')->firstOrFail();
        $this->withSession([\App\Services\Security\TwoFactor::SESSION_KEY => $admin->id]);
        $this->actingAs($admin)->fromIp(self::OTHER)->get(route('security.ip.index'))
            ->assertOk()->assertSee(self::ATTACKER);
        $this->actingAs($admin)->fromIp(self::OTHER)
            ->post(route('security.ip.unblock'), ['ip' => self::ATTACKER])->assertRedirect();
        $this->assertNotSame(429, $this->fromIp(self::ATTACKER)->get('/search')->status());

        $staff = User::forceCreate([
            'name' => 'Staff test', 'email' => 'staff-' . uniqid() . '@test.local',
            'password' => bcrypt('x'), 'user_type' => 'staff', 'email_verified_at' => now(),
        ]);
        $this->withSession([\App\Services\Security\TwoFactor::SESSION_KEY => $staff->id]);
        $this->actingAs($staff)->fromIp(self::OTHER)->get(route('security.ip.index'))->assertForbidden();
    }
}
