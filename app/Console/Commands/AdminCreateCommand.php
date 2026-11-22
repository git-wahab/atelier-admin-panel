<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * The only way an admin account comes into being, alongside an existing admin
 * creating one. There is no self-service registration.
 */
#[Signature('admin:create {--name=} {--email=} {--password=}')]
#[Description('Create an admin user')]
class AdminCreateCommand extends Command
{
    public function handle(): int
    {
        $name = $this->option('name') ?: text('Name', required: true);
        // Lower-cased for the reason `StaffRequest` lower-cases it: sign-in
        // looks the address up with an exact match, so an account stored with
        // a capital in it cannot be signed in to by typing it as everybody does.
        $email = Str::lower(trim($this->option('email') ?: text('Email address', required: true)));

        // --password exists so staging can be provisioned without a terminal.
        // Prefer the prompt where there is one: an argument is visible in the
        // shell history and in the process list.
        $password = $this->option('password') ?: password('Password', required: true);

        $validator = Validator::make(
            ['name' => $name, 'email' => $email, 'password' => $password],
            [
                'name' => ['required', 'string', 'max:120'],
                'email' => ['required', 'email', 'max:190', 'unique:users,email'],
                'password' => ['required', 'string', 'min:12'],
            ],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->components->error($error);
            }

            return self::FAILURE;
        }

        $user = User::query()->create([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'is_active' => true,
        ]);

        $this->components->info("Admin [{$user->email}] created.");

        return self::SUCCESS;
    }
}
