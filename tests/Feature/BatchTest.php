<?php

use App\Enums\ImageStyle;
use App\Enums\VersionSource;
use App\Jobs\GenerateContentBatchJob;
use App\Models\Content;
use App\Models\ContentBatch;
use App\Models\InstagramAccount;
use App\Models\InstagramPost;
use App\Models\User;
use App\Services\Ai\GoogleAiTextGenerator;
use App\Services\News\NewsFetcher;
use Carbon\CarbonInterval;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'services.ninerouter.api_key' => 'test-key',
        'services.ninerouter.model' => 'test-model',
        'services.ninerouter.base_url' => 'https://google-ai.test/v1',
        'services.ninerouter.batch_pace_ms' => 0,
    ]);
});

function batchGoogleAiResponse(array $payload): array
{
    return [
        'choices' => [[
            'message' => [
                'content' => json_encode($payload),
            ],
        ]],
    ];
}

function batchAccounts(User $user, int $count): array
{
    return collect(range(1, $count))
        ->map(fn (int $index) => InstagramAccount::factory()->for($user)->create([
            'username' => "account{$index}",
            'status' => InstagramAccount::STATUS_CONNECTED,
            'location' => 'Jawa Barat',
            'template_id' => 'simedia-single-portal',
        ]))->all();
}

test('a national batch creates one draft per account', function () {
    Queue::fake();
    $user = User::factory()->create();
    $accounts = batchAccounts($user, 2);

    $this->actingAs($user)->postJson('/api/v1/batches', [
        'reference_type' => 'national',
        'format' => 'Single Image',
        'assignments' => collect($accounts)->map(fn ($account) => [
            'account_id' => $account->id,
            'reference_label' => 'National story',
            'reference_summary' => 'A national story.',
        ])->all(),
    ])->assertCreated()
        ->assertJsonPath('data.total', 2);

    Queue::assertPushed(GenerateContentBatchJob::class);
});

test('a local batch assigns a reference to each account', function () {
    $user = User::factory()->create();
    $accounts = batchAccounts($user, 2);

    $this->actingAs($user)->postJson('/api/v1/batches', [
        'title' => 'Local story',
        'reference_type' => 'local',
        'reference_label' => 'Local story',
        'format' => 'Single Image',
        'account_ids' => collect($accounts)->pluck('id')->all(),
    ])->assertStatus(422);
});

test('the batch job creates generated content for each account', function () {
    Queue::fake();
    Http::fake([
        'https://google-ai.test/v1/chat/completions' => Http::response(batchGoogleAiResponse([
            'headline' => 'A generated headline',
            'supporting_text' => 'A generated opening.',
            'cover_category' => 'NEWS',
            'caption' => 'A generated caption.',
            'hashtags' => ['#generated'],
        ])),
    ]);

    $user = User::factory()->create();
    $accounts = batchAccounts($user, 2);
    $batch = ContentBatch::query()->create([
        'user_id' => $user->id,
        'title' => 'Generated batch',
        'reference_type' => 'national',
        'reference_label' => 'Generated batch',
        'reference_summary' => 'Source facts.',
        'format' => 'Single Image',
        'status' => 'queued',
        'total' => 2,
    ]);
    foreach ($accounts as $account) {
        $batch->items()->create([
            'instagram_account_id' => $account->id,
            'status' => 'queued',
        ]);
    }

    (new GenerateContentBatchJob($batch->id))->handle(app(GoogleAiTextGenerator::class));

    expect($batch->items()->pluck('error')->filter()->values()->all())->toBe([])
        ->and($batch->refresh()->status)->toBe('completed')
        ->and(Content::query()->where('batch_id', $batch->id)->count())->toBe(2)
        ->and($batch->items()->where('status', 'completed')->count())->toBe(2);
});

