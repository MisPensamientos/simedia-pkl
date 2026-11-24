<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class DeleteUser extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'users:delete
        {email? : Email address of the user to delete}
        {--force : Skip confirmation prompt}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Permanently delete an operator user account';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $email = strtolower(trim((string) ($this->argument('email') ?: $this->ask('Email of the user to delete'))));
        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            $this->error("User not found: {$email}");

            return self::FAILURE;
        }

        if (! $this->option('force')) {
            $confirmed = $this->confirm(
                "Permanently delete {$user->email} (id: {$user->id}) and its related workspace data?",
                false,
            );

            if (! $confirmed) {
                $this->info('Cancelled. User was not deleted.');

                return self::SUCCESS;
            }
        }

        $id = $user->id;
        $deletedEmail = $user->email;
        $user->delete();

        $this->info("User deleted: {$deletedEmail} (id: {$id})");

        return self::SUCCESS;
    }
}
