<?php

use App\Enums\ContentStatus;
use App\Enums\ContentType;
use App\Enums\ImageGenerationBatchStatus;
use App\Enums\ImageGenerationStatus;
use App\Enums\ImageSource;
use App\Enums\VersionSource;
use App\Jobs\GenerateImageBatchJob;
use App\Models\Content;
use App\Models\ContentVersion;
use App\Models\ImageGenerationBatch;
use App\Models\User;
use App\Services\ImageGeneration\CloudflareImageGenerator;
use App\Services\ImageGeneration\GeneratedImageStore;
use App\Services\ImageGeneration\GoogleImageQueryBuilder;
use App\Services\ImageGeneration\GoogleImageScraper;
use App\Services\ImageGeneration\GoogleImageVisionSelector;
use App\Services\ImageGeneration\ImageBatchRateLimiter;
use App\Services\ImageGeneration\ImageDraftWriter;
use App\Services\ImageGeneration\ImagePromptBuilder;
use App\Services\ImageGeneration\ImagePromptGuard;
use App\Services\ImageGeneration\ImageVisualHash;
use App\Services\Media\UrlSafetyGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

function patternedTestImage(string $pattern, int $width = 400, int $height = 400, bool $bottomBanner = false, bool $asJpeg = false): string
{
    $image = imagecreatetruecolor($width, $height);

    for ($y = 0; $y < $height; $y += 20) {
        for ($x = 0; $x < $width; $x += 20) {
            $val = match ($pattern) {
                'horizontal' => (int) round(($x / max(1, $width)) * 255),
                'reverse' => 255 - (int) round(($x / max(1, $width)) * 255),
                'checker' => ((int) ($x / 80)) % 2 === 0 ? 240 : 20,
                'stripes' => ((int) ($x / 30)) % 2 === 0 ? 230 : 30,
                default => (int) round((($x + $y) / max(1, $width + $height)) * 255),
            };
            $color = imagecolorallocate($image, $val, (int) ($val * 0.8), 255 - $val);
            imagefilledrectangle($image, $x, $y, min($width - 1, $x + 19), min($height - 1, $y + 19), $color);
        }
    }

    if ($bottomBanner) {
        $bannerColor = imagecolorallocate($image, 10, 60, 180);
        imagefilledrectangle($image, 0, (int) ($height * 0.85), $width - 1, $height - 1, $bannerColor);
    }

    ob_start();
    if ($asJpeg) {
        imagejpeg($image, null, 80);
    } else {
        imagepng($image);
    }
    $bytes = (string) ob_get_clean();
    imagedestroy($image);

    return $bytes;
}

beforeEach(function () {
    Cache::flush();
    Storage::fake('public');
    config([
        'filesystems.media_disk' => 'public',
        'services.serper.api_key' => 'serper-test-key',
        'services.serper.base_url' => 'https://google.serper.test',
        'services.serper.cache_minutes' => 60,
        'services.image_generation.enabled' => true,
        'services.image_generation.google_vision_filter' => false,
        'services.image_generation.rate_limit_per_minute' => 20,
    ]);
    app()->instance(UrlSafetyGuard::class, new UrlSafetyGuard(fn (string $host): array => ['93.184.216.34']));
});

test('GoogleImageQueryBuilder builds distinct context queries per slide', function () {
    $content = new Content([
        'title' => 'Pelabuhan Banjarmasin buka jalur ekspor baru',
        'content_type' => ContentType::Carousel,
    ]);
    $version = new ContentVersion([
        'headline' => 'Pelabuhan Banjarmasin buka jalur ekspor baru',
        'slide_headlines' => [
            'Pelabuhan Banjarmasin buka jalur ekspor baru',
            'Kapal kargo mulai bersandar pagi ini',
            'Dampak ekonomi bagi nelayan lokal',
        ],
        'slide_bodies' => [
            'Jalur ekspor baru resmi dibuka untuk komoditas Kalimantan Selatan.',
            'Tiga kapal kontainer besar langsung memuat hasil kebun.',
            'Pendapatan daerah diproyeksikan naik tahun depan.',
        ],
    ]);

    $builder = new GoogleImageQueryBuilder;
    $q0 = $builder->build($content, $version, 0);
    $q1 = $builder->build($content, $version, 1);
    $q2 = $builder->build($content, $version, 2);

    expect($q0)->toContain('Pelabuhan')->toContain('Banjarmasin')
        ->and($q1)->toContain('Kapal')->toContain('kargo')
        ->and($q2)->toContain('ekonomi')->toContain('nelayan')
        ->and($q1)->not->toBe($q2);
});

