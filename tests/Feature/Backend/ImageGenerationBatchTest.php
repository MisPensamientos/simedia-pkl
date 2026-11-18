<?php

use App\Enums\ContentStatus;
use App\Enums\ContentType;
use App\Enums\FigureScene;
use App\Enums\ImageGenerationBatchStatus;
use App\Enums\ImageGenerationStatus;
use App\Enums\ImageStyle;
use App\Enums\VersionSource;
use App\Jobs\GenerateImageBatchJob;
use App\Models\Content;
use App\Models\ImageGenerationBatch;
use App\Models\InstagramAccount;
use App\Models\User;
use App\Services\ImageGeneration\CloudflareImageGenerator;
use App\Services\ImageGeneration\GeneratedImageStore;
use App\Services\ImageGeneration\ImageBatchRateLimiter;
use App\Services\ImageGeneration\ImageDraftWriter;
use App\Services\ImageGeneration\ImagePromptBuilder;
use App\Services\ImageGeneration\ImagePromptGuard;
use App\Services\ImageGeneration\ImageSubjectPlanner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/**
 * Image batches run on the queue and write into the selected text version, one slide at a time.
 *
 * The provider is faked at the HTTP boundary: Cloudflare's bytes are replaced with a tiny valid PNG
 * so the store, the JPEG conversion, and the draft writer all still run for real.
 */
function pngBytes(): string
{
    $image = imagecreatetruecolor(8, 8);
    $colour = imagecolorallocate($image, 20, 120, 200);
    imagefilledrectangle($image, 0, 0, 7, 7, $colour);

    ob_start();
    imagepng($image);
    $bytes = (string) ob_get_clean();
    imagedestroy($image);

    return $bytes;
}

function batchContent(User $user, int $slides = 3): Content
{
    $account = InstagramAccount::factory()->for($user)->create();

    $content = Content::factory()->for($user)->create([
        'title' => 'Harbour market at first light',
        'content_type' => ContentType::Carousel,
        'status' => ContentStatus::Draft,
        'news_source' => 'Kompas',
        'news_url' => 'https://regional.kompas.com/read/2026/10/25/harbour',
        'draft_ready_at' => now(),
    ]);

    $version = $content->versions()->create([
        'label' => 'Versi User #1',
        'source' => VersionSource::User,
        'headline' => 'Harbour market',
        'caption' => 'A caption',
        'hashtags' => ['#harbour'],
        'supporting_text' => 'Opening',
        'cover_category' => 'MARKET',
        'cover_handle' => 'sample.newsroom',
        'slide_headlines' => array_fill(0, $slides, 'Slide headline'),
        'slide_bodies' => array_fill(0, $slides, 'Slide body'),
        'slide_media_urls' => array_fill(0, $slides, ''),
        'user_edited' => true,
    ]);

    $content->forceFill(['selected_version_id' => $version->id])->save();
    $content->targets()->create([
        'instagram_account_id' => $account->id,
        'template_id' => 'simedia-carousel-newsroom',
    ]);

    return $content->refresh();
}

beforeEach(function () {
    Storage::fake('public');
    config([
        'services.image_generation.enabled' => true,
        'services.image_generation.driver' => 'cloudflare',
        'services.image_generation.cloudflare.account_id' => 'test-account',
        'services.image_generation.cloudflare.api_token' => 'test-token',
        'services.image_generation.cloudflare.model' => '@cf/black-forest-labs/flux-1-schnell',
        'services.image_generation.rate_limit_per_minute' => 10,
    ]);
});

test('a batch is created for the requested slides and queued', function () {
    Queue::fake();
    $user = User::factory()->create();
    $content = batchContent($user);

    $this->actingAs($user)->postJson("/api/v1/contents/{$content->id}/image-generations/batches", [
        'version_id' => $content->selected_version_id,
        'slide_indexes' => [0, 2],
    ])->assertStatus(202)
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.total_count', 2)
        ->assertJsonCount(2, 'data.items');

    Queue::assertPushed(GenerateImageBatchJob::class);
});

