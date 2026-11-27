<?php

use App\Enums\AiGenerationStatus;
use App\Jobs\GenerateContentBatchJob;
use App\Jobs\GenerateContentTextJob;
use App\Models\Content;
use App\Models\ContentBatch;
use App\Models\ContentGeneration;
use App\Models\InstagramAccount;
use App\Models\User;
use App\Services\Ai\GoogleAiTextGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

uses(RefreshDatabase::class);

beforeEach(function () {
    Sleep::fake();
    config([
        'services.ninerouter.api_key' => 'test-key',
        'services.ninerouter.base_url' => 'https://9router.test/v1',
        'services.ninerouter.model' => 'rvr/deepseek-ai/DeepSeek-V4.1-Flash-1017',
        'services.ninerouter.retry_attempts' => 4,
        'services.ninerouter.retry_delay_ms' => 500,
        'services.ninerouter.batch_pace_ms' => 0,
    ]);
});

test('9router retries transient 503 responses with backoff and succeeds', function () {
    Http::fake([
        'https://9router.test/v1/chat/completions' => Http::sequence()
            ->push(['error' => 'overloaded'], 503)
            ->push(['error' => 'overloaded'], 503)
            ->push([
                'choices' => [[
                    'message' => ['content' => json_encode(['headline' => 'Recovered'])],
                ]],
            ], 200),
    ]);

    $result = app(GoogleAiTextGenerator::class)->generate(['topic' => 'test']);

    expect($result)->toBe(['headline' => 'Recovered']);
    Sleep::assertSleptTimes(2);
});

test('batch job automatically repairs a carousel closing slide that fails CTA validation', function () {
    config(['services.image_generation.enabled' => false]);

    Http::fake([
        'https://9router.test/v1/chat/completions' => Http::sequence()
            ->push([
                'choices' => [[
                    'message' => ['content' => json_encode([
                        'headline' => 'Pelabuhan baru dibuka',
                        'supporting_text' => 'Aktivitas bongkar muat mulai berjalan pagi ini.',
                        'cover_category' => 'EKONOMI',
                        'caption' => 'Pelabuhan baru resmi beroperasi.',
                        'hashtags' => ['#Pelabuhan'],
                        'slide_headlines' => ['Pelabuhan baru dibuka', 'Kesimpulan'],
                        'slide_bodies' => ['Aktivitas bongkar muat mulai berjalan pagi ini.', 'Ikuti akun ini untuk update terbaru.'],
                    ])],
                ]],
            ])
            ->push([
                'choices' => [[
                    'message' => ['content' => json_encode([
                        'headline' => 'Pelabuhan baru dibuka',
                        'supporting_text' => 'Aktivitas bongkar muat mulai berjalan pagi ini.',
                        'cover_category' => 'EKONOMI',
                        'caption' => 'Pelabuhan baru resmi beroperasi.',
                        'hashtags' => ['#Pelabuhan'],
                        'slide_headlines' => ['Pelabuhan baru dibuka', 'Harapan distribusi logistik'],
                        'slide_bodies' => [
                            'Aktivitas bongkar muat mulai berjalan pagi ini.',
                            'Kehadiran pelabuhan ini diharapkan mempercepat arus logistik daerah sepanjang tahun.',
                        ],
                    ])],
                ]],
            ]),
    ]);

    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create([
        'username' => 'batch_acct',
        'status' => InstagramAccount::STATUS_CONNECTED,
        'location' => 'Kalimantan Selatan',
        'template_id' => 'simedia-single-portal',
    ]);
    $batch = ContentBatch::query()->create([
        'user_id' => $user->id,
        'title' => 'Pelabuhan baru',
        'reference_type' => 'national',
        'reference_label' => 'Pelabuhan baru',
        'reference_summary' => 'Pelabuhan baru resmi beroperasi.',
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

    expect($batch->refresh()->status)->toBe('completed')
        ->and($batch->items()->first()->error)->toBeNull();
});

test('GenerateContentTextJob failed hook marks a timed-out processing generation as failed', function () {
    $user = User::factory()->create();
    $content = Content::factory()->for($user)->create();
    $generation = ContentGeneration::query()->forceCreate([
        'content_id' => $content->id,
        'user_id' => $user->id,
        'scope' => 'all',
        'status' => AiGenerationStatus::Processing,
        'input' => [],
    ]);

    (new GenerateContentTextJob($generation->id))
        ->failed(new RuntimeException('App\\Jobs\\GenerateContentTextJob has timed out.'));

    $generation->refresh();

    expect($generation->status)->toBe(AiGenerationStatus::Failed)
        ->and($generation->error)->toContain('timed out');
});