test('ImageVisualHash flags resized and banner-watermarked copies as duplicates while allowing distinct images', function () {
    $original = ImageVisualHash::compute(patternedTestImage('horizontal', 800, 600));
    $resizedJpegWithBanner = ImageVisualHash::compute(patternedTestImage('horizontal', 400, 300, bottomBanner: true, asJpeg: true));
    $different = ImageVisualHash::compute(patternedTestImage('reverse', 800, 600));

    expect($original)->not->toBeNull()
        ->and($resizedJpegWithBanner)->not->toBeNull()
        ->and($different)->not->toBeNull()
        ->and(ImageVisualHash::isDuplicate($resizedJpegWithBanner, [$original]))->toBeTrue()
        ->and(ImageVisualHash::isDuplicate($different, [$original]))->toBeFalse();
});

test('GoogleImageScraper filters watermark domains, falls back on failed downloads, and deduplicates visually and by URL', function () {
    $photoA = patternedTestImage('horizontal', 640, 480);
    $photoAResizedCopy = patternedTestImage('horizontal', 480, 360, bottomBanner: true, asJpeg: true);
    $photoB = patternedTestImage('reverse', 640, 480);

    Http::fake([
        'https://google.serper.test/images' => Http::response([
            'images' => [
                ['imageUrl' => 'https://image.shutterstock.com/blocked.jpg', 'imageWidth' => 2000, 'imageHeight' => 1500],
                ['imageUrl' => 'https://broken.example.test/403.jpg', 'imageWidth' => 1400, 'imageHeight' => 900],
                ['imageUrl' => 'https://cdn.example.test/crops/1200x800/pelabuhan-998811.png', 'imageWidth' => 1200, 'imageHeight' => 800],
                ['imageUrl' => 'https://cdn.example.test/crops/750x500/pelabuhan-998811.png', 'imageWidth' => 1150, 'imageHeight' => 750],
                ['imageUrl' => 'https://reupload.otherportal.test/copy-with-banner.jpg', 'imageWidth' => 1100, 'imageHeight' => 700],
                ['imageUrl' => 'https://cdn.example.test/distinct-scene-2.png', 'imageWidth' => 1000, 'imageHeight' => 700],
            ],
        ], 200),
        'https://broken.example.test/403.jpg' => Http::response('forbidden', 403),
        'https://cdn.example.test/crops/1200x800/pelabuhan-998811.png' => Http::response($photoA, 200, ['Content-Type' => 'image/png']),
        'https://reupload.otherportal.test/copy-with-banner.jpg' => Http::response($photoAResizedCopy, 200, ['Content-Type' => 'image/jpeg']),
        'https://cdn.example.test/distinct-scene-2.png' => Http::response($photoB, 200, ['Content-Type' => 'image/png']),
    ]);

    $scraper = app(GoogleImageScraper::class);
    $usedUrls = [];
    $usedHashes = [];

    $first = $scraper->fetch('pelabuhan banjarmasin', $usedUrls, $usedHashes);
    $second = $scraper->fetch('pelabuhan banjarmasin', $usedUrls, $usedHashes);

    expect($first->provider)->toBe('serper')
        ->and($first->model)->toBe('google-images')
        ->and($second->width)->toBe(640)
        ->and($usedUrls)->toContain('https://cdn.example.test/crops/1200x800/pelabuhan-998811.png')
        ->and($usedUrls)->toContain('https://cdn.example.test/distinct-scene-2.png')
        ->and($usedUrls)->not->toContain('https://cdn.example.test/crops/750x500/pelabuhan-998811.png');

    $serperHits = collect(Http::recorded())
        ->filter(fn (array $pair): bool => $pair[0]->url() === 'https://google.serper.test/images')
        ->count();
    expect($serperHits)->toBe(1);
});

