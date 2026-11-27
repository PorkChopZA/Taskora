<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/**
 * Platform administrators are created only from the console, never through the web (ADR-6).
 */
#[Signature('taskora:create-platform-admin {--name= : Full name} {--email= : Email address used to sign in}')]
#[Description('Create a platform administrator, or promote an existing user to one')]
class CreatePlatformAdmin extends Command
{
    public const MIN_PASSWORD_LENGTH = 12;

    public function handle(): int
    {
        $email = mb_strtolower(trim((string) ($this->option('email') ?? $this->ask('Email address'))));

        if (Validator::make(['email' => $email], ['email' => ['required', 'email', 'max:255']])->fails()) {
            $this->error('Enter a valid email address.');

            return self::FAILURE;
        }

        $existing = User::where('email', $email)->first();

        if ($existing) {
            $existing->forceFill(['is_platform_admin' => true])->save();
            $this->info("{$existing->email} already has an account. It is now a platform administrator, and its password is unchanged.");

            return self::SUCCESS;
        }

        $name = trim((string) ($this->option('name') ?? $this->ask('Full name')));
        $password = (string) $this->secret('Password (at least '.self::MIN_PASSWORD_LENGTH.' characters)');
        $confirmation = (string) $this->secret('Confirm the password');

        $validator = Validator::make(
            ['name' => $name, 'password' => $password, 'password_confirmation' => $confirmation],
            [
                'name' => ['required', 'string', 'max:255'],
                'password' => ['required', 'confirmed', Password::min(self::MIN_PASSWORD_LENGTH)],
            ],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $user = new User(['name' => $name, 'email' => $email, 'password' => $password]);
        $user->forceFill(['is_platform_admin' => true, 'email_verified_at' => now()])->save();

        $this->info("Created platform administrator {$user->email}.");

        return self::SUCCESS;
    }
}
