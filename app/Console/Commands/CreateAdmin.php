<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Gives an operator access to the admin report. Promotes an existing account, or creates one with a
 * random password that is printed once. Share that login privately (never in the repository).
 */
#[Signature('admin:create {email} {--name=Reviewer : Name for a new account}')]
#[Description('Create or promote an admin who can open the admin report and Horizon')]
final class CreateAdmin extends Command
{
    public function handle(): int
    {
        $email = (string) $this->argument('email');

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $this->components->error("[{$email}] is not an email address.");

            return self::FAILURE;
        }

        $user = User::query()->where('email', $email)->first();

        if ($user !== null) {
            $user->forceFill(['is_admin' => true])->save();
            $this->components->info("{$email} is now an admin. Their password is unchanged.");

            return self::SUCCESS;
        }

        $password = Str::password(20, symbols: false);
        User::query()->forceCreate([
            'name' => (string) $this->option('name'),
            'email' => $email,
            'password' => $password,
            'email_verified_at' => now(),
            'is_admin' => true,
        ]);

        $this->components->info("Created admin {$email}.");
        $this->line("  Password (shown once): {$password}");

        return self::SUCCESS;
    }
}
