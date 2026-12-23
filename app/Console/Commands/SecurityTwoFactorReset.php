<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Security\TwoFactor;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class SecurityTwoFactorReset extends Command
{
    protected $signature = 'security:2fa-reset {email : Email of the admin/staff who lost their phone}';

    protected $description = 'Remove 2FA from an account so it must enrol again at next login';

    public function handle(TwoFactor $twoFactor): int
    {
        $user = User::where('email', $this->argument('email'))->first();
        if (! $user) {
            $this->error('User not found.');

            return self::FAILURE;
        }
        if (! $this->confirm("Reset 2FA for user #{$user->id} ({$user->user_type})?", true)) {
            return self::FAILURE;
        }
        $twoFactor->disable($user);
        Log::channel('security')->warning('2FA reset from console', ['user_id' => $user->id]);
        $this->info('2FA reset. The user must set it up again at next admin login.');

        return self::SUCCESS;
    }
}
