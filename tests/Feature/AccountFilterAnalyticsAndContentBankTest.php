<?php

use App\Enums\ContentStatus;
use App\Enums\PublicationState;
use App\Enums\VersionSource;
use App\Jobs\GenerateContentBatchJob;
use App\Models\Content;
use App\Models\ContentBatch;
use App\Models\InstagramAccount;
use App\Models\PostMetric;
use App\Models\Schedule;
use App\Models\User;
use App\Services\Ai\GoogleAiTextGenerator;
use App\Support\AppTimezone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

test('account detail page returns scoped analytics, metrics, series, and posts for one account', function () {
    $user = User::factory()->create();

    $targetAccount = InstagramAccount::factory()->for($user)->create([
        'username' => 'media.kalsel',
        'location' => 'Kalimantan Selatan',
        'status' => InstagramAccount::STATUS_CONNECTED,
    ]);
    $otherAccount = InstagramAccount::factory()->for($user)->create([
        'username' => 'media.jabar',
        'location' => 'Jawa Barat',
        'status' => InstagramAccount::STATUS_CONNECTED,
    ]);

    $publishedTarget = Content::factory()->for($user)->create([
        'title' => 'Banjarmasin waterfront update',
        'status' => ContentStatus::Published,
    ]);
    $publishedTarget->targets()->create(['instagram_account_id' => $targetAccount->id]);
    (new Schedule)->forceFill([
        'user_id' => $user->id,
        'content_id' => $publishedTarget->id,
        'instagram_account_id' => $targetAccount->id,
        'mode' => 'manual',
        'state' => PublicationState::Published->value,
        'scheduled_at' => now()->subDay(),
        'published_at' => now()->subDay(),
    ])->save();

    $draftTarget = Content::factory()->for($user)->create([
        'title' => 'Draft for Kalsel',
        'status' => ContentStatus::Draft,
        'draft_ready_at' => now(),
    ]);
    $draftTarget->targets()->create(['instagram_account_id' => $targetAccount->id]);

    $otherContent = Content::factory()->for($user)->create([
        'title' => 'Bandung transit report',
        'status' => ContentStatus::Published,
    ]);
    $otherContent->targets()->create(['instagram_account_id' => $otherAccount->id]);
    (new Schedule)->forceFill([
        'user_id' => $user->id,
        'content_id' => $otherContent->id,
        'instagram_account_id' => $otherAccount->id,
        'mode' => 'manual',
        'state' => PublicationState::Published->value,
        'scheduled_at' => now()->subDay(),
        'published_at' => now()->subDay(),
    ])->save();

    $today = AppTimezone::now()->toDateString();

    (new PostMetric)->forceFill([
        'user_id' => $user->id,
        'content_id' => $publishedTarget->id,
        'instagram_account_id' => $targetAccount->id,
        'date' => $today,
        'views' => 4200,
        'likes' => 310,
        'comments' => 27,
    ])->save();
    (new PostMetric)->forceFill([
        'user_id' => $user->id,
        'content_id' => $otherContent->id,
        'instagram_account_id' => $otherAccount->id,
        'date' => $today,
        'views' => 9999,
        'likes' => 888,
        'comments' => 77,
    ])->save();

    $this->actingAs($user)
        ->get("/simedia/accounts/{$targetAccount->id}")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('account-detail')
            ->where('account.id', $targetAccount->id)
            ->where('account.handle', 'media.kalsel')
            ->where('account.location', 'Kalimantan Selatan')
            ->has('contents', 2)
            ->has('publications', 1)
            ->has('metrics', 1)
            ->where('metrics.0.content_id', $publishedTarget->id)
            ->where('metrics.0.views', 4200)
            ->where('metrics.0.likes', 310)
            ->where('metrics.0.comments', 27)
            ->has('series', 90)
            ->where('series.89.date', $today)
            ->where('series.89.views', 4200)
            ->where('series.89.likes', 310)
            ->where('series.89.comments', 27)
        );
});