test('a slide that already has media is rejected rather than overwritten', function () {
    Queue::fake();
    $user = User::factory()->create();
    $content = batchContent($user);

    // The cover already has a picture the operator picked.
    $version = $content->versions()->find($content->selected_version_id);
    $urls = $version->slide_media_urls;
    $urls[0] = 'https://example.test/cover.jpg';
    $version->forceFill(['slide_media_urls' => $urls])->save();

    $this->actingAs($user)->postJson("/api/v1/contents/{$content->id}/image-generations/batches", [
        'version_id' => $content->selected_version_id,
        'slide_indexes' => [0],
    ])->assertStatus(422);
});

test('the job stores an image per slide and writes the urls into the version', function () {
    Http::fake([
        'api.cloudflare.com/*' => Http::response(pngBytes(), 200, ['Content-Type' => 'image/png']),
    ]);

    $user = User::factory()->create();
    $content = batchContent($user);

    $batch = new ImageGenerationBatch;
    $batch->forceFill([
        'content_id' => $content->id,
        'user_id' => $user->id,
        'version_id' => $content->selected_version_id,
        'status' => ImageGenerationBatchStatus::Pending,
    ])->save();

    foreach ([0, 1] as $index) {
        $batch->images()->create([
            'slide_index' => $index,
            'status' => ImageGenerationStatus::Pending,
            'prompt' => '[SCENE] A harbour at dawn',
        ]);
    }

    (new GenerateImageBatchJob($batch->id))->handle(
        app(CloudflareImageGenerator::class),
        app(GeneratedImageStore::class),
        app(ImageDraftWriter::class),
        app(ImageBatchRateLimiter::class),
        app(ImagePromptBuilder::class),
        app(ImageSubjectPlanner::class),
        app(ImagePromptGuard::class),
    );

    $batch->refresh();
    $version = $content->versions()->find($content->selected_version_id);

    expect($batch->status)->toBe(ImageGenerationBatchStatus::Completed)
        ->and($batch->images()->where('status', ImageGenerationStatus::Completed)->count())->toBe(2)
        ->and($version->slide_media_urls[0])->toContain('/storage/media/generated/')
        ->and($version->slide_media_urls[1])->toContain('/storage/media/generated/')
        // The slide the batch was not asked to draw stays as the operator left it.
        ->and($version->slide_media_urls[2])->toBe('');

    Storage::disk('public')->assertExists(
        str_replace('/storage/', '', parse_url($version->slide_media_urls[0], PHP_URL_PATH))
    );
});

test('the job sends the cover as the image reference', function () {
    config(['services.image_generation.cloudflare.model' => '@cf/black-forest-labs/flux-2-dev']);
    $user = User::factory()->create();
    $content = batchContent($user);
    $version = $content->versions()->find($content->selected_version_id);
    $version->forceFill([
        'slide_media_types' => ['image', 'image', 'image'],
        'slide_media_urls' => ['https://8.8.8.8/cover.jpg', '', ''],
        'slide_covers' => ['https://8.8.8.8/cover.jpg', '', ''],
    ])->save();

    Http::fake([
        'https://8.8.8.8/cover.jpg' => Http::response(pngBytes(), 200, ['Content-Type' => 'image/png']),
        'https://api.cloudflare.com/*' => Http::response([
            'result' => ['image' => base64_encode(pngBytes())],
        ], 200),
    ]);

    $batch = new ImageGenerationBatch;
    $batch->forceFill([
        'content_id' => $content->id,
        'user_id' => $user->id,
        'version_id' => $version->id,
        'status' => ImageGenerationBatchStatus::Pending,
        'scene_plan' => ['figure' => ['has_public_figure' => true, 'subject_kind' => 'politician', 'subject_name' => 'Menteri', 'reason' => 'Named official.']],
    ])->save();

    $batch->images()->create([
        'slide_index' => 0,
        'status' => ImageGenerationStatus::Pending,
        'prompt' => '[SCENE] A harbour at dawn',
    ]);

    (new GenerateImageBatchJob($batch->id))->handle(
        app(CloudflareImageGenerator::class),
        app(GeneratedImageStore::class),
        app(ImageDraftWriter::class),
        app(ImageBatchRateLimiter::class),
        app(ImagePromptBuilder::class),
        app(ImageSubjectPlanner::class),
        app(ImagePromptGuard::class),
    );

    Http::assertSent(fn ($request) => str_contains($request->url(), 'flux-2-dev')
        && str_contains($request->body(), 'input_image_0'));
});

