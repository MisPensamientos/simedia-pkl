<?php

namespace Database\Seeders;

use App\Enums\ContentAspect;
use App\Enums\ContentStatus;
use App\Enums\ContentType;
use App\Enums\PublicationState;
use App\Enums\VersionSource;
use App\Models\Content;
use App\Models\InstagramAccount;
use App\Models\Schedule;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Sample content: published posts with a publication row each, and a few drafts to work on.
 *
 * This replaces what `mock/content.ts` used to carry, so the Content page's strip, grid, tabs, and
 * filters still have something to show once the mock modules are deleted.
 */
class DemoContentSeeder extends Seeder
{
    public function run(): void
    {
        $user = User::where('email', 'demo@simedia.test')->first();

        if ($user === null) {
            return;
        }

        $accounts = InstagramAccount::query()
            ->where('user_id', $user->id)
            ->orderBy('id')
            ->get();

        if ($accounts->isEmpty()) {
            return;
        }

        $published = [
            ['Harbour market at first light', 'Carousel', 5, '2026-10-31T09:10:00Z'],
            ['The rice terraces after the rain', 'Single Image', 1, '2026-10-30T07:25:00Z'],
            ['A coop that pays in cash', 'Carousel', 4, '2026-10-29T04:00:00Z'],
            ['Fishermen turn to seaweed', 'Single Image', 1, '2026-10-28T06:30:00Z'],
            ['The waste bank in numbers', 'Carousel', 5, '2026-10-27T02:45:00Z'],
            ['Night market, four stalls', 'Single Image', 1, '2026-10-26T08:00:00Z'],
            ['Ferry schedule changes', 'Single Image', 1, '2026-10-25T05:15:00Z'],
            ['A school rebuilds its library', 'Carousel', 3, '2026-10-24T03:20:00Z'],
            ['Coffee prices hold steady', 'Single Image', 1, '2026-10-23T09:40:00Z'],
            ['Coastal clean-up, second year', 'Carousel', 4, '2026-10-22T01:05:00Z'],
            ['The bridge reopens early', 'Single Image', 1, '2026-10-21T06:50:00Z'],
            ['Village clinics get a van', 'Single Image', 1, '2026-10-20T04:30:00Z'],
        ];

        foreach ($published as $index => [$title, $type, $slides, $at]) {
            $account = $accounts[$index % $accounts->count()];
            $content = $this->content($user, $account->id, $title, $type, $slides, $at, ContentStatus::Published);

            $schedule = new Schedule;
            $schedule->forceFill([
                'user_id' => $user->id,
                'content_id' => $content->id,
                'instagram_account_id' => $account->id,
                'state' => PublicationState::Published,
                'mode' => 'now',
                'created_at' => $at,
                'updated_at' => $at,
            ])->save();
        }

        $drafts = [
            ['Perubaan rute', 'Carousel', 3, '2026-11-01T03:00:00Z'],
            ['Koperasi nelayan', 'Carousel', 4, '2026-11-01T01:30:00Z'],
            ['Pekan literasi', 'Carousel', 3, '2026-10-31T10:00:00Z'],
            ['Irigasi tetes', 'Carousel', 3, '2026-10-31T06:20:00Z'],
            ['Bank sampah', 'Carousel', 4, '2026-10-30T09:10:00Z'],
            ['Layanan jawa', 'Single Image', 1, '2026-10-30T02:00:00Z'],
            ['Gambar Ai 1', 'Single Image', 1, '2026-10-29T08:00:00Z'],
            ['Pasar pagi', 'Single Image', 1, '2026-10-28T07:00:00Z'],
        ];

        foreach ($drafts as $index => [$title, $type, $slides, $at]) {
            $account = $accounts[$index % $accounts->count()];
            $this->content($user, $account->id, $title, $type, $slides, $at, ContentStatus::Draft);
        }
    }

    /**
     * One content row with its first version and its target.
     */
    private function content(
        User $user,
        int $accountId,
        string $title,
        string $type,
        int $slides,
        string $at,
        ContentStatus $status
    ): Content {
        $isCarousel = $type === 'Carousel';
        $slideUrls = array_map(fn (int $i): string => $this->picture($title, $i), range(0, $slides - 1));

        $content = new Content;
        $content->forceFill([
            'user_id' => $user->id,
            'title' => $title,
            'content_type' => ContentType::from($type),
            'aspect' => ContentAspect::Portrait,
            'status' => $status,
            // Real photographs so the sample looks like something an operator saved; the seam in
            // `TemplateSlide` only shows on a picture, never on a flat block.
            'media_url' => $slideUrls[0],
            'draft_ready_at' => now(),
            'created_at' => $at,
            'updated_at' => $at,
        ])->save();

        $version = $content->versions()->create([
            'label' => 'Versi User #1',
            'source' => VersionSource::User,
            'headline' => $title,
            'caption' => 'A sample caption for '.$title.'.',
            'hashtags' => ['#sample', '#simedia'],
            'slide_headlines' => $isCarousel ? array_fill(0, $slides, $title) : null,
            'slide_bodies' => $isCarousel ? array_fill(0, $slides, 'A short explanation for this slide.') : null,
            'slide_media_urls' => $isCarousel ? $slideUrls : null,
            'user_edited' => true,
            'created_at' => $at,
            'updated_at' => $at,
        ]);

        $content->forceFill(['selected_version_id' => $version->id])->save();

        $content->targets()->create([
            'instagram_account_id' => $accountId,
            'template_id' => $isCarousel ? 'simedia-carousel-newsroom' : 'simedia-single-portal',
            'media_urls' => $slideUrls,
        ]);

        return $content;
    }

    /**
     * A stable 4:5 photograph per draft and slide.
     *
     * Picsum needs no key and returns the same picture for the same seed, so a reseed keeps the
     * sample looking the way an audit screenshot saw it. `shortcut: needs the internet; swap for
     * local files if the demo must work offline`.
     */
    private function picture(string $title, int $slide): string
    {
        $seed = strtolower(preg_replace('/[^a-z0-9]+/i', '-', $title));

        return 'https://picsum.photos/seed/'.trim((string) $seed, '-').'-'.$slide.'/1080/1350';
    }
}