test('carousel batch seeds Slide 1 cover so Slides 2 and 3 never duplicate Slide 1 or each other', function () {
    Queue::fake();
    $user = User::factory()->create();
    $coverBytes = patternedTestImage('horizontal', 640, 480, bottomBanner: true);
    $slide2Bytes = patternedTestImage('reverse', 640, 480);
    $slide3Bytes = patternedTestImage('checker', 640, 480);

    $content = Content::factory()->for($user)->create([
        'title' => 'Evakuasi penyelamatan di sumur warga',
        'content_type' => ContentType::Carousel,
        'status' => ContentStatus::Draft,
    ]);
    $version = $content->versions()->create([
        'label' => 'Versi AI #1',
        'source' => VersionSource::Ai,
        'headline' => 'Tim penyelamat evakuasi warga',
        'caption' => 'Proses evakuasi berlangsung dramatis.',
        'hashtags' => ['#Evakuasi'],
        'slide_headlines' => ['Evakuasi sumur', 'Proses penyelamatan', 'Kondisi korban terkini'],
        'slide_bodies' => ['Slide 1', 'Slide 2', 'Slide 3'],
        'slide_media_urls' => ['https://asset.kompas.test/cover-rescue-123456.jpg', '', ''],
        'user_edited' => false,
    ]);
    $content->forceFill(['selected_version_id' => $version->id])->save();

    $response = $this->actingAs($user)
        ->postJson("/api/v1/contents/{$content->id}/image-generations/batches", [
            'version_id' => $version->id,
            'slide_indexes' => [1, 2],
            'image_source' => ImageSource::GoogleImage->value,
        ])
        ->assertStatus(202);

    $batch = ImageGenerationBatch::query()->findOrFail((int) $response->json('data.id'));

    Http::fake([
        'https://asset.kompas.test/cover-rescue-123456.jpg' => Http::response($coverBytes, 200, ['Content-Type' => 'image/png']),
        'https://google.serper.test/images' => Http::response([
            'images' => [
                // Visually identical copy of Slide 1 on another domain — MUST be skipped!
                ['imageUrl' => 'https://mirror.portal.test/same-rescue-copy.jpg', 'imageWidth' => 1400, 'imageHeight' => 900],
                ['imageUrl' => 'https://cdn.example.test/slide-2-unique.png', 'imageWidth' => 1200, 'imageHeight' => 800],
                ['imageUrl' => 'https://cdn.example.test/slide-3-unique.png', 'imageWidth' => 1000, 'imageHeight' => 700],
            ],
        ], 200),
        'https://mirror.portal.test/same-rescue-copy.jpg' => Http::response(patternedTestImage('horizontal', 500, 375, asJpeg: true), 200, ['Content-Type' => 'image/jpeg']),
        'https://cdn.example.test/slide-2-unique.png' => Http::response($slide2Bytes, 200, ['Content-Type' => 'image/png']),
        'https://cdn.example.test/slide-3-unique.png' => Http::response($slide3Bytes, 200, ['Content-Type' => 'image/png']),
    ]);

    (new GenerateImageBatchJob($batch->id))->handle(
        app(CloudflareImageGenerator::class),
        app(GeneratedImageStore::class),
        app(ImageDraftWriter::class),
        app(ImageBatchRateLimiter::class),
        app(ImagePromptBuilder::class),
        app(ImagePromptGuard::class),
        app(GoogleImageQueryBuilder::class),
        app(GoogleImageScraper::class),
    );

    $batch->refresh();
    $version->refresh();

    expect($batch->status)->toBe(ImageGenerationBatchStatus::Completed)
        ->and($version->slide_media_urls[0])->toBe('https://asset.kompas.test/cover-rescue-123456.jpg')
        ->and($version->slide_media_urls[1])->toStartWith('/storage/')
        ->and($version->slide_media_urls[2])->toStartWith('/storage/')
        ->and($version->slide_media_urls[1])->not->toBe($version->slide_media_urls[2]);

    // Verify neither Slide 2 nor Slide 3 is visually similar to Slide 1 cover.
    $coverHash = ImageVisualHash::compute($coverBytes);
    $saved1 = Storage::disk('public')->get(ltrim(substr($version->slide_media_urls[1], strlen('/storage/')), '/'));
    $saved2 = Storage::disk('public')->get(ltrim(substr($version->slide_media_urls[2], strlen('/storage/')), '/'));

    expect(ImageVisualHash::isDuplicate(ImageVisualHash::compute($saved1), [$coverHash]))->toBeFalse()
        ->and(ImageVisualHash::isDuplicate(ImageVisualHash::compute($saved2), [$coverHash]))->toBeFalse();

    // Per-slide contextual queries: Slide 2 and Slide 3 each query their own slide context.
    $serperQueries = collect(Http::recorded())
        ->filter(fn (array $pair): bool => $pair[0]->url() === 'https://google.serper.test/images')
        ->map(fn (array $pair): string => (string) ($pair[0]->data()['q'] ?? ''))
        ->values()
        ->all();
    expect($serperQueries)->toHaveCount(2)
        ->and($serperQueries[0])->toContain('Proses penyelamatan')
        ->and($serperQueries[1])->toContain('Kondisi korban terkini');
});