test('a public figure batch uses the fixed press conference scene', function () {
    config([
        'services.river.api_key' => 'test-key',
        'services.river.base_url' => 'https://river.test/v1',
        'services.river.model' => 'test-model',
        'services.image_generation.cloudflare.model' => '@cf/black-forest-labs/flux-2-dev',
    ]);
    Http::fake([
        'river.test/*' => Http::response([
            'choices' => [[
                'message' => ['content' => json_encode([
                    'has_public_figure' => true,
                    'subject_kind' => 'politician',
                    'subject_name' => 'Menteri Kesehatan',
                    'reason' => 'Named official.',
                ])],
            ]],
        ]),
        'https://8.8.8.8/cover.jpg' => Http::response(pngBytes(), 200, ['Content-Type' => 'image/png']),
        'https://api.cloudflare.com/*' => Http::response([
            'result' => ['image' => base64_encode(pngBytes())],
        ], 200),
    ]);

    $user = User::factory()->create();
    $content = batchContent($user);
    $version = $content->versions()->find($content->selected_version_id);
    $version->forceFill([
        'slide_media_types' => ['image', 'image', 'image'],
        'slide_media_urls' => ['https://8.8.8.8/cover.jpg', '', ''],
        'slide_covers' => ['https://8.8.8.8/cover.jpg', '', ''],
    ])->save();

    $batch = new ImageGenerationBatch;
    $batch->forceFill([
        'content_id' => $content->id,
        'user_id' => $user->id,
        'version_id' => $version->id,
        'status' => ImageGenerationBatchStatus::Pending,
    ])->save();
    $batch->images()->create([
        'slide_index' => 0,
        'status' => ImageGenerationStatus::Pending,
        'prompt' => '[SCENE] Base prompt',
    ]);

    (new GenerateImageBatchJob($batch->id))->handle(
        app(CloudflareImageGenerator::class),
        app(GeneratedImageStore::class),
        app(ImageDraftWriter::class),
        app(ImageBatchRateLimiter::class),
        app(ImagePromptBuilder::class),
        app(ImageSubjectPlanner::class),
        app(ImagePromptGuard::class),
    );

    Http::assertSent(fn ($request) => str_contains($request->body(), 'political press-conference'));
});

test('only slide one uses the figure model and later slides stay face-free', function () {
    config([
        'services.river.api_key' => 'test-key',
        'services.river.base_url' => 'https://river.test/v1',
        'services.river.model' => 'test-model',
        'services.image_generation.cloudflare.model' => '@cf/black-forest-labs/flux-2-dev',
    ]);
    Http::fake([
        'river.test/*' => Http::response([
            'choices' => [[
                'message' => ['content' => json_encode([
                    'has_public_figure' => true,
                    'subject_kind' => 'politician',
                    'subject_name' => 'Menteri',
                    'reason' => 'Named official.',
                ])],
            ]],
        ]),
        'https://8.8.8.8/cover.jpg' => Http::response(pngBytes(), 200, ['Content-Type' => 'image/png']),
        'https://api.cloudflare.com/*' => Http::response([
            'result' => ['image' => base64_encode(pngBytes())],
        ], 200),
    ]);

    $user = User::factory()->create();
    $content = batchContent($user);
    $version = $content->versions()->find($content->selected_version_id);
    $version->forceFill([
        'slide_media_types' => ['image', 'image', 'image'],
        'slide_media_urls' => ['https://8.8.8.8/cover.jpg', '', ''],
        'slide_covers' => ['https://8.8.8.8/cover.jpg', '', ''],
    ])->save();

    $batch = new ImageGenerationBatch;
    $batch->forceFill([
        'content_id' => $content->id,
        'user_id' => $user->id,
        'version_id' => $version->id,
        'status' => ImageGenerationBatchStatus::Pending,
    ])->save();

    foreach ([0, 1, 2] as $index) {
        $batch->images()->create([
            'slide_index' => $index,
            'status' => ImageGenerationStatus::Pending,
            'prompt' => '[SCENE] Base prompt',
        ]);
    }

    (new GenerateImageBatchJob($batch->id))->handle(
        app(CloudflareImageGenerator::class),
        app(GeneratedImageStore::class),
        app(ImageDraftWriter::class),
        app(ImageBatchRateLimiter::class),
        app(ImagePromptBuilder::class),
        app(ImageSubjectPlanner::class),
        app(ImagePromptGuard::class),
    );

    $figure = 0;
    $schnell = 0;

    Http::assertSent(function ($request) use (&$figure, &$schnell) {
        if (str_contains($request->url(), 'flux-2-dev')) {
            $figure++;

            return str_contains($request->body(), 'political press-conference');
        }

        if (str_contains($request->url(), 'flux-1-schnell')) {
            $schnell++;

            return ! str_contains($request->body(), 'input_image_0');
        }

        return false;
    });

    expect($figure)->toBe(1)
        ->and($schnell)->toBe(2);
});

