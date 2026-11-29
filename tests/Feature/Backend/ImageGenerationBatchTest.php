<?php

use App\Enums\ContentStatus;
use App\Enums\ContentType;
use App\Enums\ImageGenerationBatchStatus;
use App\Enums\ImageGenerationStatus;
use App\Enums\ImageStyle;
use App\Enums\VersionSource;
use App\Jobs\GenerateImageBatchJob;
use App\Models\Content;
use App\Models\ImageGeneration;
use App\Models\ImageGenerationBatch;
use App\Models\InstagramAccount;
use App\Models\User;
use App\Services\ImageGeneration\CloudflareImageGenerator;
use App\Services\ImageGeneration\GeneratedImageStore;
use App\Services\ImageGeneration\ImageBatchRateLimiter;
use App\Services\ImageGeneration\ImageDraftWriter;
use App\Services\ImageGeneration\ImagePromptBuilder;
use App\Services\ImageGeneration\ImagePromptGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

function batchPngBytes(): string
{
    $image = imagecreatetruecolor(8, 8);
    imagefilledrectangle($image, 0, 0, 7, 7, imagecolorallocate($image, 20, 120, 200));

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

function runBatch(ImageGenerationBatch $batch): void
{
    (new GenerateImageBatchJob($batch->id))->handle(
        app(CloudflareImageGenerator::class),
        app(GeneratedImageStore::class),
        app(ImageDraftWriter::class),
        app(ImageBatchRateLimiter::class),
        app(ImagePromptBuilder::class),
        app(ImagePromptGuard::class),
    );
}

beforeEach(function () {
    Storage::fake('public');
    config([
        'services.ninerouter.api_key' => null,
        'services.image_generation.enabled' => true,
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
    $version = $content->versions()->find($content->selected_version_id);
    $urls = $version->slide_media_urls;
    $urls[0] = 'https://example.test/cover.jpg';
    $version->forceFill(['slide_media_urls' => $urls])->save();

    $this->actingAs($user)->postJson("/api/v1/contents/{$content->id}/image-generations/batches", [
        'version_id' => $content->selected_version_id,
        'slide_indexes' => [0],
    ])->assertStatus(422);
});

test('a per-slide style override reaches that slide prompt only', function () {
    Queue::fake();
    $user = User::factory()->create();
    $content = batchContent($user);

    $this->actingAs($user)->postJson("/api/v1/contents/{$content->id}/image-generations/batches", [
        'version_id' => $content->selected_version_id,
        'slide_indexes' => [0, 2],
        'styles' => ['2' => 'anime'],
    ])->assertStatus(202);

    $prompts = ImageGeneration::query()->orderBy('slide_index')->pluck('prompt', 'slide_index');

    expect($prompts[0])->toContain('documentary photograph')
        ->and($prompts[2])->toContain('anime illustration')
        ->and($prompts[2])->not->toContain('documentary photograph');
});

test('a style for a slide outside the batch is rejected', function () {
    Queue::fake();
    $user = User::factory()->create();
    $content = batchContent($user);

    $this->actingAs($user)->postJson("/api/v1/contents/{$content->id}/image-generations/batches", [
        'version_id' => $content->selected_version_id,
        'slide_indexes' => [0],
        'styles' => ['2' => 'anime'],
    ])->assertStatus(422)->assertJsonValidationErrors('styles');
});

test('replace lets an operator redraw a slide that already has a picture', function () {
    Queue::fake();
    $user = User::factory()->create();
    $content = batchContent($user);
    $version = $content->versions()->find($content->selected_version_id);
    $urls = $version->slide_media_urls;
    $urls[0] = 'https://example.test/cover.jpg';
    $version->forceFill(['slide_media_urls' => $urls])->save();

    $this->actingAs($user)->postJson("/api/v1/contents/{$content->id}/image-generations/batches", [
        'version_id' => $content->selected_version_id,
        'slide_indexes' => [0],
        'replace' => true,
    ])->assertStatus(202);
});

test('the job stores an image per slide and writes the urls into the version', function () {
    Http::fake([
        'api.cloudflare.com/*' => Http::response(batchPngBytes(), 200, ['Content-Type' => 'image/png']),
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

    runBatch($batch);

    $version = $content->versions()->find($content->selected_version_id);

    expect($batch->refresh()->status)->toBe(ImageGenerationBatchStatus::Completed)
        ->and($batch->images()->where('status', ImageGenerationStatus::Completed)->count())->toBe(2)
        ->and($version->slide_media_urls[0])->toContain('/storage/media/generated/')
        ->and($version->slide_media_urls[1])->toContain('/storage/media/generated/')
        ->and($version->slide_media_urls[2])->toBe('');
});

test('slide two and later use anonymous faces and never send a reference', function () {
    Http::fake([
        'api.cloudflare.com/*' => Http::response(batchPngBytes(), 200, ['Content-Type' => 'image/png']),
    ]);

    $user = User::factory()->create();
    $content = batchContent($user);
    $version = $content->versions()->find($content->selected_version_id);
    $version->forceFill([
        'slide_media_urls' => ['https://example.test/cover.jpg', '', ''],
    ])->save();

    $batch = new ImageGenerationBatch;
    $batch->forceFill([
        'content_id' => $content->id,
        'user_id' => $user->id,
        'version_id' => $content->selected_version_id,
        'status' => ImageGenerationBatchStatus::Pending,
    ])->save();

    foreach ([1, 2] as $index) {
        $batch->images()->create([
            'slide_index' => $index,
            'status' => ImageGenerationStatus::Pending,
            'prompt' => '',
        ]);
    }

    runBatch($batch);

    $prompts = $batch->images()->orderBy('slide_index')->pluck('prompt');

    expect($prompts)->toHaveCount(2)
        ->and($prompts[0])->toContain('Faces may be visible')
        ->and($prompts[0])->toContain('nobody resembles a named public figure')
        ->and($prompts[1])->toContain('Faces may be visible');

    Http::assertSent(fn ($request) => str_contains($request->url(), 'flux-1-schnell')
        && str_contains((string) $request->header('Content-Type')[0], 'application/json')
        && ! str_contains($request->body(), 'input_image_0'));
    Http::assertSentCount(2);
});

test('the cover prompt stays face-free', function () {
    $user = User::factory()->create();
    $content = batchContent($user);
    $version = $content->versions()->find($content->selected_version_id);

    $prompt = app(ImagePromptBuilder::class)->build($content, $version, 0, ImageStyle::Photo);

    expect($prompt)->toContain('Do not show recognizable faces')
        ->and($prompt)->not->toContain('Faces may be visible');
});

test('a daily free allocation failure fails fast instead of waiting', function () {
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
    runBatch($batch);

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

    runBatch($batch);

    $version = $content->versions()->find($content->selected_version_id);

    expect($batch->refresh()->status)->toBe(ImageGenerationBatchStatus::Failed)
        ->and($batch->error)->not->toBeNull()
        ->and($version->slide_media_urls[0])->toBe('');
});

test('the prompt builder keeps the provider away from drawing text', function () {
    $user = User::factory()->create();
    $content = batchContent($user);
    $version = $content->versions()->find($content->selected_version_id);

    $prompt = app(ImagePromptBuilder::class)->build($content, $version, 0, ImageStyle::Photo);

    expect($prompt)->toContain('[TEXT-FREE]')
        ->and($prompt)->toContain('[SCENE]')
        ->and($prompt)->toContain('[STYLE]')
        ->and($prompt)->toContain('[COMPOSITION]')
        ->and($prompt)->toContain('[NEGATIVE]');
});

test('a long scene keeps the negative block in the stored prompt', function () {
    $user = User::factory()->create();
    $content = batchContent($user);
    $version = $content->versions()->find($content->selected_version_id);

    $prompt = app(ImagePromptBuilder::class)->build(
        $content,
        $version,
        1,
        ImageStyle::Photo,
        scene: str_repeat('Long detail ', 80),
    );

    expect($prompt)->toContain('[NEGATIVE]');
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

test('the provider payload carries only a prompt and a step count', function () {
    // Cloudflare answers any other property with HTTP 400:
    //   AiError: Bad input: Error: Additional or unevaluated properties '/seed' at '/' not allowed
    $payloads = [];

    Http::fake(function ($request) use (&$payloads) {
        $payloads[] = $request->data();

        return Http::response(batchPngBytes(), 200, ['Content-Type' => 'image/png']);
    });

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
        'prompt' => '',
    ]);

    runBatch($batch);

    expect($payloads)->toHaveCount(1);

    $keys = array_keys($payloads[0]);
    sort($keys);

    expect($keys)->toBe(['prompt', 'steps'])
        ->and($payloads[0]['prompt'])->toContain('Indonesian setting')
        ->and($payloads[0]['steps'])->toBeInt();
});

test('a single-slide redraw honors the requested style override', function () {
    Queue::fake();

    $user = User::factory()->create();
    $content = batchContent($user);

    $response = $this->actingAs($user)->postJson("/api/v1/contents/{$content->id}/image-generations/batches", [
        'version_id' => $content->selected_version_id,
        'slide_indexes' => [0],
        'replace' => true,
        'style' => ImageStyle::FilmNoir->value,
    ])->assertStatus(202);

    $batch = ImageGenerationBatch::query()->findOrFail($response->json('data.id'));
    $prompt = $batch->images()->where('slide_index', 0)->value('prompt');

    expect($prompt)->toContain('film noir still');
});