test('account detail page and account-scoped analytics refresh return 404 for another user', function () {
    $owner = User::factory()->create();
    $intruder = User::factory()->create();
    $account = InstagramAccount::factory()->for($owner)->create();

    $this->actingAs($intruder)
        ->get("/simedia/accounts/{$account->id}")
        ->assertNotFound();

    $this->actingAs($intruder)
        ->postJson('/api/v1/analytics/refresh', ['account_id' => $account->id])
        ->assertNotFound();

    $this->actingAs($owner)
        ->postJson('/api/v1/analytics/refresh', ['account_id' => $account->id])
        ->assertOk()
        ->assertJsonStructure(['data' => ['refreshed', 'skipped', 'cooldown', 'warnings']]);
});

test('content bank draft can be created without an account, assigned later, switched, and unassigned again', function () {
    $user = User::factory()->create();
    $firstAccount = InstagramAccount::factory()->for($user)->create([
        'status' => InstagramAccount::STATUS_CONNECTED,
    ]);
    $secondAccount = InstagramAccount::factory()->for($user)->create([
        'status' => InstagramAccount::STATUS_CONNECTED,
    ]);

    $created = $this->actingAs($user)
        ->postJson('/api/v1/contents', [
            'title' => 'Evergreen explainer',
            'content_type' => 'Single Image',
            'aspect' => '4/5',
            'headline' => 'Evergreen headline',
            'caption' => 'Evergreen caption for Content Bank.',
            'hashtags' => ['#bankkonten'],
            'media_url' => 'https://example.test/bank-cover.jpg',
            'targets' => [],
            'draft_ready' => true,
        ])
        ->assertCreated()
        ->assertJsonPath('data.draft_ready', true)
        ->assertJsonCount(0, 'data.targets');

    $contentId = $created->json('data.id');

    $this->actingAs($user)
        ->patchJson("/api/v1/contents/{$contentId}", [
            'title' => 'Evergreen explainer',
            'content_type' => 'Single Image',
            'aspect' => '4/5',
            'headline' => 'Evergreen headline',
            'caption' => 'Evergreen caption for Content Bank.',
            'hashtags' => ['#bankkonten'],
            'media_url' => 'https://example.test/bank-cover.jpg',
            'targets' => [[
                'account_id' => $firstAccount->id,
                'template_id' => 'simedia-single-portal',
                'media_urls' => ['https://example.test/bank-cover.jpg'],
            ]],
            'draft_ready' => true,
        ])
        ->assertOk()
        ->assertJsonCount(1, 'data.targets')
        ->assertJsonPath('data.targets.0.account_id', (string) $firstAccount->id);

    $this->actingAs($user)
        ->patchJson("/api/v1/contents/{$contentId}", [
            'title' => 'Evergreen explainer',
            'content_type' => 'Single Image',
            'aspect' => '4/5',
            'headline' => 'Evergreen headline',
            'caption' => 'Switched to second account.',
            'hashtags' => ['#bankkonten'],
            'media_url' => 'https://example.test/bank-cover.jpg',
            'targets' => [[
                'account_id' => $secondAccount->id,
                'template_id' => 'simedia-single-portal',
                'media_urls' => ['https://example.test/bank-cover.jpg'],
            ]],
            'draft_ready' => true,
        ])
        ->assertOk()
        ->assertJsonCount(1, 'data.targets')
        ->assertJsonPath('data.targets.0.account_id', (string) $secondAccount->id);

    $this->actingAs($user)
        ->patchJson("/api/v1/contents/{$contentId}", [
            'title' => 'Evergreen explainer',
            'content_type' => 'Single Image',
            'aspect' => '4/5',
            'headline' => 'Evergreen headline',
            'caption' => 'Back to Content Bank.',
            'hashtags' => ['#bankkonten'],
            'media_url' => 'https://example.test/bank-cover.jpg',
            'targets' => [],
            'draft_ready' => true,
        ])
        ->assertOk()
        ->assertJsonCount(0, 'data.targets');

    expect(Content::query()->findOrFail($contentId)->targets()->count())->toBe(0);
});

