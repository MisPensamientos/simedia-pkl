<?php

use App\Enums\AiGenerationStatus;
use App\Enums\ContentStatus;
use App\Enums\ContentType;
use App\Enums\VersionSource;
use App\Jobs\GenerateContentTextJob;
use App\Models\Content;
use App\Models\ContentGeneration;
use App\Models\InstagramAccount;
use App\Models\Schedule;
use App\Models\User;
use App\Services\Ai\GoogleAiTextGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

/**
 * Text generation is asynchronous by design: the endpoint creates a row and dispatches a job, and
 * the page polls. These tests run the job inline so the assertions are about the result, not the
 * queue.
 */
function aiReply(array $payload): array
{
    return [
        'choices' => [[
            'message' => ['content' => json_encode($payload)],
        ]],
    ];
}

function carouselDraft(User $user, int $slides = 3): Content
{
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
        'headline' => 'Old headline',
        'caption' => 'Old caption',
        'hashtags' => ['#old'],
        'supporting_text' => 'Old opening',
        'cover_category' => 'NEWS',
        'cover_handle' => 'sample.newsroom',
        'slide_headlines' => array_fill(0, $slides, 'Old slide headline'),
        'slide_bodies' => array_fill(0, $slides, 'Old slide body'),
        'user_edited' => true,
    ]);

    $content->forceFill(['selected_version_id' => $version->id])->save();

    return $content->refresh();
}

beforeEach(function () {
    config([
        'services.ninerouter.api_key' => 'test-key',
        'services.ninerouter.base_url' => 'https://google.test/v1',
        'services.ninerouter.model' => 'rvr/deepseek-ai/DeepSeek-V4.1-Flash-1017',
    ]);
});

test('a Reels draft can use AI composition', function () {
    Queue::fake();
    $user = User::factory()->create();
    $content = carouselDraft($user);
    $content->forceFill(['content_type' => ContentType::Reels])->save();

    $this->actingAs($user)->postJson("/api/v1/contents/{$content->id}/generations", [
        'version_id' => $content->selected_version_id,
        'scope' => 'all',
    ])->assertStatus(202);

    Queue::assertPushed(GenerateContentTextJob::class);
});

test('a generation stores a pending row and returns 202 with its id', function () {
    // The endpoint's contract is "accept and queue", so the job is faked: what the job does with the
    // provider is covered by the tests below.
    Queue::fake();
    $user = User::factory()->create();
    $content = carouselDraft($user);
    $versionId = $content->selected_version_id;

    $response = $this->actingAs($user)->postJson("/api/v1/contents/{$content->id}/generations", [
        'version_id' => $versionId,
        'scope' => 'all',
    ])->assertStatus(202);

    $id = $response->json('data.id');
    $generation = ContentGeneration::query()->find($id);

    expect($generation)->not->toBeNull()
        ->and($generation->status)->toBe(AiGenerationStatus::Pending)
        ->and($generation->user_id)->toBe($user->id);

    Queue::assertPushed(GenerateContentTextJob::class, fn (GenerateContentTextJob $job): bool => $job->generationId === $generation->id);
});

test('an ai version keeps the source reference fields', function () {
    Http::fake([
        'google.test/*' => Http::response(aiReply([
            'headline' => 'New headline',
            'supporting_text' => 'New opening',
            'cover_category' => 'MARKET',
            'caption' => 'New caption',
            'hashtags' => ['#harbour'],
            'slide_headlines' => ['Cover title', 'Middle title', 'Closing conclusion'],
            'slide_bodies' => ['Cover body', 'Middle body', 'Keputusan ini menutup polemik yang panjang.'],
        ])),
    ]);

    $user = User::factory()->create();
    $content = carouselDraft($user, 3);
    $source = $content->versions()->find($content->selected_version_id);
    $source->forceFill([
        'slide_media_types' => ['image', 'image', 'image'],
        'slide_media_urls' => ['https://8.8.8.8/cover.jpg', '', ''],
        'slide_framings' => [['zoom' => 1], ['zoom' => 1], ['zoom' => 1]],
        'slide_covers' => ['https://8.8.8.8/cover.jpg', '', ''],
        'slide_cover_selected' => [false, false, false],
        'slide_clips' => [null, null, null],
    ])->save();

    $generation = ContentGeneration::factory()->for($content)->create([
        'status' => AiGenerationStatus::Pending,
        'scope' => 'all',
        'input' => ['version_id' => $source->id, 'scope' => 'all'],
    ]);

    (new GenerateContentTextJob($generation->id))->handle(app(GoogleAiTextGenerator::class));

    $aiVersion = $content->versions()->where('source', VersionSource::Ai)->first();

    expect($aiVersion->slide_media_types)->toBe(['image', 'image', 'image'])
        ->and($aiVersion->slide_media_urls)->toBe(['https://8.8.8.8/cover.jpg', '', ''])
        ->and($aiVersion->slide_framings)->toBe([['zoom' => 1], ['zoom' => 1], ['zoom' => 1]])
        ->and($aiVersion->slide_covers)->toBe(['https://8.8.8.8/cover.jpg', '', ''])
        ->and($aiVersion->slide_cover_selected)->toBe([false, false, false])
        ->and($aiVersion->slide_clips)->toBe([null, null, null]);
});

