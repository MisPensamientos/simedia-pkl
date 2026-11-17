<?php

use App\Enums\VersionSource;
use App\Jobs\GenerateContentBatchJob;
use App\Models\Content;
use App\Models\ContentBatch;
use App\Models\InstagramAccount;
use App\Models\User;
use App\Services\Ai\RiverTextGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'services.river.api_key' => 'test-key',
        'services.river.model' => 'test-model',
        'services.river.base_url' => 'https://river.test',
    ]);
});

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
        'https://river.test/chat/completions' => Http::response([
            'choices' => [[
                'message' => ['content' => json_encode([
                    'headline' => 'A generated headline',
                    'supporting_text' => 'A generated opening.',
                    'cover_category' => 'NEWS',
                    'caption' => 'A generated caption.',
                    'hashtags' => ['#generated'],
                ])],
            ]],
        ]),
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

    (new GenerateContentBatchJob($batch->id))->handle(app(RiverTextGenerator::class));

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
        ->and($page)->toContain("router.reload({ only: ['news', 'posts'] })");
});
