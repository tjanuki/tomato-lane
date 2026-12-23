<?php

namespace App\Console\Commands;

use App\Actions\Fortify\CreateNewUser;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

class CreateUser extends Command
{
    protected $signature = 'app:create-user {email} {--name= : Defaults to the part of the address before the @}';

    protected $description = 'Create a verified account with the default board, for when registration is closed.';

    public function handle(CreateNewUser $create): int
    {
        $email = (string) $this->argument('email');

        try {
            $user = $create->create([
                'name' => $this->option('name') ?? strstr($email, '@', true) ?: $email,
                'email' => $email,
                'password' => $this->secret('Password'),
                'password_confirmation' => $this->secret('Repeat the password'),
            ]);
        } catch (ValidationException $e) {
            foreach ($e->validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $user->markEmailAsVerified();
        $this->info("Created {$user->email}.");

        return self::SUCCESS;
    }
}