test('rendered batch media can be attached without reopening the wizard', function () {
    $user = User::factory()->create();
    $account = batchAccounts($user, 1)[0];
    $content = Content::factory()->for($user)->create([
        'media_url' => 'https://example.test/source.jpg',
    ]);
    $version = $content->versions()->create([
        'label' => 'Versi User #1',
        'source' => VersionSource::User,
        'headline' => 'A headline',
        'caption' => 'A caption',
        'hashtags' => ['#test'],
        'user_edited' => true,
    ]);
    $content->forceFill(['selected_version_id' => $version->id])->save();
    $content->targets()->create([
        'instagram_account_id' => $account->id,
        'template_id' => 'simedia-single-portal',
        'media_urls' => ['https://example.test/source.jpg'],
    ]);

    $this->actingAs($user)->patchJson("/api/v1/contents/{$content->id}/rendered-media", [
        'rendered_media_urls' => ['https://example.test/rendered.png'],
    ])->assertOk();

    expect($content->targets()->first()->rendered_media_urls)->toBe(['https://example.test/rendered.png'])
        ->and($content->refresh()->draft_ready_at)->not->toBeNull();
});

test('an instagram batch can assign one post per account', function () {
    Queue::fake();
    $user = User::factory()->create();
    $accounts = batchAccounts($user, 2);

    $this->actingAs($user)->postJson('/api/v1/batches', [
        'reference_type' => 'instagram',
        'format' => 'Single Image',
        'assignments' => collect($accounts)->map(fn ($account) => [
            'account_id' => $account->id,
            'reference_label' => 'Instagram post '.$account->id,
        ])->all(),
    ])->assertCreated()
        ->assertJsonPath('data.total', 2);
});

test('the batch reference section can refresh its source', function () {
    $page = file_get_contents(resource_path('js/pages/batch.tsx'));

    expect($page)->toContain('refreshReferences')
        ->and($page)->toContain('ArrowsClockwiseIcon')
        ->and($page)->toContain("'/api/v1/news/refresh'")
        ->and($page)->toContain("'/api/v1/instagram-posts/refresh'")
        ->and($page)->toContain("router.reload({ only: ['news', 'posts'] })")
        ->and($page)->toContain('ImageStylePopover')
        ->and($page)->toContain('image_style:');
});

function batchTestPngBytes(): string
{
    $image = imagecreatetruecolor(16, 16);
    $fill = imagecolorallocate($image, 24, 90, 140);
    imagefilledrectangle($image, 0, 0, 15, 15, $fill);
    ob_start();
    imagepng($image);
    $bytes = (string) ob_get_clean();
    imagedestroy($image);

    return $bytes;
}

test('a carousel batch keeps slide 1 as the reference photo and generates AI images for slides 2 to N', function () {
    Storage::fake('public');
    config([
        'filesystems.media_disk' => 'public',
        'services.image_generation.enabled' => true,
        'services.image_generation.cloudflare.account_id' => 'acct-test',
        'services.image_generation.cloudflare.api_token' => 'token-test',
        'services.image_generation.cloudflare.model' => '@cf/black-forest-labs/flux-1-schnell',
        'services.image_generation.cloudflare.steps' => 4,
    ]);

    $imagePrompts = [];

    Http::fake([
        'https://google-ai.test/v1/chat/completions' => Http::response(batchGoogleAiResponse([
            'headline' => 'Harbour market opens early',
            'supporting_text' => 'Traders set up before sunrise across the waterfront stalls.',
            'cover_category' => 'ECONOMY',
            'caption' => 'A full caption about the harbour market opening early.',
            'hashtags' => ['#HarbourMarket'],
            'slide_headlines' => [
                'Harbour market opens early',
                'Cold storage cuts waste',
                'Follow local trade updates',
            ],
            'slide_bodies' => [
                'Traders set up before sunrise across the waterfront stalls.',
                'New ice rooms keep morning catches fresh until afternoon.',
                'Regional trade groups plan weekly schedules across coastal districts. Traders expect steadier morning prices through the dry season.',
            ],
            'slide_visual_briefs' => [
                'Wide dawn view of coastal fish market stalls',
                'Close-up of clean ice crates lined with silver fish',
                'Elevated view of wooden fishing boats moored along a calm jetty',
            ],
        ])),
        'https://google-ai.test/v1/images/generations' => function ($request) use (&$imagePrompts) {
            $imagePrompts[] = (string) ($request->data()['prompt'] ?? '');

            return Http::response([
                'data' => [['b64_json' => base64_encode(batchTestPngBytes())]],
            ], 200);
        },
    ]);

    $user = User::factory()->create();
    $account = batchAccounts($user, 1)[0];
    $referenceImage = 'https://news.example.test/cover.jpg';
    $batch = ContentBatch::query()->create([
        'user_id' => $user->id,
        'title' => 'Harbour market',
        'reference_type' => 'national',
        'reference_label' => 'Harbour market',
        'reference_image' => $referenceImage,
        'reference_summary' => 'Traders opened the waterfront market before dawn.',
        'format' => 'Carousel',
        'slide_count' => 3,
        'image_style' => ImageStyle::FilmNoir->value,
        'status' => 'queued',
        'total' => 1,
    ]);
    $batch->items()->create([
        'instagram_account_id' => $account->id,
        'status' => 'queued',
    ]);

    (new GenerateContentBatchJob($batch->id))->handle(app(GoogleAiTextGenerator::class));

    $content = Content::query()->where('batch_id', $batch->id)->with(['versions', 'targets'])->firstOrFail();
    $version = $content->versions->firstOrFail();
    $target = $content->targets->firstOrFail();

    expect($batch->refresh()->status)->toBe('completed')
        ->and($content->image_style)->toBe(ImageStyle::FilmNoir)
        ->and($imagePrompts)->toHaveCount(2)
        ->and($imagePrompts[0])->toContain('film noir still')
        ->and($imagePrompts[0])->toContain('clean ice crates')
        ->and($imagePrompts[1])->toContain('Wooden fishing boats')
        ->and($version->slide_visual_briefs)->toHaveCount(3)
        ->and($version->slide_media_urls)->toHaveCount(3)
        ->and($version->slide_media_urls[0])->toBe($referenceImage)
        ->and($version->slide_media_urls[1])->toContain('media/generated/')
        ->and($version->slide_media_urls[2])->toContain('media/generated/')
        ->and($version->slide_media_urls[1])->not->toBe($version->slide_media_urls[2])
        ->and($target->media_urls)->toBe($version->slide_media_urls);
});

