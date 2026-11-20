<?php

namespace Database\Seeders;

use App\Models\InstagramAccount;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * The sample accounts the Accounts page was designed around.
 *
 * One connected demo account keeps the seeded content and account picker focused. The account
 * still names a valid province, because the reference-post refresh and local news edition read that
 * column as a province.
 *
 * `location` is a province from `config/regions.php`, not a city. The reference-post refresh reads
 * that column as a province name and finds nothing for "Jakarta" or "Bandung", so the seeded rows
 * name DKI Jakarta instead.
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
