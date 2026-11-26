<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class UpdateUser extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'users:update
        {email? : Current email address or username of the user to update}
        {--name= : New full name}
        {--username= : New unique username}
        {--email= : New unique email address}
        {--password= : New password (min 8 characters)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Update an operator user account (name, username, email, or password) while keeping its data and Composio identity';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $identifier = strtolower(trim((string) ($this->argument('email') ?: $this->ask('Current email or username'))));
        $user = User::query()
            ->where('email', $identifier)
            ->orWhere('username', $identifier)
            ->first();

        if ($user === null) {
            $this->error("User not found: {$identifier}");

            return self::FAILURE;
        }

        $hasFlags = $this->option('name') !== null
            || $this->option('username') !== null
            || $this->option('email') !== null
            || $this->option('password') !== null;

        $name = $this->option('name') !== null
            ? trim((string) $this->option('name'))
            : ($hasFlags ? '' : trim((string) $this->ask('New name (leave blank to keep current)', '')));

        $newUsername = $this->option('username') !== null
            ? strtolower(trim((string) $this->option('username')))
            : ($hasFlags ? '' : strtolower(trim((string) $this->ask('New username (leave blank to keep current)', ''))));

        $newEmail = $this->option('email') !== null
            ? strtolower(trim((string) $this->option('email')))
            : ($hasFlags ? '' : strtolower(trim((string) $this->ask('New email (leave blank to keep current)', ''))));

        $password = $this->option('password') !== null
            ? (string) $this->option('password')
            : ($hasFlags ? '' : (string) $this->secret('New password (min 8 characters, leave blank to keep current)'));

        $payload = [];
        $rules = [];

        if ($name !== '') {
            $payload['name'] = $name;
            $rules['name'] = ['required', 'string', 'max:255'];
        }

        if ($newUsername !== '') {
            $payload['username'] = $newUsername;
            $rules['username'] = ['required', 'string', 'max:64', 'regex:/^[a-z0-9._-]+$/', Rule::unique('users', 'username')->ignore($user->id)];
        }

        if ($newEmail !== '') {
            $payload['email'] = $newEmail;
            $rules['email'] = ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)];
        }

        if ($password !== '') {
            $payload['password'] = $password;
            $rules['password'] = ['required', 'string', 'min:8'];
        }

        if ($payload === []) {
            $this->info('No changes provided.');

            return self::SUCCESS;
        }

        $validator = Validator::make($payload, $rules);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $user->fill($payload)->save();

        $this->info("User updated: {$user->email} (username: {$user->username}, id: {$user->id}, name: {$user->name})");

        return self::SUCCESS;
    }
}
