<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Services\Security\TwoFactor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class TwoFactorTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['security.enabled' => false, 'security.two_factor.enforce' => true]);
        config(['logging.channels.security' => ['driver' => 'single', 'path' => storage_path('logs/security-test.log')]]);
    }

    private function makeUser(string $type): User
    {
        $user = new User();
        $user->forceFill([
            'name' => '2FA Test ' . $type,
            'email' => uniqid('tfa_') . '@test.local',
            'password' => Hash::make('Secret-12345'),
            'user_type' => $type,
            'email_verified_at' => now(),
        ])->save();

        return $user;
    }

    private function enrol(User $user): array
    {
        $secret = app(Google2FA::class)->generateSecretKey(32);
        $codes = app(TwoFactor::class)->enable($user, $secret);

        return [$secret, $codes];
    }

    private function currentCode(string $secret): string
    {
        return app(Google2FA::class)->getCurrentOtp($secret);
    }

    public function test_admin_without_2fa_can_access_dashboard_without_a_code(): void
    {
        $this->actingAs($this->makeUser('admin'))->get('/admin')->assertOk();
    }

    public function test_enrolled_admin_can_access_dashboard_without_a_code(): void
    {
        $admin = $this->makeUser('admin');
        $this->enrol($admin);

        $this->actingAs($admin)->get('/admin')->assertOk();
        $this->assertFalse(app(TwoFactor::class)->passed($admin));
    }

    public function test_staff_is_also_forced(): void
    {
        $this->actingAs($this->makeUser('staff'))->get('/admin')->assertRedirect(route('admin.2fa.setup'));
    }

    public function test_customer_cannot_open_2fa_pages(): void
    {
        $this->actingAs($this->makeUser('customer'))->get('/admin-2fa/setup')->assertNotFound();
    }

    public function test_setup_page_then_confirm_enables_2fa_and_shows_recovery_codes(): void
    {
        $admin = $this->makeUser('admin');
        $this->actingAs($admin)->get('/admin-2fa/setup')->assertOk()->assertSee('<svg', false);
        $secret = session(TwoFactor::SETUP_SECRET_KEY);
        $this->assertNotEmpty($secret);

        $this->post('/admin-2fa/setup', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertNull($admin->fresh()->two_factor_confirmed_at);

        $this->post('/admin-2fa/setup', ['code' => $this->currentCode($secret)])
            ->assertOk()->assertSee('recovery codes');
        $fresh = $admin->fresh();
        $this->assertNotNull($fresh->two_factor_confirmed_at);
        $this->assertNotSame($secret, $fresh->two_factor_secret, 'secret must be stored encrypted');

        $this->get('/admin')->assertOk();
    }

    public function test_enrolled_staff_must_pass_challenge_after_login(): void
    {
        $admin = $this->makeUser('staff');
        [$secret] = $this->enrol($admin);

        $this->actingAs($admin)->get('/admin')->assertRedirect(route('admin.2fa.challenge'));
        $this->post('/admin-2fa/challenge', ['code' => '123456'])->assertSessionHasErrors('code');
        $this->get('/admin')->assertRedirect(route('admin.2fa.challenge'));

        $this->post('/admin-2fa/challenge', ['code' => $this->currentCode($secret)])->assertRedirect();
        $this->get('/admin')->assertOk();
    }

    public function test_a_code_cannot_be_replayed(): void
    {
        $admin = $this->makeUser('admin');
        [$secret] = $this->enrol($admin);
        $code = $this->currentCode($secret);
        $service = app(TwoFactor::class);

        $this->assertTrue($service->verifyCode($secret, $code, $admin->id));
        $this->assertFalse($service->verifyCode($secret, $code, $admin->id));
    }

    public function test_recovery_code_works_once(): void
    {
        $admin = $this->makeUser('admin');
        [, $codes] = $this->enrol($admin);

        $this->actingAs($admin)->post('/admin-2fa/challenge', ['recovery_code' => $codes[0]])->assertRedirect();
        $this->get('/admin')->assertOk();

        session()->forget(TwoFactor::SESSION_KEY);
        $this->post('/admin-2fa/challenge', ['recovery_code' => $codes[0]])->assertSessionHasErrors('code');
    }

    public function test_reset_command_removes_2fa(): void
    {
        $admin = $this->makeUser('admin');
        $this->enrol($admin);

        $this->artisan('security:2fa-reset', ['email' => $admin->email])
            ->expectsConfirmation("Reset 2FA for user #{$admin->id} (admin)?", 'yes')
            ->assertSuccessful();
        $this->assertNull($admin->fresh()->two_factor_secret);
    }

    public function test_enforcement_can_be_switched_off_for_rollback(): void
    {
        config(['security.two_factor.enforce' => false]);
        $this->actingAs($this->makeUser('admin'))->get('/admin')->assertOk();
    }
}