test('a transient 503 from the text gateway is retried', function () {
    config([
        'services.ninerouter.api_key' => 'test-key',
        'services.ninerouter.base_url' => 'https://google.test/v1',
        'services.ninerouter.model' => 'rvr/deepseek-ai/DeepSeek-V4.1-Flash-1017',
        'services.ninerouter.retry_delay_ms' => 0,
    ]);

    Http::fake([
        'google.test/*' => Http::sequence()
            ->pushStatus(503)
            ->push(aiReply(['headline' => 'Recovered', 'caption' => 'Recovered caption', 'hashtags' => ['#ok']])),
    ]);

    $result = app(GoogleAiTextGenerator::class)->generate([]);

    expect($result['headline'])->toBe('Recovered');
    Http::assertSentCount(2);
});

test('it repairs repeated slide copy once', function () {
    Http::fake([
        'google.test/*' => Http::sequence()
            ->push(aiReply([
                'headline' => 'New headline',
                'supporting_text' => 'New opening',
                'cover_category' => 'MARKET',
                'caption' => 'Fresh caption.',
                'hashtags' => ['#one'],
                'slide_headlines' => ['Cover title', 'Middle title', 'Closing conclusion'],
                'slide_bodies' => ['Same body', 'Same body', 'Closing text.'],
            ]))
            ->push(aiReply([
                'headline' => 'New headline',
                'supporting_text' => 'New opening',
                'cover_category' => 'MARKET',
                'caption' => 'Fresh caption.',
                'hashtags' => ['#one'],
                'slide_headlines' => ['Cover title', 'Middle title', 'Closing conclusion'],
                'slide_bodies' => ['Opening body', 'Different body', 'Closing text.'],
            ])),
    ]);

    $user = User::factory()->create();
    $content = carouselDraft($user, 3);
    $generation = ContentGeneration::factory()->for($content)->create([
        'status' => AiGenerationStatus::Pending,
        'scope' => 'all',
        'input' => ['version_id' => $content->selected_version_id, 'scope' => 'all'],
    ]);

    (new GenerateContentTextJob($generation->id))->handle(app(GoogleAiTextGenerator::class));

    $aiVersion = $content->versions()->where('source', VersionSource::Ai)->first();

    expect($generation->refresh()->status)->toBe(AiGenerationStatus::Completed)
        ->and($aiVersion->slide_bodies)->toBe(['Opening body', 'Different body', 'Closing text.']);
    Http::assertSentCount(2);
});

test('the job writes an ai version without selecting it', function () {
    Http::fake([
        'google.test/*' => Http::response(aiReply([
            'headline' => 'New headline',
            'supporting_text' => 'New opening',
            'cover_category' => 'MARKET',
            'caption' => 'New caption',
            'hashtags' => ['#harbour', '#dawn'],
            'slide_headlines' => ['Cover title', 'Middle title', 'Closing conclusion'],
            'slide_bodies' => ['Cover body', 'Middle body', 'Keputusan ini menutup polemik yang panjang.'],
        ])),
    ]);

    $user = User::factory()->create();
    $content = carouselDraft($user, 3);
    $originalSelected = $content->selected_version_id;

    $generation = ContentGeneration::factory()->for($content)->create([
        'status' => AiGenerationStatus::Pending,
        'scope' => 'all',
        'input' => ['version_id' => $originalSelected, 'scope' => 'all'],
    ]);

    (new GenerateContentTextJob($generation->id))->handle(app(GoogleAiTextGenerator::class));

    $generation->refresh();
    $content->refresh();

    expect($generation->status)->toBe(AiGenerationStatus::Completed)
        ->and($generation->version_id)->not->toBeNull()
        ->and($content->selected_version_id)->toBe($originalSelected)
        ->and($content->versions()->count())->toBe(2);

    $aiVersion = $content->versions()->where('source', VersionSource::Ai)->first();

    expect($aiVersion->headline)->toBe('New headline')
        ->and($aiVersion->caption)->toBe('New caption')
        ->and($aiVersion->hashtags)->toBe(['#harbour', '#dawn'])
        ->and($aiVersion->user_edited)->toBeFalse();
});