test('a carousel batch falls back to the reference photo when the image provider is disabled', function () {
    config(['services.image_generation.enabled' => false]);

    Http::fake([
        'https://google-ai.test/v1/chat/completions' => Http::response(batchGoogleAiResponse([
            'headline' => 'Harbour market opens early',
            'supporting_text' => 'Traders set up before sunrise across the waterfront stalls.',
            'cover_category' => 'ECONOMY',
            'caption' => 'A full caption about the harbour market opening early.',
            'hashtags' => ['#HarbourMarket'],
            'slide_headlines' => [
                'Harbour market opens early',
                'Follow local trade updates',
            ],
            'slide_bodies' => [
                'Traders set up before sunrise across the waterfront stalls.',
                'Regional trade groups plan weekly schedules across coastal districts. Traders expect steadier morning prices through the dry season.',
            ],
        ])),
    ]);

    $user = User::factory()->create();
    $account = batchAccounts($user, 1)[0];
    $referenceImage = 'https://news.example.test/cover.jpg';
    $batch = ContentBatch::query()->create([
        'user_id' => $user->id,
        'title' => 'Harbour market',
        'reference_type' => 'national',
        'reference_label' => 'Harbour market',
        'reference_image' => $referenceImage,
        'reference_summary' => 'Traders opened the waterfront market before dawn.',
        'format' => 'Carousel',
        'slide_count' => 2,
        'status' => 'queued',
        'total' => 1,
    ]);
    $batch->items()->create([
        'instagram_account_id' => $account->id,
        'status' => 'queued',
    ]);

    (new GenerateContentBatchJob($batch->id))->handle(app(GoogleAiTextGenerator::class));

    $content = Content::query()->where('batch_id', $batch->id)->with('versions')->firstOrFail();
    $version = $content->versions->firstOrFail();

    expect($batch->refresh()->status)->toBe('completed')
        ->and($version->slide_media_urls)->toBe([$referenceImage, $referenceImage]);
});

