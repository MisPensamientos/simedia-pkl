<?php

namespace Database\Seeders;

use App\Enums\NewsScope;
use App\Models\NewsItem;
use Illuminate\Database\Seeder;

/**
 * Sample articles for local work.
 *
 * `news:refresh` is the real source, but it needs the publishers to be reachable. A fresh checkout
 * with no network would otherwise open Create on an empty picker, so this writes the same shape
 * from static copy. The URLs point at `example.test`, which makes them obviously sample data.
 */
class DemoNewsSeeder extends Seeder
{
    public function run(): void
    {
        $rows = [
            ['national', null, 'Kompas', 'City bus service extends to five more districts', 'The expanded routes add five districts and target full operation by the start of next quarter.', 'National', 'https://example.test/news/bus-service'],
            ['national', null, 'Detik', 'Rail operator adds overnight services on two lines', 'The added departures cover the two busiest lines and run through the night.', 'National', 'https://example.test/news/overnight-services'],
            ['national', null, 'Kumparan', 'Coastal provinces agree on a shared ferry timetable', 'One timetable replaces separate schedules and keeps crossings aligned across ports.', 'National', 'https://example.test/news/ferry-timetable'],
            ['national', null, 'Narasi TV', 'Farmers group tests drip irrigation on dry land', 'Drip irrigation saves water and raises yields on land that used to depend on rain.', 'National', 'https://example.test/news/drip-irrigation'],
            ['national', null, 'Kompas', 'Regional hospital adds mental health consultations', 'The new service offers scheduled consultations and referrals from nearby clinics.', 'National', 'https://example.test/news/mental-health'],
            ['national', null, 'Detik', 'Household survey moves to online forms this year', 'Households can fill the survey online, with paper forms still available on request.', 'National', 'https://example.test/news/household-survey'],
            ['local', 'loc-jakarta', 'Kompas', 'Local fishers co-op starts digital catch records', 'Digital records make catch tracing and member payouts easier to follow.', 'Jakarta', 'https://example.test/news/fishers-coop'],
            ['local', 'loc-jakarta', 'Kumparan', 'New footpath links the market to the riverbank', 'The paved path shortens the walk from the market to the riverbank by ten minutes.', 'Jakarta', 'https://example.test/news/riverbank-footpath'],
            ['local', 'loc-bandung', 'Detik', 'High school runs a literacy week with a mobile library', 'The week brings a mobile library and writing workshops to students.', 'Bandung', 'https://example.test/news/literacy-week'],
            ['local', 'loc-bandung', 'Narasi TV', 'District library opens a weekend reading room', 'The reading room opens on Saturdays and lends books to families across the district.', 'Bandung', 'https://example.test/news/weekend-reading-room'],
            ['local', 'loc-surabaya', 'Kompas', 'Neighbourhood waste bank reports more households this term', 'Household sorting programmes at the neighbourhood level brought in new members.', 'Surabaya', 'https://example.test/news/waste-bank'],
            ['local', 'loc-surabaya', 'Detik', 'Neighbourhood clinic extends its evening hours', 'The clinic now stays open until eight on weekdays to reach patients after work.', 'Surabaya', 'https://example.test/news/clinic-evening-hours'],
        ];

        foreach ($rows as $index => [$scope, $locationId, $source, $title, $summary, $category, $url]) {
            NewsItem::query()->updateOrCreate(
                ['url' => $url],
                [
                    'scope' => $scope === 'national' ? NewsScope::National : NewsScope::Local,
                    'location_id' => $locationId,
                    'source' => $source,
                    'title' => $title,
                    'summary' => $summary,
                    // No sample art: the picker and the wizard draw their own frames without a photo.
                    'image_url' => null,
                    'published_at' => now('Asia/Makassar')->subHours(6 + $index * 7),
                    'category' => $category,
                    'is_breaking' => false,
                ]
            );
        }
    }
}