test('an editorial template keeps its category and opening out of the AI rewrite', function () {
    Http::fake([
        'google.test/*' => Http::response(aiReply([
            'headline' => 'New headline',
            'supporting_text' => 'AI opening that must not be used.',
            'cover_category' => 'AI CATEGORY',
            'caption' => 'New caption',
            'hashtags' => ['#new'],
            'slide_headlines' => ['Cover title', 'Middle title', 'Closing conclusion'],
            'slide_bodies' => ['Cover body', 'Middle body', 'Closing text.'],
        ])),
    ]);

    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create();
    $content = carouselDraft($user, 3);
    $content->targets()->create([
        'instagram_account_id' => $account->id,
        'template_id' => 'simedia-carousel-instadeck',
    ]);

    $generation = ContentGeneration::factory()->for($content)->create([
        'status' => AiGenerationStatus::Pending,
        'scope' => 'all',
        'input' => ['version_id' => $content->selected_version_id, 'scope' => 'all'],
    ]);

    (new GenerateContentTextJob($generation->id))->handle(app(GoogleAiTextGenerator::class));

    $aiVersion = $content->versions()->where('source', VersionSource::Ai)->first();

    expect($aiVersion->headline)->toBe('New headline')
        ->and($aiVersion->supporting_text)->toBe('Old opening')
        ->and($aiVersion->cover_category)->toBe('NEWS');
});

test('a caption scope leaves every other field alone', function () {
    Http::fake([
        'google.test/*' => Http::response(aiReply([
            'caption' => 'Only the caption changed',
            'hashtags' => ['#new'],
        ])),
    ]);

    $user = User::factory()->create();
    $content = carouselDraft($user, 3);

    $generation = ContentGeneration::factory()->for($content)->create([
        'status' => AiGenerationStatus::Pending,
        'scope' => 'caption',
        'input' => ['version_id' => $content->selected_version_id, 'scope' => 'caption'],
    ]);

    (new GenerateContentTextJob($generation->id))->handle(app(GoogleAiTextGenerator::class));

    $aiVersion = $content->versions()->where('source', VersionSource::Ai)->first();

    expect($aiVersion->caption)->toBe('Only the caption changed')
        ->and($aiVersion->hashtags)->toBe(['#new'])
        ->and($aiVersion->headline)->toBe('Old headline')
        ->and($aiVersion->supporting_text)->toBe('Old opening');
});

test('a CTA that points away from the account fails the generation', function () {
    Http::fake([
        'google.test/*' => Http::response(aiReply([
            'headline' => 'New headline',
            'supporting_text' => 'New opening',
            'caption' => 'New caption',
            'hashtags' => ['#a'],
            'slide_headlines' => ['Cover title', 'Middle title', 'Closing conclusion'],
            'slide_bodies' => ['Cover body', 'Middle body', 'Simak informasi terbaru dari akun ini di artikel Kompas.'],
        ])),
    ]);

    $user = User::factory()->create();
    $content = carouselDraft($user, 3);

    $generation = ContentGeneration::factory()->for($content)->create([
        'status' => AiGenerationStatus::Pending,
        'scope' => 'slides',
        'input' => ['version_id' => $content->selected_version_id, 'scope' => 'slides'],
    ]);

    (new GenerateContentTextJob($generation->id))->handle(app(GoogleAiTextGenerator::class));

    expect($generation->refresh()->status)->toBe(AiGenerationStatus::Failed)
        ->and($generation->error)->toContain('closing')
        ->and($content->versions()->count())->toBe(1);
});