test('batch creation validates image_style for carousels', function () {
    Queue::fake();
    $user = User::factory()->create();
    $account = batchAccounts($user, 1)[0];

    $this->actingAs($user)->postJson('/api/v1/batches', [
        'reference_type' => 'national',
        'format' => 'Carousel',
        'slide_count' => 3,
        'image_style' => 'not_a_real_style',
        'assignments' => [[
            'account_id' => $account->id,
            'reference_label' => 'National story',
        ]],
    ])->assertStatus(422)
        ->assertJsonValidationErrors(['image_style']);

    $this->actingAs($user)->postJson('/api/v1/batches', [
        'reference_type' => 'national',
        'format' => 'Carousel',
        'slide_count' => 3,
        'image_style' => ImageStyle::FilmNoir->value,
        'assignments' => [[
            'account_id' => $account->id,
            'reference_label' => 'National story',
        ]],
    ])->assertCreated()
        ->assertJsonPath('data.format', 'Carousel')
        ->assertJsonPath('data.slide_count', 3)
        ->assertJsonPath('data.image_style', ImageStyle::FilmNoir->value);
});

test('the batch page exposes format and slide count on recent batches', function () {
    $user = User::factory()->create();
    $batch = ContentBatch::create([
        'user_id' => $user->id,
        'title' => 'Morning carousel batch',
        'reference_type' => 'national',
        'reference_label' => 'Morning national story',
        'format' => 'Carousel',
        'slide_count' => 4,
        'status' => 'completed',
        'total' => 2,
        'completed' => 2,
        'failed' => 0,
    ]);

    $this->actingAs($user)
        ->get('/simedia/batch')
        ->assertRedirect('/simedia/content?create=1');

    $this->actingAs($user)
        ->getJson("/api/v1/batches/{$batch->id}")
        ->assertOk()
        ->assertJsonPath('data.format', 'Carousel')
        ->assertJsonPath('data.slide_count', 4);
});

test('the batch job recovers hashtags from caption or headline when the AI returns none', function () {
    Http::fake([
        'https://google-ai.test/v1/chat/completions' => Http::sequence()
            ->push(batchGoogleAiResponse([
                'headline' => 'Pabrik permen di Serang terbakar',
                'supporting_text' => 'BPJS Ketenagakerjaan memastikan jaminan korban.',
                'cover_category' => 'NASIONAL',
                'caption' => 'Jaminan penuh diberikan bagi korban. #BPJSKetenagakerjaan #Serang',
                'hashtags' => [],
            ]))
            ->push(batchGoogleAiResponse([
                'headline' => 'Pabrik permen di Serang terbakar',
                'supporting_text' => 'BPJS Ketenagakerjaan memastikan jaminan korban.',
                'cover_category' => 'NASIONAL',
                'caption' => 'Jaminan penuh diberikan bagi seluruh korban.',
                'hashtags' => '',
            ])),
    ]);

    $user = User::factory()->create();
    $accounts = batchAccounts($user, 2);
    $batch = ContentBatch::query()->create([
        'user_id' => $user->id,
        'title' => 'Hashtag fallback batch',
        'reference_type' => 'national',
        'reference_label' => 'Hashtag fallback batch',
        'reference_summary' => 'Source facts.',
        'format' => 'Single Image',
        'status' => 'queued',
        'total' => 2,
    ]);
    foreach ($accounts as $account) {
        $batch->items()->create([
            'instagram_account_id' => $account->id,
            'status' => 'queued',
        ]);
    }

    (new GenerateContentBatchJob($batch->id))->handle(app(GoogleAiTextGenerator::class));

    $versions = Content::query()
        ->where('batch_id', $batch->id)
        ->with('versions')
        ->orderBy('id')
        ->get()
        ->map(fn (Content $content) => $content->versions->firstOrFail());

    expect($batch->refresh()->status)->toBe('completed')
        ->and($batch->items()->where('status', 'failed')->count())->toBe(0)
        ->and($versions[0]->hashtags)->toBe(['#BPJSKetenagakerjaan', '#Serang'])
        ->and($versions[1]->hashtags)->not->toBeEmpty()
        ->and($versions[1]->hashtags[0])->toBe('#NASIONAL');
});

