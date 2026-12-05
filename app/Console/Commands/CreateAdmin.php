<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Date;

class CreateAdmin extends Command
{
    protected $signature = 'admin:create {email} {name?}';

    protected $description = 'Create an operator account, or promote an existing account to operator';

    public function handle(): int
    {
        $user = User::query()->firstOrNew(['email' => $this->argument('email')]);

        if (! $user->exists) {
            $password = $this->secret('Password');

            if (! is_string($password) || $password === '') {
                $this->error('A new account needs a password.');

                return self::FAILURE;
            }

            $user->forceFill([
                'name' => $this->argument('name') ?? $this->ask('Name'),
                'password' => $password,
                'email_verified_at' => Date::now(),
            ]);
        }

        $user->forceFill(['is_admin' => true])->save();

        $this->info("{$user->email} is an operator.");

        return self::SUCCESS;
    }
}
