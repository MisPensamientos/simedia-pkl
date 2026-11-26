<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class ListUsers extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'users:list';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'List all operator user accounts';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $users = User::query()
            ->orderBy('id')
            ->get(['id', 'name', 'username', 'email', 'created_at']);

        if ($users->isEmpty()) {
            $this->info('No users found.');

            return self::SUCCESS;
        }

        $this->table(
            ['ID', 'Name', 'Username', 'Email', 'Created At'],
            $users->map(static fn (User $user): array => [
                $user->id,
                $user->name,
                $user->username ?? '-',
                $user->email,
                $user->created_at?->toDateTimeString() ?? '-',
            ])->all(),
        );

        return self::SUCCESS;
    }
}