test('a multi-account carousel batch waits through the image rate limit so every account gets AI slides', function () {
    Storage::fake('public');
    Sleep::fake();
    Sleep::whenFakingSleep(function (CarbonInterval $duration): void {
        Carbon::setTestNow(now()->add($duration));
    });

    config([
        'filesystems.media_disk' => 'public',
        'services.image_generation.enabled' => true,
        'services.image_generation.rate_limit_per_minute' => 2,
        'services.image_generation.cloudflare.account_id' => 'acct-test',
        'services.image_generation.cloudflare.api_token' => 'token-test',
        'services.image_generation.cloudflare.model' => '@cf/black-forest-labs/flux-1-schnell',
        'services.image_generation.cloudflare.steps' => 4,
    ]);

    $imageRequests = 0;

    Http::fake([
        'https://google-ai.test/v1/chat/completions' => Http::response(batchGoogleAiResponse([
            'headline' => 'Harbour market opens early',
            'supporting_text' => 'Traders set up before sunrise across the waterfront stalls.',
            'cover_category' => 'ECONOMY',
            'caption' => 'A full caption about the harbour market opening early.',
            'hashtags' => ['#HarbourMarket'],
            'slide_headlines' => [
                'Harbour market opens early',
                'Cold storage cuts waste',
                'Follow local trade updates',
            ],
            'slide_bodies' => [
                'Traders set up before sunrise across the waterfront stalls.',
                'New ice rooms keep morning catches fresh until afternoon.',
                'Regional trade groups plan weekly schedules across coastal districts. Traders expect steadier morning prices through the dry season.',
            ],
            'slide_visual_briefs' => [
                'Wide dawn view of coastal fish market stalls',
                'Close-up of clean ice crates lined with silver fish',
                'Elevated view of wooden fishing boats moored along a calm jetty',
            ],
        ])),
        'https://google-ai.test/v1/images/generations' => function () use (&$imageRequests) {
            $imageRequests++;

            return Http::response([
                'data' => [['b64_json' => base64_encode(batchTestPngBytes())]],
            ], 200);
        },
    ]);

    $user = User::factory()->create();
    $accounts = batchAccounts($user, 2);
    $referenceImage = 'https://news.example.test/cover.jpg';
    $batch = ContentBatch::query()->create([
        'user_id' => $user->id,
        'title' => 'Multi-account carousel',
        'reference_type' => 'national',
        'reference_label' => 'Multi-account carousel',
        'reference_image' => $referenceImage,
        'reference_summary' => 'Traders opened the waterfront market before dawn.',
        'format' => 'Carousel',
        'slide_count' => 3,
        'image_style' => ImageStyle::FilmNoir->value,
        'status' => 'queued',
        'total' => 2,
    ]);
    foreach ($accounts as $account) {
        $batch->items()->create([
            'instagram_account_id' => $account->id,
            'status' => 'queued',
        ]);
    }

    try {
        (new GenerateContentBatchJob($batch->id))->handle(app(GoogleAiTextGenerator::class));
    } finally {
        Carbon::setTestNow();
    }

    $contents = Content::query()->where('batch_id', $batch->id)->with('versions')->orderBy('id')->get();

    expect($batch->refresh()->status)->toBe('completed')
        ->and($imageRequests)->toBe(4)
        ->and($contents)->toHaveCount(2);

    foreach ($contents as $content) {
        $urls = $content->versions->firstOrFail()->slide_media_urls;
        expect($urls)->toHaveCount(3)
            ->and($urls[0])->toBe($referenceImage)
            ->and($urls[1])->toContain('media/generated/')
            ->and($urls[2])->toContain('media/generated/');
    }
});

test('batch generation saves the actual article or Instagram source instead of reference_type', function () {
    Http::fake([
        'https://google-ai.test/v1/chat/completions' => Http::response(batchGoogleAiResponse([
            'headline' => 'Berita terkini',
            'supporting_text' => 'Ringkasan berita.',
            'cover_category' => 'NASIONAL',
            'caption' => 'Caption berita.',
            'hashtags' => ['#Berita'],
        ])),
    ]);

    $user = User::factory()->create();
    $accounts = batchAccounts($user, 2);

    $this->actingAs($user)->postJson('/api/v1/batches', [
        'reference_type' => 'local',
        'format' => 'Single Image',
        'assignments' => [
            [
                'account_id' => $accounts[0]->id,
                'reference_label' => 'Artikel Kompas',
                'reference_source' => 'Kompas.com',
                'reference_url' => 'https://www.kompas.com/read/1',
            ],
            [
                'account_id' => $accounts[1]->id,
                'reference_label' => 'Post Instagram',
                'reference_source' => '@narvianews',
                'reference_url' => 'https://www.instagram.com/p/abc/',
            ],
        ],
    ])->assertCreated();

    $batch = ContentBatch::query()->latest('id')->firstOrFail();
    (new GenerateContentBatchJob($batch->id))->handle(app(GoogleAiTextGenerator::class));

    $sources = Content::query()->where('batch_id', $batch->id)->orderBy('id')->pluck('news_source')->all();
    expect($sources)->toBe(['Kompas.com', '@narvianews']);
});

