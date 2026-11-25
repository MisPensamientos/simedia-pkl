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
        'services.google_ai.api_key' => 'test-key',
        'services.google_ai.base_url' => 'https://google-ai.test/v1beta',
        'services.google_ai.model' => 'gemini-primary',
        'services.google_ai.fallback_model' => null,
        'services.google_ai.retry_attempts' => 4,
        'services.google_ai.retry_delay_ms' => 1500,
        'services.google_ai.batch_pace_ms' => 0,
    ]);
});

test('google ai retries transient 503 responses with exponential backoff and succeeds', function () {
    Http::fake([
        'https://google-ai.test/v1beta/models/gemini-primary:generateContent' => Http::sequence()
            ->push(['error' => 'overloaded'], 503)
            ->push(['error' => 'overloaded'], 503)
            ->push([
                'candidates' => [[
                    'content' => ['parts' => [['text' => json_encode(['headline' => 'Recovered'])]]],
                ]],
            ], 200),
    ]);

    $result = app(GoogleAiTextGenerator::class)->generate(['topic' => 'test']);

    expect($result)->toBe(['headline' => 'Recovered']);
    Sleep::assertSleptTimes(2);
});

test('google ai falls back to fallback_model when primary model keeps returning 503', function () {
    config([
        'services.google_ai.fallback_model' => 'gemini-fallback',
        'services.google_ai.retry_attempts' => 2,
    ]);

    Http::fake([
        'https://google-ai.test/v1beta/models/gemini-primary:generateContent' => Http::response(['error' => 'overloaded'], 503),
        'https://google-ai.test/v1beta/models/gemini-fallback:generateContent' => Http::response([
            'candidates' => [[
                'content' => ['parts' => [['text' => json_encode(['headline' => 'From fallback'])]]],
            ]],
        ], 200),
    ]);

    $result = app(GoogleAiTextGenerator::class)->generate(['topic' => 'test']);

    expect($result)->toBe(['headline' => 'From fallback']);
});

test('batch job automatically repairs a carousel closing slide that fails CTA validation', function () {
    config(['services.image_generation.enabled' => false]);

    Http::fake([
        'https://google-ai.test/v1beta/models/gemini-primary:generateContent' => Http::sequence()
            ->push([
                'candidates' => [[
                    'content' => ['parts' => [['text' => json_encode([
                        'headline' => 'Pelabuhan baru dibuka',
                        'supporting_text' => 'Aktivitas bongkar muat mulai berjalan pagi ini.',
                        'cover_category' => 'EKONOMI',
                        'caption' => 'Pelabuhan baru resmi beroperasi.',
                        'hashtags' => ['#Pelabuhan'],
                        'slide_headlines' => ['Pelabuhan baru dibuka', 'Kesimpulan'],
                        'slide_bodies' => ['Aktivitas bongkar muat mulai berjalan pagi ini.', 'Ikuti akun ini untuk update terbaru.'],
                    ])]]],
                ]],
            ])
            ->push([
                'candidates' => [[
                    'content' => ['parts' => [['text' => json_encode([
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
                    ])]]],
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

test('GoogleAiTextGenerator disables thinking by default via thinkingConfig', function () {
    Http::fake([
        '*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => '{"headline":"Fast"}']]]]],
        ]),
    ]);

    expect(app(GoogleAiTextGenerator::class)->generate(['topic' => 'fast']))->toBe(['headline' => 'Fast']);

    Http::assertSent(fn ($request): bool => ($request['generationConfig']['thinkingConfig']['thinkingBudget'] ?? null) === 0
        && ($request['generationConfig']['maxOutputTokens'] ?? null) === 4096);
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
