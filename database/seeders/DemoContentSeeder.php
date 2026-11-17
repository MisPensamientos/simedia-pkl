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
 * Fifty published posts with a publication row each, plus ten drafts.
 *
 * Every post is written against its account's own template, and the picture is only the source
 * material: `ContentPreview` draws the template with the post's headline, category and handle over
 * it. The pictures come from Picsum, which needs no key and returns the same photograph for the same
 * seed, so a reseed keeps the sample looking the way an audit screenshot saw it.
 *
 * The drafts exist so the Content strip, the Drafts tab and Schedule's waiting list are not empty;
 * they carry no publication and therefore no metrics.
 *
 * `shortcut: pictures need the internet; swap for local files if the demo must work offline`.
 */
class DemoContentSeeder extends Seeder
{
    /**
     * Fifty published posts and ten drafts. The gaps are two days apart so the 90-day analytics
     * window has a rising and falling history instead of one flat spike.
     *
     * @var list<string>
     */
    private const TOPICS = [
        'Harbour market at first light',
        'The rice terraces after the rain',
        'A coop that pays in cash',
        'Fishermen turn to seaweed',
        'The waste bank in numbers',
        'Pasar pagi di tepi sungai',
        'Irigasi tetes masuk desa',
        'Sekolah lapang cuaca',
        'Bank sampah unit baru',
        'Jalur angkutan berubah',
        'Panen raya di pesisir',
        'Koperasi nelayan tumbuh',
        'Literasi digital warga',
        'Embung kecil yang menolong',
        'Kebun bibit bersama',
        'Penerangan jalan desa',
        'Pasar ikan kembali ramai',
        'Ancaman kabut asap',
        'Rel kereta barang',
        'Air bersih untuk dusun',
    ];

    public function run(): void
    {
        $user = User::where('email', 'demo@simedia.test')->first();

        if ($user === null) {
            return;
        }

        $accounts = InstagramAccount::query()
            ->where('user_id', $user->id)
            ->where('status', 'connected')
            ->orderBy('id')
            ->get();

        if ($accounts->isEmpty()) {
            return;
        }

        $topics = self::TOPICS;

        for ($index = 0; $index < 50; $index++) {
            $account = $accounts[$index % $accounts->count()];
            $title = $topics[$index % count($topics)];
            $type = $index % 3 === 0 ? 'Single Image' : 'Carousel';
            $slides = $type === 'Carousel' ? 3 + ($index % 3) : 1;
            // Two days between posts: the 90-day chart has a shape, and the Content page has
            // enough history to paginate.
            $at = now()->subDays(1 + $index * 2)->startOfHour();
            $aspect = [ContentAspect::Portrait, ContentAspect::Square, ContentAspect::Wide][$index % 3];
            $content = $this->content($user, $account, $title, $type, $slides, $at, ContentStatus::Published, $aspect);

            $schedule = new Schedule;
            $schedule->forceFill([
                'user_id' => $user->id,
                'content_id' => $content->id,
                'instagram_account_id' => $account->id,
                'state' => PublicationState::Published,
                'mode' => 'now',
                // Without `published_at` the grid falls back to `updated_at`, which reshuffles the
                // dates the moment a row is touched.
                'published_at' => $at,
                'created_at' => $at,
                'updated_at' => $at,
            ])->save();
        }

        for ($index = 0; $index < 10; $index++) {
            $account = $accounts[$index % $accounts->count()];
            $title = $topics[$index % count($topics)].' (draft)';
            $type = $index % 2 === 0 ? 'Carousel' : 'Single Image';
            $slides = $type === 'Carousel' ? 3 : 1;
            $at = now()->subDays($index)->startOfHour();
            $this->content($user, $account, $title, $type, $slides, $at, ContentStatus::Draft, ContentAspect::Portrait);
        }
    }

    /**
     * One content row with its first version and its target.
     */
    private function content(
        User $user,
        InstagramAccount $account,
        string $title,
        string $type,
        int $slides,
        \DateTimeInterface $at,
        ContentStatus $status,
        ContentAspect $aspect
    ): Content {
        $isCarousel = $type === 'Carousel';
        $slideUrls = array_map(fn (int $i): string => $this->picture($title, $i, $aspect), range(0, $slides - 1));

        $content = new Content;
        $content->forceFill([
            'user_id' => $user->id,
            'title' => $title,
            'content_type' => ContentType::from($type),
            'aspect' => $aspect,
            'status' => $status,
            // Real photographs so the sample looks like something an operator saved; the seam in
            // `TemplateSlide` only shows on a picture, never on a flat block.
            'media_url' => $slideUrls[0],
            'draft_ready_at' => $at,
            'created_at' => $at,
            'updated_at' => $at,
        ])->save();

        $version = $content->versions()->create([
            'label' => 'Versi User #1',
            'source' => VersionSource::User,
            'headline' => $title,
            'caption' => 'A sample caption for '.$title.'.',
            'hashtags' => ['#sample', '#simedia'],
            // The template draws these three, so they are what makes the sample read as a post.
            'supporting_text' => 'A short opening from the newsroom for '.$title.'.',
            'cover_category' => 'NEWS',
            'cover_handle' => $account->username,
            'slide_headlines' => $isCarousel ? array_fill(0, $slides, $title) : null,
            'slide_bodies' => $isCarousel ? array_fill(0, $slides, 'A short explanation for this slide.') : null,
            'slide_media_urls' => $isCarousel ? $slideUrls : null,
            'user_edited' => true,
            'created_at' => $at,
            'updated_at' => $at,
        ]);

        $content->forceFill(['selected_version_id' => $version->id])->save();

        $content->targets()->create([
            'instagram_account_id' => $account->id,
            // The account's own design, the same pair the wizard saves; a template guessed from the
            // content type would draw a carousel on an account that chose a single-image frame.
            'template_id' => $account->template_id,
            'media_urls' => $slideUrls,
        ]);

        return $content;
    }

    /**
     * A stable 4:5 photograph per post and slide.
     */
    private function picture(string $title, int $slide, ContentAspect $aspect): string
    {
        $seed = strtolower(preg_replace('/[^a-z0-9]+/i', '-', $title));
        [$width, $height] = match ($aspect) {
            ContentAspect::Square => [1080, 1080],
            ContentAspect::Wide => [1600, 900],
            ContentAspect::Reels => [1080, 1920],
            ContentAspect::Portrait => [1080, 1350],
        };

        return 'https://picsum.photos/seed/'.trim((string) $seed, '-').'-'.$slide.'/'.$width.'/'.$height;
    }
}
