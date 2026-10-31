<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DemoUserSeeder extends Seeder
{
    /**
     * Create the demo account used to sign in locally.
     */
    public function run(): void
    {
        User::firstOrCreate(
            ['email' => 'demo@simedia.test'],
            ['name' => 'Demo simedia', 'password' => Hash::make('password')],
        );
    }
}