test('image batch endpoint and job scrape Google Images for single image drafts', function () {
    Queue::fake();
    $user = User::factory()->create();
    $content = Content::factory()->for($user)->create([
        'title' => 'Kereta cepat Jakarta Bandung',
        'content_type' => ContentType::SingleImage,
        'status' => ContentStatus::Draft,
    ]);
    $version = $content->versions()->create([
        'label' => 'Versi AI #1',
        'source' => VersionSource::Ai,
        'headline' => 'Kereta cepat Jakarta Bandung tambah jadwal',
        'caption' => 'Penumpang meningkat tajam pada akhir pekan.',
        'hashtags' => ['#KeretaCepat'],
        'slide_media_urls' => [''],
        'user_edited' => false,
    ]);
    $content->forceFill(['selected_version_id' => $version->id])->save();

    $response = $this->actingAs($user)
        ->postJson("/api/v1/contents/{$content->id}/image-generations/batches", [
            'version_id' => $version->id,
            'slide_indexes' => [0],
            'image_source' => ImageSource::GoogleImage->value,
        ])
        ->assertStatus(202);

    $batchId = (int) $response->json('data.id');
    $batch = ImageGenerationBatch::query()->findOrFail($batchId);

    expect($batch->image_source)->toBe(ImageSource::GoogleImage);

    Http::fake([
        'https://google.serper.test/images' => Http::response([
            'images' => [
                ['imageUrl' => 'https://cdn.example.test/train.png', 'imageWidth' => 1200, 'imageHeight' => 800],
            ],
        ], 200),
        'https://cdn.example.test/train.png' => Http::response(patternedTestImage('stripes', 800, 600), 200, ['Content-Type' => 'image/png']),
    ]);

    (new GenerateImageBatchJob($batch->id))->handle(
        app(CloudflareImageGenerator::class),
        app(GeneratedImageStore::class),
        app(ImageDraftWriter::class),
        app(ImageBatchRateLimiter::class),
        app(ImagePromptBuilder::class),
        app(ImagePromptGuard::class),
        app(GoogleImageQueryBuilder::class),
        app(GoogleImageScraper::class),
    );

    $batch->refresh();
    $version->refresh();

    expect($batch->status)->toBe(ImageGenerationBatchStatus::Completed)
        ->and($batch->images()->first()->status)->toBe(ImageGenerationStatus::Completed)
        ->and($version->slide_media_urls[0])->toStartWith('/storage/');
});

