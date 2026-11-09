<?php

namespace Database\Seeders;

use App\Models\InstagramAccount;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * The five sample accounts the Accounts page was designed around.
 *
 * They mirror the rows the prototype carried in `mock/accounts.ts`, so the table, the three KPIs,
 * and the detail dialog still show the same five states: three connected, one disconnected, and one
 * disconnected account on another platform.
 *
 * Each row carries a Picsum avatar: the table, the account dialog and the Create account step all
 * draw a picture when one exists, and an empty column would leave every sample on the initial
 * letter. `shortcut: avatars need the internet; swap for local files if the demo must work offline`.
 */
class DemoAccountsSeeder extends Seeder
{
    public function run(): void
    {
        $user = User::where('email', 'demo@simedia.test')->first();

        if ($user === null) {
            return;
        }

        $rows = [
            ['sample.newsroom', 'Jakarta', 'simedia-carousel-newsroom', 'instagram', true],
            ['sample.magazine', 'Bandung', 'simedia-single-portal', 'instagram', true],
            ['sample.coastal', 'Belitung', 'simedia-carousel-broadcast', 'instagram', true],
            ['sample.kitchen', 'Semarang', 'simedia-single-halftone', 'instagram', false],
            ['sample.daily', 'Surabaya', 'simedia-single-mono', 'tiktok', false],
        ];

        foreach ($rows as [$handle, $location, $template, $platform, $connected]) {
            InstagramAccount::query()->updateOrCreate(
                ['user_id' => $user->id, 'username' => $handle],
                [
                    'location' => $location,
                    'template_id' => $template,
                    'platform' => $platform,
                    'status' => $connected ? 'connected' : 'disconnected',
                    'external_status' => $connected ? 'active' : null,
                    'profile_picture_url' => 'https://picsum.photos/seed/'.str_replace('.', '-', $handle).'/256/256',
                    'connected_at' => $connected ? now()->subMonth() : null,
                    'last_verified_at' => $connected ? now()->subDay() : null,
                ]
            );
        }
    }
}
