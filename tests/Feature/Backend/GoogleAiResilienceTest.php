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

test('GoogleAiTextGenerator omits thinkingConfig for lite models and caches 429 cooldown to skip primary on next call', function () {
    config([
        'services.google_ai.model' => 'gemini-3.5-flash',
        'services.google_ai.fallback_model' => 'gemini-3.5-flash-lite',
        'services.google_ai.retry_attempts' => 3,
        'services.google_ai.retry_delay_ms' => 0,
        'services.google_ai.rate_limit_cooldown_seconds' => 60,
    ]);

    Http::fake([
        '*/models/gemini-3.5-flash:generateContent' => Http::response(['error' => ['message' => 'Quota exceeded']], 429),
        '*/models/gemini-3.5-flash-lite:generateContent' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => '{"headline":"From Lite"}']]]]],
        ]),
    ]);

    $generator = app(GoogleAiTextGenerator::class);

    // First call hits 429 on primary, switches to lite (without thinkingConfig), and puts primary on cooldown.
    expect($generator->generate(['topic' => 'first']))->toBe(['headline' => 'From Lite']);

    // Second call skips primary completely and goes straight to lite.
    expect($generator->generate(['topic' => 'second']))->toBe(['headline' => 'From Lite']);

    Http::assertSent(fn ($request): bool => str_contains($request->url(), 'gemini-3.5-flash-lite')
        && ! isset($request['generationConfig']['thinkingConfig']));

    $primaryHits = collect(Http::recorded())->filter(fn ($pair) => str_contains($pair[0]->url(), 'gemini-3.5-flash:generateContent'))->count();
    $liteHits = collect(Http::recorded())->filter(fn ($pair) => str_contains($pair[0]->url(), 'gemini-3.5-flash-lite:generateContent'))->count();

    expect($primaryHits)->toBe(1)
        ->and($liteHits)->toBe(2);
});

test('GoogleAiTextGenerator fast-switches on 503 and caches cooldown so subsequent calls skip primary', function () {
    config([
        'services.google_ai.model' => 'gemini-3.5-flash',
        'services.google_ai.fallback_model' => 'gemini-3.5-flash-lite',
        'services.google_ai.retry_attempts' => 4,
        'services.google_ai.retry_delay_ms' => 0,
        'services.google_ai.rate_limit_cooldown_seconds' => 90,
    ]);

    Http::fake([
        '*/models/gemini-3.5-flash:generateContent' => Http::response(['error' => ['message' => 'High demand']], 503),
        '*/models/gemini-3.5-flash-lite:generateContent' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => '{"headline":"Fast 503 fallback"}']]]]],
        ]),
    ]);

    $generator = app(GoogleAiTextGenerator::class);

    // First call tries primary at most twice (fail-fast), then switches to lite and marks primary in cooldown.
    expect($generator->generate(['topic' => 'one']))->toBe(['headline' => 'Fast 503 fallback']);
    // Second call skips primary completely.
    expect($generator->generate(['topic' => 'two']))->toBe(['headline' => 'Fast 503 fallback']);

    $primaryHits = collect(Http::recorded())->filter(fn ($pair) => str_contains($pair[0]->url(), 'gemini-3.5-flash:generateContent'))->count();
    $liteHits = collect(Http::recorded())->filter(fn ($pair) => str_contains($pair[0]->url(), 'gemini-3.5-flash-lite:generateContent'))->count();

    expect($primaryHits)->toBe(2)
        ->and($liteHits)->toBe(2);
});

test('GoogleAiTextGenerator falls back to optional River when all Google models fail transiently', function () {
    config([
        'services.google_ai.model' => 'gemini-3.5-flash',
        'services.google_ai.fallback_model' => 'gemini-3.5-flash-lite',
        'services.google_ai.retry_attempts' => 2,
        'services.google_ai.retry_delay_ms' => 0,
        'services.river.api_key' => 'river-secret',
        'services.river.base_url' => 'https://river.test/v1',
        'services.river.model' => 'deepseek-ai/DeepSeek-V4.1-Flash-1017',
    ]);

    Http::fake([
        '*/models/gemini-3.5-flash:generateContent' => Http::response(['error' => ['message' => 'Quota exceeded']], 429),
        '*/models/gemini-3.5-flash-lite:generateContent' => Http::response(['error' => ['message' => 'High demand']], 503),
        'https://river.test/v1/chat/completions' => Http::response([
            'choices' => [['message' => ['content' => '{"headline":"Saved by River"}']]],
        ]),
    ]);

    expect(app(GoogleAiTextGenerator::class)->generate(['topic' => 'outage']))
        ->toBe(['headline' => 'Saved by River']);

    Http::assertSent(fn ($request): bool => $request->url() === 'https://river.test/v1/chat/completions'
        && $request->hasHeader('Authorization', 'Bearer river-secret')
        && $request['model'] === 'deepseek-ai/DeepSeek-V4.1-Flash-1017');
});

test('GoogleAiTextGenerator retries once without thinkingConfig when a model rejects it with HTTP 400', function () {
    config([
        'services.google_ai.model' => 'gemini-custom-model',
        'services.google_ai.fallback_model' => null,
        'services.google_ai.retry_attempts' => 2,
        'services.google_ai.retry_delay_ms' => 0,
    ]);

    Http::fake([
        '*/models/gemini-custom-model:generateContent' => Http::sequence()
            ->push(['error' => ['message' => 'Request contains an invalid argument.']], 400)
            ->push(['candidates' => [['content' => ['parts' => [['text' => '{"headline":"Recovered 400"}']]]]]]),
    ]);

    expect(app(GoogleAiTextGenerator::class)->generate(['topic' => 'test']))->toBe(['headline' => 'Recovered 400']);

    $recorded = Http::recorded();
    expect($recorded)->toHaveCount(2)
        ->and(isset($recorded[0][0]['generationConfig']['thinkingConfig']))->toBeTrue()
        ->and(isset($recorded[1][0]['generationConfig']['thinkingConfig']))->toBeFalse();
});

test('GenerateContentBatchJob failed hook marks stuck running batch and items as failed', function () {
    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create([
        'username' => 'stuck_acct',
        'status' => InstagramAccount::STATUS_CONNECTED,
    ]);
    $batch = ContentBatch::query()->create([
        'user_id' => $user->id,
        'title' => 'Stuck batch',
        'reference_type' => 'national',
        'reference_label' => 'Stuck batch',
        'format' => 'Single Image',
        'slide_count' => 1,
        'status' => 'running',
        'total' => 1,
    ]);
    $batch->items()->create([
        'instagram_account_id' => $account->id,
        'status' => 'running',
    ]);

    (new GenerateContentBatchJob($batch->id))
        ->failed(new RuntimeException('App\\Jobs\\GenerateContentBatchJob has timed out.'));

    $batch->refresh();
    expect($batch->status)->toBe('failed')
        ->and($batch->failed)->toBe(1)
        ->and($batch->items()->first()->status)->toBe('failed');
});