test('the first generated figure slide uses the press conference when the cover is source media', function () {
    config(['services.image_generation.cloudflare.model' => '@cf/black-forest-labs/flux-2-dev']);
    Http::fake([
        'https://8.8.8.8/cover.jpg' => Http::response(pngBytes(), 200, ['Content-Type' => 'image/png']),
        'https://api.cloudflare.com/*' => Http::response([
            'result' => ['image' => base64_encode(pngBytes())],
        ], 200),
    ]);

    $user = User::factory()->create();
    $content = batchContent($user);
    $version = $content->versions()->find($content->selected_version_id);
    $version->forceFill([
        'slide_media_types' => ['image', 'image', 'image'],
        'slide_media_urls' => ['https://8.8.8.8/cover.jpg', '', ''],
        'slide_covers' => ['https://8.8.8.8/cover.jpg', '', ''],
    ])->save();

    $batch = new ImageGenerationBatch;
    $batch->forceFill([
        'content_id' => $content->id,
        'user_id' => $user->id,
        'version_id' => $version->id,
        'status' => ImageGenerationBatchStatus::Pending,
        'scene_plan' => ['figure' => ['has_public_figure' => true, 'subject_kind' => 'politician', 'subject_name' => 'Menteri', 'reason' => 'Named official.']],
    ])->save();
    $batch->images()->create([
        'slide_index' => 1,
        'status' => ImageGenerationStatus::Pending,
        'prompt' => '[SCENE] Base prompt',
    ]);

    (new GenerateImageBatchJob($batch->id))->handle(
        app(CloudflareImageGenerator::class),
        app(GeneratedImageStore::class),
        app(ImageDraftWriter::class),
        app(ImageBatchRateLimiter::class),
        app(ImagePromptBuilder::class),
        app(ImageSubjectPlanner::class),
        app(ImagePromptGuard::class),
    );

    Http::assertSent(fn ($request) => str_contains($request->body(), 'political press-conference')
        && str_contains($request->body(), 'input_image_0'));
});

test('slide two keeps the political template when slide one is already source media', function () {
    Http::fake([
        'https://api.cloudflare.com/*' => Http::response([
            'result' => ['image' => base64_encode(pngBytes())],
        ], 200),
    ]);

    $user = User::factory()->create();
    $content = batchContent($user);
    $version = $content->versions()->find($content->selected_version_id);
    $version->forceFill(['slide_bodies' => ['', 'Warga mengantre membeli sembako', '']])->save();

    $batch = new ImageGenerationBatch;
    $batch->forceFill([
        'content_id' => $content->id,
        'user_id' => $user->id,
        'version_id' => $version->id,
        'status' => ImageGenerationBatchStatus::Pending,
        'scene_plan' => ['figure' => ['has_public_figure' => true, 'subject_kind' => 'politician', 'subject_name' => 'Menteri', 'reason' => 'Named official.']],
    ])->save();
    $batch->images()->create([
        'slide_index' => 1,
        'status' => ImageGenerationStatus::Pending,
        'prompt' => '[SCENE] Base prompt',
    ]);

    (new GenerateImageBatchJob($batch->id))->handle(
        app(CloudflareImageGenerator::class),
        app(GeneratedImageStore::class),
        app(ImageDraftWriter::class),
        app(ImageBatchRateLimiter::class),
        app(ImagePromptBuilder::class),
        app(ImageSubjectPlanner::class),
        app(ImagePromptGuard::class),
    );

    Http::assertSent(fn ($request) => str_contains($request->body(), 'political-citizen editorial scene')
        && str_contains($request->body(), 'Warga mengantre membeli sembako')
        && ! str_contains($request->body(), 'input_image_0'));
});