test('GoogleImageScraper filters infographic domains, watermark stock sites, e-papers, video thumbnails, low-res images, and extreme aspect ratios before downloading', function () {
    $photo = patternedTestImage('stripes', 800, 600);

    Http::fake([
        'https://google.serper.test/images' => function ($request) {
            expect($request->data()['q'])
                ->toContain('-infografis')
                ->toContain('-epaper')
                ->toContain('-watermark')
                ->toContain('-site:facebook.com')
                ->toContain('-site:instagram.com')
                ->and($request->data()['num'])->toBe(10);

            return Http::response([
                'images' => [
                    ['imageUrl' => 'https://databoks.katadata.co.id/chart-inflasi.png', 'title' => 'Data inflasi 2026', 'imageWidth' => 1200, 'imageHeight' => 800],
                    ['imageUrl' => 'https://stock.adobe.com/watermarked-market.jpg', 'title' => 'Pasar tradisional', 'imageWidth' => 1400, 'imageHeight' => 900],
                    ['imageUrl' => 'https://issuu.com/epaper-surya-2026.jpg', 'title' => 'Epaper harian', 'imageWidth' => 1600, 'imageHeight' => 2000],
                    ['imageUrl' => 'https://i.ytimg.com/vi/abc123/hqdefault.jpg', 'title' => 'Wawancara DPR', 'imageWidth' => 1280, 'imageHeight' => 720],
                    ['imageUrl' => 'https://news.example.test/lowres-thumb.jpg', 'title' => 'Foto kecil', 'imageWidth' => 400, 'imageHeight' => 300],
                    ['imageUrl' => 'https://news.example.test/infografis-ekonomi.jpg', 'title' => 'Infografis pertumbuhan', 'imageWidth' => 1200, 'imageHeight' => 800],
                    ['imageUrl' => 'https://news.example.test/long-poster.jpg', 'title' => 'Berita hari ini', 'imageWidth' => 600, 'imageHeight' => 1800],
                    ['imageUrl' => 'https://cdn.example.test/real-photo.png', 'title' => 'Suasana pasar tradisional', 'imageWidth' => 1000, 'imageHeight' => 750],
                ],
            ], 200);
        },
        'https://cdn.example.test/real-photo.png' => Http::response($photo, 200, ['Content-Type' => 'image/png']),
    ]);

    $usedUrls = [];
    $image = app(GoogleImageScraper::class)->fetch('pasar tradisional', $usedUrls);

    expect($image->width)->toBe(800)
        ->and($usedUrls)->toBe(['https://cdn.example.test/real-photo.png']);
});

