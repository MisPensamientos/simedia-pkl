<?php

namespace Database\Seeders;

use App\Models\InstagramAccount;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * The sample accounts the Accounts page was designed around.
 *
 * They mirror the rows the prototype carried in `mock/accounts.ts`, so the table, the three KPIs,
 * and the detail dialog still show the same states: three connected accounts, each with content of
 * its own. Two further rows (a disconnected phone and a TikTok account) were removed: they never
 * had a draft or a post, so they only padded the table with rows nothing could be done with.
 *
 * `location` is a province from `config/regions.php`, not a city. The reference-post refresh reads
 * that column as a province name and finds nothing for "Jakarta" or "Bandung", so the seeded rows
 * name DKI Jakarta and Jawa Barat instead.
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
            ['sample.newsroom', 'DKI Jakarta', 'simedia-carousel-newsroom', 'instagram', true],
            ['sample.magazine', 'Jawa Barat', 'simedia-single-portal', 'instagram', true],
            ['sample.coastal', 'Kepulauan Bangka Belitung', 'simedia-carousel-broadcast', 'instagram', true],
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
