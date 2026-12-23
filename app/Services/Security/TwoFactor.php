<?php

namespace App\Services\Security;

use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/**
 * TOTP two-factor authentication for admin and staff accounts.
 * Secrets and recovery codes are stored encrypted with APP_KEY.
 */
class TwoFactor
{
    public const SESSION_KEY = 'two_factor_passed_user';
    public const SETUP_SECRET_KEY = 'two_factor_setup_secret';

    public function __construct(private Google2FA $engine)
    {
    }

    public static function enforced(): bool
    {
        return (bool) config('security.two_factor.enforce', true);
    }

    public static function requiredFor(?User $user): bool
    {
        return $user !== null && in_array($user->user_type, ['admin', 'staff'], true);
    }

    public function isEnabled(User $user): bool
    {
        return ! empty($user->two_factor_secret) && ! empty($user->two_factor_confirmed_at);
    }

    public function passed(User $user): bool
    {
        return (int) session(self::SESSION_KEY) === (int) $user->id;
    }

    public function markPassed(User $user): void
    {
        session()->regenerate();
        session([self::SESSION_KEY => $user->id]);
    }

    public function generateSecret(): string
    {
        return $this->engine->generateSecretKey(32);
    }

    public function qrSvg(User $user, string $secret): string
    {
        $issuer = config('security.two_factor.issuer') ?: config('app.name');
        $url = $this->engine->getQRCodeUrl($issuer, $user->email ?: (string) $user->phone, $secret);
        $writer = new Writer(new ImageRenderer(new RendererStyle(200, 1), new SvgImageBackEnd()));

        return $writer->writeString($url);
    }

    /** Verify a 6-digit code; each code is accepted only once per user (replay protection). */
    public function verifyCode(string $secret, string $code, ?int $userId = null): bool
    {
        $code = preg_replace('/\s+/', '', $code);
        if (! preg_match('/^\d{6}$/', $code)) {
            return false;
        }
        if (! $this->engine->verifyKey($secret, $code, 1)) {
            return false;
        }
        if ($userId !== null) {
            // add() returns false if the key already exists => code already used.
            return Cache::add('2fa:used:' . $userId . ':' . $code, 1, 120);
        }

        return true;
    }

    public function secretOf(User $user): ?string
    {
        return $user->two_factor_secret ? Crypt::decryptString($user->two_factor_secret) : null;
    }

    /** @return string[] plain recovery codes, to be shown once */
    public function enable(User $user, string $secret): array
    {
        $codes = $this->newRecoveryCodes();
        $user->forceFill([
            'two_factor_secret' => Crypt::encryptString($secret),
            'two_factor_recovery_codes' => Crypt::encryptString(json_encode(array_map(fn ($c) => hash('sha256', $c), $codes))),
            'two_factor_confirmed_at' => now(),
        ])->save();

        return $codes;
    }

    public function useRecoveryCode(User $user, string $code): bool
    {
        if (! $user->two_factor_recovery_codes) {
            return false;
        }
        $hash = hash('sha256', strtoupper(trim($code)));
        $hashes = json_decode(Crypt::decryptString($user->two_factor_recovery_codes), true) ?: [];
        foreach ($hashes as $i => $stored) {
            if (hash_equals($stored, $hash)) {
                unset($hashes[$i]);
                $user->forceFill(['two_factor_recovery_codes' => Crypt::encryptString(json_encode(array_values($hashes)))])->save();

                return true;
            }
        }

        return false;
    }

    public function disable(User $user): void
    {
        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();
    }

    /** @return string[] */
    private function newRecoveryCodes(): array
    {
        return collect(range(1, 8))->map(fn () => strtoupper(Str::random(5) . '-' . Str::random(5)))->all();
    }
}