test('only the first pending figure slide uses FLUX.2 and the next uses Schnell', function () {
    config(['services.image_generation.cloudflare.model' => '@cf/black-forest-labs/flux-2-dev']);
    Http::fake([
        'https://8.8.8.8/cover.jpg' => Http::response(pngBytes(), 200, ['Content-Type' => 'image/png']),
        'https://api.cloudflare.com/*' => Http::response([
            'result' => ['image' => base64_encode(pngBytes())],
        ], 200),
    ]);

    $user = User::factory()->create();
    $content = batchContent($user);
    $version = $content->versions()->find($content->selected_version_id);
    $version->forceFill([
        'slide_media_types' => ['image', 'image', 'image'],
        'slide_media_urls' => ['https://8.8.8.8/cover.jpg', '', ''],
        'slide_covers' => ['https://8.8.8.8/cover.jpg', '', ''],
    ])->save();

    $batch = new ImageGenerationBatch;
    $batch->forceFill([
        'content_id' => $content->id,
        'user_id' => $user->id,
        'version_id' => $version->id,
        'status' => ImageGenerationBatchStatus::Pending,
        'scene_plan' => ['figure' => ['has_public_figure' => true, 'subject_kind' => 'politician', 'subject_name' => 'Menteri', 'reason' => 'Named official.']],
    ])->save();

    foreach ([1, 2] as $index) {
        $batch->images()->create([
            'slide_index' => $index,
            'status' => ImageGenerationStatus::Pending,
            'prompt' => '[SCENE] Base prompt',
        ]);
    }

    (new GenerateImageBatchJob($batch->id))->handle(
        app(CloudflareImageGenerator::class),
        app(GeneratedImageStore::class),
        app(ImageDraftWriter::class),
        app(ImageBatchRateLimiter::class),
        app(ImagePromptBuilder::class),
        app(ImageSubjectPlanner::class),
        app(ImagePromptGuard::class),
    );

    $dev = 0;
    $schnell = 0;

    Http::assertSent(function ($request) use (&$dev, &$schnell) {
        if (str_contains($request->url(), 'flux-2-dev')) {
            $dev++;

            return str_contains($request->body(), 'political press-conference');
        }

        if (str_contains($request->url(), 'flux-1-schnell')) {
            $schnell++;

            return ! str_contains($request->body(), 'political press-conference');
        }

        return false;
    });

    expect($dev)->toBe(1)->and($schnell)->toBe(1);
});

test('a weather batch does not use the press conference scene', function () {
    config([
        'services.river.api_key' => 'test-key',
        'services.river.base_url' => 'https://river.test/v1',
        'services.river.model' => 'test-model',
    ]);
    Http::fake([
        'river.test/*' => Http::response([
            'choices' => [[
                'message' => ['content' => json_encode([
                    'has_public_figure' => false,
                    'subject_name' => null,
                    'reason' => 'Weather story.',
                ])],
            ]],
        ]),
        'https://8.8.8.8/cover.jpg' => Http::response(pngBytes(), 200, ['Content-Type' => 'image/png']),
        'https://api.cloudflare.com/*' => Http::response([
            'result' => ['image' => base64_encode(pngBytes())],
        ], 200),
    ]);

    $user = User::factory()->create();
    $content = batchContent($user);
    $version = $content->versions()->find($content->selected_version_id);
    $version->forceFill([
        'slide_media_types' => ['image', 'image', 'image'],
        'slide_media_urls' => ['https://8.8.8.8/cover.jpg', '', ''],
        'slide_covers' => ['https://8.8.8.8/cover.jpg', '', ''],
    ])->save();

    $batch = new ImageGenerationBatch;
    $batch->forceFill([
        'content_id' => $content->id,
        'user_id' => $user->id,
        'version_id' => $version->id,
        'status' => ImageGenerationBatchStatus::Pending,
    ])->save();
    $batch->images()->create([
        'slide_index' => 1,
        'status' => ImageGenerationStatus::Pending,
        'prompt' => '[SCENE] Base prompt',
    ]);

    (new GenerateImageBatchJob($batch->id))->handle(
        app(CloudflareImageGenerator::class),
        app(GeneratedImageStore::class),
        app(ImageDraftWriter::class),
        app(ImageBatchRateLimiter::class),
        app(ImagePromptBuilder::class),
        app(ImageSubjectPlanner::class),
        app(ImagePromptGuard::class),
    );

    Http::assertNotSent(fn ($request) => str_contains($request->body(), 'press-conference podium'));
});