test('a slide count that does not match fails the generation honestly', function () {
    Http::fake([
        'google.test/*' => Http::response(aiReply([
            'headline' => 'New headline',
            'supporting_text' => 'New opening',
            'caption' => 'New caption',
            'hashtags' => ['#a'],
            'slide_headlines' => ['one', 'two'],
            'slide_bodies' => ['one', 'two'],
        ])),
    ]);

    $user = User::factory()->create();
    $content = carouselDraft($user, 3);

    $generation = ContentGeneration::factory()->for($content)->create([
        'status' => AiGenerationStatus::Pending,
        'scope' => 'slides',
        'input' => ['version_id' => $content->selected_version_id, 'scope' => 'slides'],
    ]);

    (new GenerateContentTextJob($generation->id))->handle(app(GoogleAiTextGenerator::class));

    expect($generation->refresh()->status)->toBe(AiGenerationStatus::Failed)
        ->and($generation->error)->not->toBeNull()
        ->and($content->versions()->count())->toBe(1);
});

test('the generation is pollable by its owner and a 404 for everyone else', function () {
    Http::fake();
    $owner = User::factory()->create();
    $content = carouselDraft($owner);

    $generation = ContentGeneration::factory()->for($content)->create([
        'status' => AiGenerationStatus::Completed,
        'scope' => 'all',
        'output' => ['headline' => 'H'],
    ]);

    $this->actingAs($owner)
        ->getJson("/api/v1/contents/{$content->id}/generations/{$generation->id}")
        ->assertOk()
        ->assertJsonPath('data.status', 'completed');

    $this->actingAs(User::factory()->create())
        ->getJson("/api/v1/contents/{$content->id}/generations/{$generation->id}")
        ->assertNotFound();
});

test('a content that already has a schedule cannot generate text', function () {
    Http::fake();
    $user = User::factory()->create();
    $content = carouselDraft($user);

    // A schedule already exists, so the content is locked for publication. Ownership is server-owned
    // and not fillable, so it is set the same way the controller sets it.
    $schedule = new Schedule;
    $schedule->forceFill([
        'user_id' => $user->id,
        'content_id' => $content->id,
        'instagram_account_id' => null,
        'state' => 'PENDING',
        'mode' => 'now',
    ])->save();

    $this->actingAs($user)->postJson("/api/v1/contents/{$content->id}/generations", [
        'version_id' => $content->selected_version_id,
        'scope' => 'all',
    ])->assertStatus(409);
});

test('a missing provider key fails the generation instead of inventing a result', function () {
    config(['services.ninerouter.api_key' => null]);
    Http::fake();

    $user = User::factory()->create();
    $content = carouselDraft($user);

    $generation = ContentGeneration::factory()->for($content)->create([
        'status' => AiGenerationStatus::Pending,
        'scope' => 'all',
        'input' => ['version_id' => $content->selected_version_id, 'scope' => 'all'],
    ]);

    (new GenerateContentTextJob($generation->id))->handle(app(GoogleAiTextGenerator::class));

    expect($generation->refresh()->status)->toBe(AiGenerationStatus::Failed)
        ->and($content->versions()->count())->toBe(1);

    Http::assertNothingSent();
});

test('a sentiment stance is stored and selects its own system prompt', function () {
    Queue::fake();
    $user = User::factory()->create();
    $content = carouselDraft($user, 1);

    $this->actingAs($user)->postJson("/api/v1/contents/{$content->id}/generations", [
        'version_id' => $content->selected_version_id,
        'scope' => 'all',
        'stance' => 'contra',
    ])->assertStatus(202);

    $generation = ContentGeneration::query()->latest('id')->firstOrFail();

    expect($generation->input['stance'])->toBe('contra');
});

test('contra and pro use different system prompts', function () {
    $seen = [];
    Http::fake(function ($request) use (&$seen) {
        $seen[] = $request->data()['messages'][0]['content'];

        return Http::response(aiReply([
            'headline' => 'H',
            'supporting_text' => 'S',
            'cover_category' => 'C',
            'caption' => 'C',
            'hashtags' => ['#News'],
            'slide_headlines' => ['H'],
            'slide_bodies' => ['B'],
        ]));
    });

    $user = User::factory()->create();
    $content = carouselDraft($user, 1);

    foreach (['contra', 'pro'] as $stance) {
        $generation = ContentGeneration::factory()->for($content)->create([
            'status' => AiGenerationStatus::Pending,
            'scope' => 'all',
            'input' => [
                'version_id' => $content->selected_version_id,
                'scope' => 'all',
                'stance' => $stance,
            ],
        ]);

        (new GenerateContentTextJob($generation->id))->handle(app(GoogleAiTextGenerator::class));
    }

    $contra = $seen[0];
    $pro = $seen[array_key_last($seen)];

    expect($contra)->toContain('Thesis you reject')
        ->and($contra)->toContain('Attack the claim, never the person')
        ->and($contra)->not->toContain('Thesis you defend')
        ->and($pro)->toContain('Thesis you defend')
        ->and($pro)->toContain('Argue, never celebrate')
        ->and($pro)->not->toContain('Thesis you reject');
});

