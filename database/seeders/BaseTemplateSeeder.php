<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\Templates\DefaultTemplateSeeder;
use Illuminate\Database\Seeder;

class BaseTemplateSeeder extends Seeder
{
    /**
     * Ensure every user owns all missing base templates without overwriting edits.
     */
    public function run(): void
    {
        $seeder = app(DefaultTemplateSeeder::class);

        User::query()->chunkById(100, function ($users) use ($seeder): void {
            foreach ($users as $user) {
                $seeder->restoreMissingFor($user);

                if ($user->default_templates_seeded_at === null) {
                    $user->forceFill(['default_templates_seeded_at' => now()])->save();
                }
            }
        });
    }
}