test('a public figure without a cover falls back to the contextual prompt', function () {
    config([
        'services.river.api_key' => 'test-key',
        'services.river.base_url' => 'https://river.test/v1',
        'services.river.model' => 'test-model',
    ]);
    Http::fake([
        'river.test/*' => Http::response([
            'choices' => [[
                'message' => ['content' => json_encode([
                    'has_public_figure' => true,
                    'subject_name' => 'Menteri Kesehatan',
                    'reason' => 'Named official.',
                ])],
            ]],
        ]),
        'https://api.cloudflare.com/*' => Http::response([
            'result' => ['image' => base64_encode(pngBytes())],
        ], 200),
    ]);

    $user = User::factory()->create();
    $content = batchContent($user);

    $batch = new ImageGenerationBatch;
    $batch->forceFill([
        'content_id' => $content->id,
        'user_id' => $user->id,
        'version_id' => $content->selected_version_id,
        'status' => ImageGenerationBatchStatus::Pending,
    ])->save();
    $batch->images()->create([
        'slide_index' => 1,
        'status' => ImageGenerationStatus::Pending,
        'prompt' => '[SCENE] Base prompt',
    ]);

    (new GenerateImageBatchJob($batch->id))->handle(
        app(CloudflareImageGenerator::class),
        app(GeneratedImageStore::class),
        app(ImageDraftWriter::class),
        app(ImageBatchRateLimiter::class),
        app(ImagePromptBuilder::class),
        app(ImageSubjectPlanner::class),
        app(ImagePromptGuard::class),
    );

    Http::assertNotSent(fn ($request) => str_contains($request->body(), 'press-conference podium'));
});

test('a daily free allocation failure fails fast instead of waiting', function () {
    config([
        'services.image_generation.driver' => 'cloudflare',
        'services.image_generation.cloudflare.account_id' => 'test-account',
        'services.image_generation.cloudflare.api_token' => 'test-token',
        'services.image_generation.cloudflare.model' => '@cf/black-forest-labs/flux-1-schnell',
    ]);
    Http::fake([
        'https://api.cloudflare.com/*' => Http::response([
            'errors' => [['message' => 'you have used up your daily free allocation of 10,000 neurons']],
        ], 429),
    ]);

    $user = User::factory()->create();
    $content = batchContent($user);
    $batch = new ImageGenerationBatch;
    $batch->forceFill([
        'content_id' => $content->id,
        'user_id' => $user->id,
        'version_id' => $content->selected_version_id,
        'status' => ImageGenerationBatchStatus::Pending,
    ])->save();
    $batch->images()->create([
        'slide_index' => 0,
        'status' => ImageGenerationStatus::Pending,
        'prompt' => '[SCENE] A harbour at dawn',
    ]);

    app(ImageBatchRateLimiter::class)->reset();
    (new GenerateImageBatchJob($batch->id))->handle(
        app(CloudflareImageGenerator::class),
        app(GeneratedImageStore::class),
        app(ImageDraftWriter::class),
        app(ImageBatchRateLimiter::class),
        app(ImagePromptBuilder::class),
        app(ImageSubjectPlanner::class),
        app(ImagePromptGuard::class),
    );

    expect($batch->refresh()->status)->toBe(ImageGenerationBatchStatus::Failed)
        ->and($batch->error)->toContain('daily free allocation');
});

test('a provider that refuses marks the batch failed and leaves the draft alone', function () {
    Http::fake([
        'api.cloudflare.com/*' => Http::response(['errors' => [['message' => 'nope']]], 400),
    ]);

    $user = User::factory()->create();
    $content = batchContent($user);

    $batch = new ImageGenerationBatch;
    $batch->forceFill([
        'content_id' => $content->id,
        'user_id' => $user->id,
        'version_id' => $content->selected_version_id,
        'status' => ImageGenerationBatchStatus::Pending,
    ])->save();

    $batch->images()->create([
        'slide_index' => 0,
        'status' => ImageGenerationStatus::Pending,
        'prompt' => '[SCENE] A harbour at dawn',
    ]);

    (new GenerateImageBatchJob($batch->id))->handle(
        app(CloudflareImageGenerator::class),
        app(GeneratedImageStore::class),
        app(ImageDraftWriter::class),
        app(ImageBatchRateLimiter::class),
        app(ImagePromptBuilder::class),
        app(ImageSubjectPlanner::class),
        app(ImagePromptGuard::class),
    );

    $version = $content->versions()->find($content->selected_version_id);

    expect($batch->refresh()->status)->toBe(ImageGenerationBatchStatus::Failed)
        ->and($batch->error)->not->toBeNull()
        ->and($version->slide_media_urls[0])->toBe('');
});

