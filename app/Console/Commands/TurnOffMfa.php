<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Mfa;
use Illuminate\Console\Command;

/** The way back in when the only administrator has lost the phone and the backup codes. */
class TurnOffMfa extends Command
{
    protected $signature = 'mfa:off {email : The email address the user signs in with}';

    protected $description = 'Turn off MFA for one user';

    public function handle(): int
    {
        $user = User::where('email', $this->argument('email'))->first();
        if (! $user) {
            $this->error('No user has that email address.');

            return self::FAILURE;
        }
        Mfa::turnOff($user);
        // Done outside the screens, so always an alert.
        \App\Support\AccountHistory::record("Turned off MFA for {$user->name} with the mfa:off command", $user, true);
        $this->info("MFA is off for {$user->name}.");

        return self::SUCCESS;
    }
}
