<?php

namespace App\Console\Commands;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * Public registration is disabled; accounts are created from the CLI.
 */
#[Signature('user:create {--name=} {--email=} {--password=}')]
#[Description('Create a user account that can log in to the application')]
class CreateUser extends Command
{
    use PasswordValidationRules, ProfileValidationRules;

    public function handle(): int
    {
        $input = [
            'name' => $this->option('name') ?: text('Name', required: true),
            'email' => mb_strtolower(trim((string) ($this->option('email') ?: text('Email', required: true)))),
            'password' => $this->option('password') ?: password('Password', required: true),
        ];
        $input['password_confirmation'] = $input['password'];

        $validator = Validator::make($input, [
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->components->error($error);
            }

            return self::FAILURE;
        }

        $user = User::create([
            'name' => $input['name'],
            'email' => $input['email'],
            'password' => $input['password'],
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        $this->components->info("User [{$user->email}] created.");

        return self::SUCCESS;
    }
}
