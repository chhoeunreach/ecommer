<?php

namespace App\Services\Security;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Server-side verification of Cloudflare Turnstile tokens.
 * https://developers.cloudflare.com/turnstile/get-started/server-side-validation/
 */
class Turnstile
{
    public function enabled(): bool
    {
        return filled(config('security.turnstile.site_key')) && filled(config('security.turnstile.secret_key'));
    }

    public function siteKey(): ?string
    {
        return config('security.turnstile.site_key');
    }

    /**
     * True only when Cloudflare confirms the token. Fails closed: if
     * Cloudflare cannot be reached the form is refused, not let through.
     */
    public function verify(?string $token, ?string $ip): bool
    {
        if (! is_string($token) || $token === '' || strlen($token) > 2048) {
            return false;
        }

        try {
            $response = Http::asForm()
                ->timeout((int) config('security.turnstile.timeout', 5))
                ->post(config('security.turnstile.verify_url'), array_filter([
                    'secret' => config('security.turnstile.secret_key'),
                    'response' => $token,
                    'remoteip' => $ip,
                ]));

            $ok = $response->successful() && $response->json('success') === true;
            if (! $ok) {
                Log::channel('security')->notice('Turnstile rejected', [
                    'ip' => $ip,
                    'errors' => $response->json('error-codes'),
                ]);
            }

            return $ok;
        } catch (Throwable $e) {
            Log::channel('security')->error('Turnstile unreachable', ['ip' => $ip, 'error' => $e->getMessage()]);
            return false;
        }
    }
}