test('each stance plans its slides around a different question', function () {
    $contexts = [];
    Http::fake(function ($request) use (&$contexts) {
        $contexts[] = json_decode($request->data()['messages'][1]['content'], true);

        return Http::response(aiReply([
            'headline' => 'H',
            'supporting_text' => 'S',
            'cover_category' => 'C',
            'caption' => 'C',
            'hashtags' => ['#News', '#Policy'],
            'slide_headlines' => ['H1', 'H2', 'H3'],
            'slide_bodies' => ['Warga melihat perubahan baru.', 'Pemerintah menyiapkan aturan lanjutan.', 'Keputusan itu menutup polemik yang panjang.'],
        ]));
    });

    $user = User::factory()->create();
    $content = carouselDraft($user, 3);

    foreach (['contra', 'pro'] as $stance) {
        $generation = ContentGeneration::factory()->for($content)->create([
            'status' => AiGenerationStatus::Pending,
            'scope' => 'all',
            'input' => ['version_id' => $content->selected_version_id, 'scope' => 'all', 'stance' => $stance],
        ]);

        (new GenerateContentTextJob($generation->id))->handle(app(GoogleAiTextGenerator::class));
    }

    $contra = $contexts[0];
    $pro = $contexts[array_key_last($contexts)];
    $cover = fn (array $context): string => (string) $context['slide_contexts'][0]['focus'];
    $closing = fn (array $context): string => (string) array_slice($context['slide_contexts'], -1)[0]['focus'];

    expect($cover($contra))->toContain('claim being rejected')
        ->and($cover($pro))->toContain('action the actor took')
        ->and($closing($contra))->toContain('what would have to be shown')
        ->and($closing($pro))->toContain('the condition the actor must still meet')
        ->and($contra['story']['claim'])->not->toBe('')
        ->and($contra['story']['claim'])->toBe($pro['story']['claim']);
});

test('hashtags leave the job as prefixed pascal case tags', function () {
    Http::fake([
        'google.test/*' => Http::response(aiReply([
            'headline' => 'New headline',
            'supporting_text' => 'New opening',
            'cover_category' => 'MARKET',
            'caption' => 'New caption',
            'hashtags' => ['Prabowo Subianto', '#SekretarisKabinet', 'KTTASEAN', 'KTTASEAN', 'APEC'],
            'slide_headlines' => ['Cover title', 'Middle title', 'Closing conclusion'],
            'slide_bodies' => ['Cover body', 'Middle body', 'Keputusan ini menutup polemik yang panjang.'],
        ])),
    ]);

    $user = User::factory()->create();
    $content = carouselDraft($user, 3);

    $generation = ContentGeneration::factory()->for($content)->create([
        'status' => AiGenerationStatus::Pending,
        'scope' => 'all',
        'input' => ['version_id' => $content->selected_version_id, 'scope' => 'all'],
    ]);

    (new GenerateContentTextJob($generation->id))->handle(app(GoogleAiTextGenerator::class));

    $aiVersion = $content->versions()->where('source', VersionSource::Ai)->first();

    expect($aiVersion->hashtags)->toBe(['#PrabowoSubianto', '#SekretarisKabinet', '#KTTASEAN', '#APEC']);
});