test('GoogleImageScraper uses 9router Vision to reject text/chart candidates and semantic duplicates in one call', function () {
    config([
        'services.image_generation.google_vision_filter' => true,
        'services.ninerouter.api_key' => '9router-vision-key',
        'services.ninerouter.base_url' => 'https://9router.test/v1',
        'services.ninerouter.model' => 'rvr/deepseek-ai/DeepSeek-V4.1-Flash-1017',
        'services.ninerouter.vision_model' => null,
    ]);

    $coverThumb = app(GoogleImageVisionSelector::class)
        ->makeThumbnailDataUri(patternedTestImage('horizontal', 640, 480));
    $candidate1 = patternedTestImage('reverse', 640, 480);
    $candidate2 = patternedTestImage('checker', 640, 480);

    Http::fake([
        'https://google.serper.test/images' => Http::response([
            'images' => [
                ['imageUrl' => 'https://cdn.example.test/chart-disguised.png', 'title' => 'Update ekonomi', 'imageWidth' => 1200, 'imageHeight' => 800],
                ['imageUrl' => 'https://cdn.example.test/clean-photo.png', 'title' => 'Pelabuhan pagi', 'imageWidth' => 1100, 'imageHeight' => 750],
            ],
        ], 200),
        'https://cdn.example.test/chart-disguised.png' => Http::response($candidate1, 200, ['Content-Type' => 'image/png']),
        'https://cdn.example.test/clean-photo.png' => Http::response($candidate2, 200, ['Content-Type' => 'image/png']),
        'https://9router.test/v1/chat/completions' => function ($request) {
            $parts = $request->data()['messages'][0]['content'] ?? [];
            $promptText = (string) ($parts[0]['text'] ?? '');
            $imageParts = array_values(array_filter($parts, static fn (mixed $p): bool => is_array($p) && ($p['type'] ?? null) === 'image_url'));

            // 1 USED thumbnail + 2 CANDIDATE thumbnails in a single Vision call, with watermark/e-paper/subtitle rules.
            expect($imageParts)->toHaveCount(3)
                ->and($promptText)->toContain('newspaper/magazine page scans')
                ->and($promptText)->toContain('burned-in subtitles')
                ->and($promptText)->toContain('visible watermarks')
                ->and($request->header('Authorization')[0] ?? null)->toBe('Bearer 9router-vision-key');

            return Http::response([
                'choices' => [['message' => ['content' => json_encode(['pick' => 2])]]],
            ], 200);
        },
    ]);

    $usedUrls = [];
    $usedHashes = [];
    $usedThumbnails = [$coverThumb];

    $image = app(GoogleImageScraper::class)->fetch(
        'pelabuhan pagi',
        $usedUrls,
        $usedHashes,
        $usedThumbnails,
        'Aktivitas bongkar muat kapal di pelabuhan',
    );

    expect($image->width)->toBe(640)
        ->and($usedUrls)->toBe(['https://cdn.example.test/clean-photo.png'])
        ->and($usedThumbnails)->toHaveCount(2);
});

test('GoogleImageScraper soft-falls back to candidate 1 when 9router Vision returns HTTP 500', function () {
    config([
        'services.image_generation.google_vision_filter' => true,
        'services.ninerouter.api_key' => '9router-vision-key',
        'services.ninerouter.base_url' => 'https://9router.test/v1',
        'services.ninerouter.model' => 'rvr/deepseek-ai/DeepSeek-V4.1-Flash-1017',
    ]);

    Http::fake([
        'https://google.serper.test/images' => Http::response([
            'images' => [
                ['imageUrl' => 'https://cdn.example.test/fallback-photo.png', 'title' => 'Suasana kota', 'imageWidth' => 1200, 'imageHeight' => 800],
            ],
        ], 200),
        'https://cdn.example.test/fallback-photo.png' => Http::response(patternedTestImage('stripes', 640, 480), 200, ['Content-Type' => 'image/png']),
        'https://9router.test/v1/chat/completions' => Http::response(['error' => 'server error'], 500),
    ]);

    $usedUrls = [];
    $image = app(GoogleImageScraper::class)->fetch('suasana kota', $usedUrls);

    expect($image->width)->toBe(640)
        ->and($usedUrls)->toBe(['https://cdn.example.test/fallback-photo.png']);
});

test('UrlSafetyGuard allows a host with public IPv4 when ISP DNS also returns NAT64 ULA IPv6', function () {
    $guard = new UrlSafetyGuard(fn (): array => ['203.190.242.102', 'fd00:aa:bb:2140::cbbe:f266']);

    expect(fn () => $guard->assertPublic('https://awsimages.detik.net.id/photo.jpg'))->not->toThrow(Throwable::class);

    $privateIpv4Guard = new UrlSafetyGuard(fn (): array => ['127.0.0.1', '2602:ffe4:c54:277::ff']);
    expect(fn () => $privateIpv4Guard->assertPublic('https://evil.test/photo.jpg'))->toThrow(ValidationException::class);

    $privateIpv6OnlyGuard = new UrlSafetyGuard(fn (): array => ['fd00:aa:bb:2140::cbbe:f266']);
    expect(fn () => $privateIpv6OnlyGuard->assertPublic('https://ipv6-private.test/photo.jpg'))->toThrow(ValidationException::class);
});
