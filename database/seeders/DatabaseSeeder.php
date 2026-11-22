<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\Templates\DefaultTemplateSeeder;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            DemoUserSeeder::class,
            DemoAccountsSeeder::class,
            DemoContentSeeder::class,
            DemoMetricsSeeder::class,
        ]);

        $demo = User::query()->where('email', 'demo@simedia.test')->first();

        if ($demo !== null) {
            app(DefaultTemplateSeeder::class)->ensureSeededFor($demo);
        }
    }
}