test('the prompt builder keeps the provider away from drawing text', function () {
    $user = User::factory()->create();
    $content = batchContent($user);
    $version = $content->versions()->find($content->selected_version_id);

    $prompt = app(ImagePromptBuilder::class)
        ->build($content, $version, 0, ImageStyle::Photo);

    expect($prompt)->toContain('[TEXT-FREE]')
        ->and($prompt)->toContain('[SCENE]')
        ->and($prompt)->toContain('[STYLE]')
        ->and($prompt)->toContain('[COMPOSITION]')
        ->and($prompt)->toContain('[NEGATIVE]');
});

test('the prompt derives its subject from the story instead of defaulting to a person', function () {
    $user = User::factory()->create();
    $content = batchContent($user);
    $version = $content->versions()->find($content->selected_version_id);

    $prompt = app(ImagePromptBuilder::class)
        ->build($content, $version, 1, ImageStyle::Photo, hasReference: true);

    expect($prompt)->toContain('[SUBJECT]')
        ->and($prompt)->toContain('Do not default to a person')
        ->and($prompt)->toContain('public figure')
        ->and($prompt)->toContain('bystanders')
        ->and($prompt)->toContain('behind or from the side')
        ->and($prompt)->toContain('never facing the camera')
        ->and($prompt)->toContain('If no reference image reaches you')
        ->and($prompt)->toContain('Harbour market at first light')
        ->and($prompt)->toContain('Slide body');
});

test('the prompt forbids recognizable faces when no reference image is supplied', function () {
    $user = User::factory()->create();
    $content = batchContent($user);
    $version = $content->versions()->find($content->selected_version_id);

    $prompt = app(ImagePromptBuilder::class)
        ->build($content, $version, 1, ImageStyle::Photo);

    expect($prompt)->toContain('No reference image')
        ->and($prompt)->toContain('back or side')
        ->and($prompt)->toContain('never a front-facing face');
});

test('a public figure prompt uses the fixed press conference scene', function () {
    $user = User::factory()->create();
    $content = batchContent($user);
    $version = $content->versions()->find($content->selected_version_id);

    $prompt = app(ImagePromptBuilder::class)->build(
        $content,
        $version,
        1,
        ImageStyle::Photo,
        figureScene: FigureScene::PressConference,
        hasReference: true,
    );

    expect($prompt)->toContain('[SCENE]')
        ->and($prompt)->toContain('press-conference podium')
        ->and($prompt)->toContain('two microphones')
        ->and($prompt)->toContain('same camera angle')
        ->and($prompt)->toContain('Only the face, hair, skin tone, and build come from the reference image')
        ->and($prompt)->toContain('Never invent a different recognizable person');
});

test('a political figure prompt uses the political press conference template', function () {
    $user = User::factory()->create();
    $content = batchContent($user);
    $version = $content->versions()->find($content->selected_version_id);

    $prompt = app(ImagePromptBuilder::class)->build(
        $content,
        $version,
        0,
        ImageStyle::Photo,
        figureScene: FigureScene::PoliticalPressConference,
        hasReference: true,
    );

    expect($prompt)->toContain('political press-conference')
        ->and($prompt)->toContain('government or party press-room')
        ->and($prompt)->toContain('Do not add flags with text');
});

test('slide two uses the political citizen template for a political story', function () {
    $user = User::factory()->create();
    $content = batchContent($user);
    $version = $content->versions()->find($content->selected_version_id);
    $version->forceFill(['slide_bodies' => ['', 'Warga mengantre membeli sembako', '']])->save();

    $prompt = app(ImagePromptBuilder::class)->build(
        $content,
        $version,
        1,
        ImageStyle::Photo,
        humanActivity: true,
        politicalActivity: true,
    );

    expect($prompt)->toContain('political-citizen editorial scene')
        ->and($prompt)->toContain('Warga mengantre membeli sembako')
        ->and($prompt)->toContain('clearly different facial features')
        ->and($prompt)->not->toContain('press-conference podium')
        ->and($prompt)->not->toContain('The reference image is the only source of identity');
});