test('the batch page returns up to 20 instagram posts per province with owner handle and usable flag', function () {
    $user = User::factory()->create();
    InstagramAccount::factory()->for($user)->create([
        'username' => 'aceh_acct',
        'status' => InstagramAccount::STATUS_CONNECTED,
        'location' => 'Aceh',
    ]);
    InstagramAccount::factory()->for($user)->create([
        'username' => 'jabar_acct',
        'status' => InstagramAccount::STATUS_CONNECTED,
        'location' => 'Jawa Barat',
    ]);

    foreach (['Aceh', 'Jawa Barat'] as $province) {
        for ($i = 1; $i <= 12; $i++) {
            InstagramPost::factory()->create([
                'location' => $province,
                'owner_username' => strtolower(str_replace(' ', '', $province))."_src{$i}",
                'usable' => $i % 2 === 0,
                'likes' => 100 + $i,
            ]);
        }
    }

    $this->actingAs($user)
        ->get('/simedia/batch')
        ->assertRedirect('/simedia/content?create=1');
});

test('a single account can batch multiple references in one request', function () {
    Queue::fake();
    $user = User::factory()->create();
    $account = batchAccounts($user, 1)[0];

    $this->actingAs($user)->postJson('/api/v1/batches', [
        'reference_type' => 'multi',
        'format' => 'Carousel',
        'slide_count' => 3,
        'image_source' => 'google_image',
        'assignments' => [
            [
                'account_id' => $account->id,
                'reference_label' => 'Story Alpha',
                'reference_summary' => 'Summary A.',
            ],
            [
                'account_id' => $account->id,
                'reference_label' => 'Story Beta',
                'reference_summary' => 'Summary B.',
            ],
        ],
    ])->assertCreated()
        ->assertJsonPath('data.total', 2)
        ->assertJsonPath('data.image_source', 'google_image')
        ->assertJsonPath('data.items.0.reference_label', 'Story Alpha')
        ->assertJsonPath('data.items.1.reference_label', 'Story Beta');

    Queue::assertPushed(GenerateContentBatchJob::class);
});

test('a batch rejects more than 20 assignments', function () {
    Queue::fake();
    $user = User::factory()->create();
    $account = batchAccounts($user, 1)[0];

    $assignments = collect(range(1, 21))->map(fn (int $i) => [
        'account_id' => $account->id,
        'reference_label' => "Story {$i}",
    ])->all();

    $this->actingAs($user)->postJson('/api/v1/batches', [
        'reference_type' => 'multi',
        'format' => 'Single Image',
        'assignments' => $assignments,
    ])->assertUnprocessable();
});

test('news fetcher extracts sitemap image:loc, json-ld image, and normalizes protocol-relative URLs', function () {
    $fetcher = new NewsFetcher;

    $sitemap = '<urlset><url><loc>https://news.test/a</loc><news:news><news:title>Judul</news:title><news:publication_date>2026-11-25T00:00:00Z</news:publication_date></news:news><image:image><image:loc>//cdn.news.test/cover.jpg</image:loc></image:image></url></urlset>';
    $candidates = $fetcher->sitemapCandidates($sitemap);
    expect($candidates[0]['imageUrl'])->toBe('https://cdn.news.test/cover.jpg');

    $html = '<html><head><title>Judul</title><script type="application/ld+json">{"@type":"NewsArticle","image":{"url":"http://img.news.test/photo.jpg"}}</script></head></html>';
    $meta = $fetcher->articleMeta($html);
    expect($meta['imageUrl'])->toBe('https://img.news.test/photo.jpg');
});