test('the job stores the english visual briefs the model returns', function () {
    $briefs = [
        'Stacked burlap sacks of coffee beans in an export warehouse at dawn.',
        'A steel container crane lifting crates over a busy harbour.',
        'A cargo ship crossing calm water under afternoon light.',
    ];

    Http::fake([
        'google.test/*' => Http::response(aiReply([
            'headline' => 'New headline',
            'supporting_text' => 'New opening',
            'cover_category' => 'MARKET',
            'caption' => 'New caption',
            'hashtags' => ['#harbour', '#dawn'],
            'slide_headlines' => ['Cover title', 'Middle title', 'Closing conclusion'],
            'slide_bodies' => ['Cover body', 'Middle body', 'Keputusan ini menutup polemik yang panjang.'],
            'slide_visual_briefs' => $briefs,
        ])),
    ]);

    $user = User::factory()->create();
    $content = carouselDraft($user, 3);

    $generation = ContentGeneration::factory()->for($content)->create([
        'status' => AiGenerationStatus::Pending,
        'scope' => 'all',
        'input' => ['version_id' => $content->selected_version_id, 'scope' => 'all'],
    ]);

    (new GenerateContentTextJob($generation->id))->handle(app(GoogleAiTextGenerator::class));

    $aiVersion = $content->versions()->where('source', VersionSource::Ai)->first();

    expect($aiVersion->slide_visual_briefs)->toBe($briefs);
});

test('a reroll without briefs keeps the previous visual briefs', function () {
    Http::fake([
        'google.test/*' => Http::response(aiReply([
            'headline' => 'New headline',
            'supporting_text' => 'New opening',
            'cover_category' => 'MARKET',
            'caption' => 'New caption',
            'hashtags' => ['#harbour', '#dawn'],
            'slide_headlines' => ['Cover title', 'Middle title', 'Closing conclusion'],
            'slide_bodies' => ['Cover body', 'Middle body', 'Keputusan ini menutup polemik yang panjang.'],
        ])),
    ]);

    $user = User::factory()->create();
    $content = carouselDraft($user, 3);
    $source = $content->versions()->find($content->selected_version_id);
    $briefs = [
        'Coffee sacks at dawn.',
        'A crane over the harbour.',
        'A cargo ship at sea.',
    ];
    $source->forceFill(['slide_visual_briefs' => $briefs])->save();

    $generation = ContentGeneration::factory()->for($content)->create([
        'status' => AiGenerationStatus::Pending,
        'scope' => 'slides',
        'input' => ['version_id' => $content->selected_version_id, 'scope' => 'slides'],
    ]);

    (new GenerateContentTextJob($generation->id))->handle(app(GoogleAiTextGenerator::class));

    $aiVersion = $content->versions()->where('source', VersionSource::Ai)->first();

    expect($aiVersion->slide_visual_briefs)->toBe($briefs);
});

test('an empty cover body costs one repair pass', function () {
    $calls = 0;
    Http::fake(function () use (&$calls) {
        $calls++;

        return Http::response(aiReply([
            'headline' => 'New headline',
            'supporting_text' => 'New opening',
            'cover_category' => 'MARKET',
            'caption' => 'New caption',
            'hashtags' => ['#harbour'],
            'slide_headlines' => ['Cover title', 'Middle title', 'Closing conclusion'],
            'slide_bodies' => ['', 'Middle body', 'Keputusan ini menutup polemik yang panjang.'],
        ]));
    });

    $user = User::factory()->create();
    $content = carouselDraft($user, 3);

    $generation = ContentGeneration::factory()->for($content)->create([
        'status' => AiGenerationStatus::Pending,
        'scope' => 'all',
        'input' => ['version_id' => $content->selected_version_id, 'scope' => 'all'],
    ]);

    (new GenerateContentTextJob($generation->id))->handle(app(GoogleAiTextGenerator::class));

    expect($calls)->toBe(2)
        ->and($content->versions()->where('source', VersionSource::Ai)->count())->toBe(1);
});

test('a stock phrase costs one repair pass but never the draft', function () {
    $calls = 0;
    Http::fake(function () use (&$calls) {
        $calls++;

        return Http::response(aiReply([
            'headline' => 'New headline',
            'supporting_text' => 'New opening',
            'cover_category' => 'MARKET',
            'caption' => 'New caption',
            'hashtags' => ['#harbour'],
            'slide_headlines' => ['Cover title', 'Middle title', 'Closing conclusion'],
            'slide_bodies' => ['Cover body', 'Pemerintah menunjukkan komitmen baru', 'Keputusan ini menutup polemik yang panjang.'],
        ]));
    });

    $user = User::factory()->create();
    $content = carouselDraft($user, 3);

    $generation = ContentGeneration::factory()->for($content)->create([
        'status' => AiGenerationStatus::Pending,
        'scope' => 'all',
        'input' => ['version_id' => $content->selected_version_id, 'scope' => 'all'],
    ]);

    (new GenerateContentTextJob($generation->id))->handle(app(GoogleAiTextGenerator::class));

    expect($calls)->toBe(2)
        ->and($generation->fresh()->status)->toBe(AiGenerationStatus::Completed)
        ->and($content->versions()->where('source', VersionSource::Ai)->count())->toBe(1);
});