test('slide two allows distinct people doing the news activity', function () {
    $user = User::factory()->create();
    $content = batchContent($user);
    $version = $content->versions()->find($content->selected_version_id);

    $prompt = app(ImagePromptBuilder::class)->build(
        $content,
        $version,
        1,
        ImageStyle::Photo,
        humanActivity: true,
    );

    expect($prompt)->toContain('ordinary people')
        ->and($prompt)->toContain('clearly different facial features')
        ->and($prompt)->toContain('Avoid AI slop')
        ->and($prompt)->not->toContain('press-conference podium')
        ->and($prompt)->not->toContain('The reference image is the only source of identity');
});

test('the fixed figure scene replaces the slide-copy scene', function () {
    $user = User::factory()->create();
    $content = batchContent($user);
    $version = $content->versions()->find($content->selected_version_id);

    $prompt = app(ImagePromptBuilder::class)->build(
        $content,
        $version,
        1,
        ImageStyle::Photo,
        scene: 'A harbour market at dawn with fishing boats',
        figureScene: FigureScene::PressConference,
        hasReference: true,
    );

    expect($prompt)->not->toContain('fishing boats')
        ->and($prompt)->toContain('press-conference podium');
});

test('a long scene keeps the negative block in the stored prompt', function () {
    $user = User::factory()->create();
    $content = batchContent($user);
    $version = $content->versions()->find($content->selected_version_id);

    $prompt = app(ImagePromptBuilder::class)
        ->build($content, $version, 1, ImageStyle::Photo, scene: str_repeat('Long detail ', 80));

    expect($prompt)->toContain('[NEGATIVE]');
});

test('a video cover is the reference image for generated slides', function () {
    $user = User::factory()->create();
    $content = batchContent($user);
    $version = $content->versions()->find($content->selected_version_id);
    $version->forceFill([
        'slide_media_types' => ['video', 'image', 'image'],
        'slide_media_urls' => ['https://8.8.8.8/reel.mp4', '', ''],
        'slide_covers' => ['https://8.8.8.8/reel-cover.jpg', '', ''],
    ])->save();

    expect(app(ImagePromptBuilder::class)->referenceImage($version))
        ->toBe('https://8.8.8.8/reel-cover.jpg');
});

test('a video without a cover does not become an image reference', function () {
    $user = User::factory()->create();
    $content = batchContent($user);
    $version = $content->versions()->find($content->selected_version_id);
    $version->forceFill([
        'slide_media_types' => ['video', 'image', 'image'],
        'slide_media_urls' => ['https://8.8.8.8/reel.mp4', '', ''],
        'slide_covers' => ['', '', ''],
    ])->save();

    expect(app(ImagePromptBuilder::class)->referenceImage($version))->toBeNull();
});

test('a legacy reel URL without a media type does not become an image reference', function () {
    $user = User::factory()->create();
    $content = batchContent($user);
    $version = $content->versions()->find($content->selected_version_id);
    $version->forceFill([
        'slide_media_types' => null,
        'slide_media_urls' => ['https://8.8.8.8/reel.mp4', '', ''],
        'slide_covers' => ['', '', ''],
    ])->save();

    expect(app(ImagePromptBuilder::class)->referenceImage($version))->toBeNull();
});

test('the first image slide is the reference when the cover has no video', function () {
    $user = User::factory()->create();
    $content = batchContent($user);
    $version = $content->versions()->find($content->selected_version_id);
    $version->forceFill([
        'slide_media_types' => ['image', 'image', 'image'],
        'slide_media_urls' => ['https://8.8.8.8/cover.jpg', '', ''],
        'slide_covers' => ['', '', ''],
    ])->save();

    expect(app(ImagePromptBuilder::class)->referenceImage($version))
        ->toBe('https://8.8.8.8/cover.jpg');
});

test('an image batch needs an active provider before it can start', function () {
    Queue::fake();
    config(['services.image_generation.enabled' => false]);

    $user = User::factory()->create();
    $content = batchContent($user);

    $this->actingAs($user)->postJson("/api/v1/contents/{$content->id}/image-generations/batches", [
        'version_id' => $content->selected_version_id,
        'slide_indexes' => [0],
    ])->assertStatus(503);
});
