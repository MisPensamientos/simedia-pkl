<?php

namespace Database\Seeders;

use App\Models\InstagramAccount;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * The sample accounts the Accounts page was designed around.
 *
 * The first three mirror the rows the prototype carried in `mock/accounts.ts`, each with content of
 * its own. Seven more were added so the Create account step's fixed frame and location label can be
 * checked against a list that scrolls; those seven intentionally start without posts. Every row is
 * connected and names a different province, so every row is selectable and the subtitle is never
 * the same twice.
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
            ['sample.business', 'Banten', 'simedia-single-portal', 'instagram', true],
            ['sample.culture', 'DI Yogyakarta', 'simedia-portal-pine', 'instagram', true],
            ['sample.horizon', 'Jawa Tengah', 'simedia-portal-ink', 'instagram', true],
            ['sample.metro', 'Jawa Timur', 'simedia-portal-ember', 'instagram', true],
            ['sample.politics', 'Bali', 'simedia-single-halftone', 'instagram', true],
            ['sample.sports', 'Sumatera Utara', 'simedia-single-mono', 'instagram', true],
            ['sample.tech', 'Sulawesi Selatan', 'simedia-carousel-evening', 'instagram', true],
            ['sample.aceh', 'Aceh', 'simedia-portal-pine', 'instagram', true],
            ['sample.sumbar', 'Sumatera Barat', 'simedia-single-halftone', 'instagram', true],
            ['sample.riau', 'Riau', 'simedia-carousel-newsroom', 'instagram', true],
            ['sample.jambi', 'Jambi', 'simedia-single-mono', 'instagram', true],
            ['sample.sumsel', 'Sumatera Selatan', 'simedia-carousel-broadcast', 'instagram', true],
            ['sample.lampung', 'Lampung', 'simedia-portal-ink', 'instagram', true],
            ['sample.kalbar', 'Kalimantan Barat', 'simedia-single-portal', 'instagram', true],
            ['sample.kaltim', 'Kalimantan Timur', 'simedia-carousel-evening', 'instagram', true],
            ['sample.ntb', 'Nusa Tenggara Barat', 'simedia-portal-ember', 'instagram', true],
            ['sample.papua', 'Papua', 'simedia-single-mono', 'instagram', true],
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