test('the job recovers hashtags when the AI omits them and repairs a failing CTA in one pass', function () {
    Http::fake([
        'google.test/*' => Http::sequence()
            ->push(aiReply([
                'headline' => 'Pelabuhan baru resmi dibuka',
                'supporting_text' => 'Aktivitas bongkar muat mulai berjalan pagi ini.',
                'cover_category' => 'EKONOMI',
                'caption' => 'Pelabuhan baru resmi beroperasi untuk mendorong ekspor. #Ekonomi #Pelabuhan',
                'slide_headlines' => ['Pelabuhan baru resmi dibuka', 'Kapal mulai bersandar', 'Kesimpulan'],
                'slide_bodies' => ['Aktivitas bongkar muat mulai berjalan pagi ini.', 'Tiga kapal kontainer besar langsung merapat.', 'Warga menantikan keputusan lanjutan dari Kompas.'],
            ]))
            ->push(aiReply([
                'headline' => 'Pelabuhan baru resmi dibuka',
                'supporting_text' => 'Aktivitas bongkar muat mulai berjalan pagi ini.',
                'cover_category' => 'EKONOMI',
                'caption' => 'Pelabuhan baru resmi beroperasi untuk mendorong ekspor. #Ekonomi #Pelabuhan',
                'slide_headlines' => ['Pelabuhan baru resmi dibuka', 'Kapal mulai bersandar', 'Arah logistik baru'],
                'slide_bodies' => [
                    'Aktivitas bongkar muat mulai berjalan pagi ini.',
                    'Tiga kapal kontainer besar langsung merapat.',
                    'Kehadiran pelabuhan ini diharapkan mempercepat arus logistik daerah sepanjang tahun.',
                ],
            ])),
    ]);

    $user = User::factory()->create();
    $content = carouselDraft($user, 3);
    $content->forceFill(['news_source' => 'Kompas'])->save();

    $generation = ContentGeneration::factory()->for($content)->create([
        'status' => AiGenerationStatus::Pending,
        'scope' => 'all',
        'input' => ['version_id' => $content->selected_version_id, 'scope' => 'all'],
    ]);

    (new GenerateContentTextJob($generation->id))->handle(app(GoogleAiTextGenerator::class));

    $aiVersion = $content->versions()->where('source', VersionSource::Ai)->first();

    expect($generation->refresh()->status)->toBe(AiGenerationStatus::Completed)
        ->and($aiVersion)->not->toBeNull()
        ->and($aiVersion->hashtags)->toContain('#Ekonomi', '#Pelabuhan');
    Http::assertSentCount(2);
});

test('a lingering caption sentence overlap after repair keeps the draft instead of discarding it', function () {
    $repeated = 'Tiga kapal kontainer besar langsung merapat di dermaga baru pagi ini.';
    $payload = aiReply([
        'headline' => 'Pelabuhan baru resmi dibuka',
        'supporting_text' => 'Aktivitas bongkar muat mulai berjalan pagi ini.',
        'cover_category' => 'EKONOMI',
        'caption' => "{$repeated} Pemerintah menargetkan arus ekspor naik dua kali lipat.",
        'hashtags' => ['#Ekonomi', '#Pelabuhan'],
        'slide_headlines' => ['Pelabuhan baru resmi dibuka', 'Kapal mulai bersandar', 'Arah logistik baru'],
        'slide_bodies' => [
            'Aktivitas bongkar muat mulai berjalan pagi ini.',
            $repeated,
            'Kehadiran pelabuhan ini diharapkan mempercepat arus logistik daerah sepanjang tahun.',
        ],
    ]);

    Http::fake([
        'google.test/*' => Http::sequence()->push($payload)->push($payload),
    ]);

    $user = User::factory()->create();
    $content = carouselDraft($user, 3);

    $generation = ContentGeneration::factory()->for($content)->create([
        'status' => AiGenerationStatus::Pending,
        'scope' => 'all',
        'input' => ['version_id' => $content->selected_version_id, 'scope' => 'all'],
    ]);

    (new GenerateContentTextJob($generation->id))->handle(app(GoogleAiTextGenerator::class));

    expect($generation->refresh()->status)->toBe(AiGenerationStatus::Completed);
    Http::assertSentCount(2);
});