test('a content bank batch generates multiple drafts without any connected account', function () {
    Queue::fake();
    config([
        'services.ninerouter.api_key' => 'test-key',
        'services.ninerouter.model' => 'test-model',
        'services.ninerouter.base_url' => 'https://google-ai.test/v1',
        'services.ninerouter.batch_pace_ms' => 0,
    ]);

    Http::fake([
        'https://google-ai.test/v1/chat/completions' => Http::response([
            'choices' => [[
                'message' => [
                    'content' => json_encode([
                        'headline' => 'Bank konten headline',
                        'supporting_text' => 'Ringkasan konten siap pakai.',
                        'cover_category' => 'NASIONAL',
                        'caption' => 'Caption siap dipakai di akun mana saja.',
                        'hashtags' => ['#BankKonten'],
                    ]),
                ],
            ]],
        ]),
    ]);

    $user = User::factory()->create();

    $response = $this->actingAs($user)
        ->postJson('/api/v1/batches', [
            'reference_type' => 'multi',
            'format' => 'Single Image',
            'assignments' => [
                [
                    'account_id' => null,
                    'reference_label' => 'Story One',
                    'reference_summary' => 'Summary one.',
                ],
                [
                    'account_id' => null,
                    'reference_label' => 'Story Two',
                    'reference_summary' => 'Summary two.',
                ],
            ],
        ])
        ->assertCreated()
        ->assertJsonPath('data.total', 2)
        ->assertJsonPath('data.items.0.account.id', null)
        ->assertJsonPath('data.items.1.account.id', null);

    Queue::assertPushed(GenerateContentBatchJob::class);

    $batch = ContentBatch::query()->findOrFail($response->json('data.id'));
    (new GenerateContentBatchJob($batch->id))->handle(app(GoogleAiTextGenerator::class));

    $contents = Content::query()
        ->where('batch_id', $batch->id)
        ->with(['targets', 'versions'])
        ->get();

    expect($batch->refresh()->status)->toBe('completed')
        ->and($batch->completed)->toBe(2)
        ->and($contents)->toHaveCount(2)
        ->and($contents[0]->targets)->toHaveCount(0)
        ->and($contents[1]->targets)->toHaveCount(0)
        ->and($contents[0]->versions->first()->source)->toBe(VersionSource::Ai);
});

test('accounts filter, per-account analytics entry points, and content bank UI contracts are wired', function () {
    $accountsPage = file_get_contents(resource_path('js/pages/accounts.tsx'));
    $accountDetailPage = file_get_contents(resource_path('js/pages/account-detail.tsx'));
    $accountDialog = file_get_contents(resource_path('js/components/simedia/accounts/AccountDetailDialog.tsx'));
    $createAccount = file_get_contents(resource_path('js/components/simedia/create/CreateAccountDialog.tsx'));
    $createSetup = file_get_contents(resource_path('js/components/simedia/create/CreateSetupDialog.tsx'));
    $publicationStep = file_get_contents(resource_path('js/components/simedia/wizard/PublicationStep.tsx'));
    $contentFilters = file_get_contents(resource_path('js/components/simedia/content/ContentFilters.tsx'));
    $contentPage = file_get_contents(resource_path('js/pages/content.tsx'));

    expect($accountsPage)->toContain('regionFilter')
        ->and($accountsPage)->toContain('locationFilter')
        ->and($accountsPage)->toContain("t('Clear filters')")
        ->and($accountsPage)->toContain('/simedia/accounts/${id}')
        ->and($accountDetailPage)->toContain('AnalyticsKpiRow')
        ->and($accountDetailPage)->toContain('AnalyticsChart')
        ->and($accountDetailPage)->toContain('account_id: account.id')
        ->and($accountDialog)->toContain('onViewAnalytics')
        ->and($createAccount)->toContain("t('Content Bank (No account)')")
        ->and($createSetup)->toContain('CONTENT_BANK_ACCOUNT_ID')
        ->and($publicationStep)->toContain("t('Target account')")
        ->and($publicationStep)->toContain('onAccountChange')
        ->and($contentFilters)->toContain('UNASSIGNED_ACCOUNT_FILTER')
        ->and($contentPage)->toContain('includeUnassigned');
});
