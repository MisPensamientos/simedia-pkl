<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Templates\DefaultTemplateSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

class CreateUser extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'users:create
        {--name= : Full name of the operator}
        {--username= : Unique username for sign-in (defaults to email prefix)}
        {--email= : Unique email address for sign-in}
        {--password= : Password (min 8 characters; prompted securely when omitted)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create an operator user account and seed its default templates';

    /**
     * Execute the console command.
     */
    public function handle(DefaultTemplateSeeder $templates): int
    {
        $name = trim((string) ($this->option('name') ?: $this->ask('Name')));
        $email = strtolower(trim((string) ($this->option('email') ?: $this->ask('Email'))));
        $defaultUsername = preg_replace('/[^a-z0-9._-]+/', '', strtolower((string) strtok($email, '@'))) ?: '';
        $usernameInput = $this->option('username') !== null
            ? (string) $this->option('username')
            : ($this->option('email') !== null ? $defaultUsername : (string) $this->ask('Username', $defaultUsername));
        $username = strtolower(trim($usernameInput));
        $password = (string) ($this->option('password') ?: $this->secret('Password (min 8 characters)'));

        $validator = Validator::make(
            ['name' => $name, 'username' => $username !== '' ? $username : null, 'email' => $email, 'password' => $password],
            [
                'name' => ['required', 'string', 'max:255'],
                'username' => ['nullable', 'string', 'max:64', 'regex:/^[a-z0-9._-]+$/', 'unique:users,username'],
                'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
                'password' => ['required', 'string', 'min:8'],
            ],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $user = new User([
            'name' => $name,
            'username' => $username !== '' ? $username : null,
            'email' => $email,
            'password' => $password,
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        $templates->ensureSeededFor($user);

        $this->info("User created: {$user->email} (username: {$user->username}, id: {$user->id}, composio_user_id: {$user->composio_user_id})");

        return self::SUCCESS;
    }
}
