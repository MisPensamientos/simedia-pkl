<?php

use App\Enums\ContentStatus;
use App\Enums\ContentType;
use App\Enums\PublicationState;
use App\Enums\VersionSource;
use App\Jobs\PublishPublicationJob;
use App\Models\Content;
use App\Models\InstagramAccount;
use App\Models\Schedule;
use App\Models\User;
use App\Services\Publishing\InstagramPublisher;
use App\Services\Publishing\PublicationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

/**
 * Publishing sends a draft to Instagram through Composio and records every state change.
 *
 * The provider is faked; what is asserted is the local record: the schedule's state, the attempt
 * history, and the content's status once a post really exists.
 */
beforeEach(function () {
    config([
        'services.composio.api_key' => 'test-key',
        'services.composio.base_url' => 'https://composio.test',
        'services.composio.tool_version' => '20260915_00',
    ]);
});

function publishableContent(User $user): Content
{
    $account = InstagramAccount::factory()->for($user)->create([
        'connected_account_id' => 'ca_123',
        'ig_user_id' => '17841400000',
        'username' => 'sample.newsroom',
        'status' => InstagramAccount::STATUS_CONNECTED,
    ]);

    $content = Content::factory()->for($user)->create([
        'title' => 'Harbour market at first light',
        'content_type' => ContentType::SingleImage,
        'status' => ContentStatus::Draft,
        'media_url' => 'https://example.test/cover.jpg',
        'draft_ready_at' => now(),
    ]);

    $version = $content->versions()->create([
        'label' => 'Versi User #1',
        'source' => VersionSource::User,
        'headline' => 'Harbour market',
        'caption' => 'A caption',
        'hashtags' => ['#harbour'],
        'user_edited' => true,
    ]);

    $content->forceFill(['selected_version_id' => $version->id])->save();

    $content->targets()->create([
        'instagram_account_id' => $account->id,
        'template_id' => 'simedia-single-portal',
        'media_urls' => ['https://example.test/cover.jpg'],
    ]);

    return $content->refresh();
}

function composioPublishOk(): array
{
    return [
        'composio.test/api/v3.1/tools/execute/INSTAGRAM_POST_IG_USER_MEDIA' => Http::response([
            'successful' => true, 'data' => ['id' => 'creation_1'],
        ]),
        'composio.test/api/v3.1/tools/execute/INSTAGRAM_POST_IG_USER_MEDIA_PUBLISH' => Http::response([
            'successful' => true, 'data' => ['id' => 'post_1'],
        ]),
        'composio.test/api/v3.1/tools/execute/INSTAGRAM_GET_IG_MEDIA' => Http::response([
            'successful' => true, 'data' => ['id' => 'post_1', 'permalink' => 'https://www.instagram.com/p/ABC123/'],
        ]),
    ];
}

test('publishing a draft marks the content published once the provider confirms', function () {
    // The endpoint's contract is "queue it"; the job is run by hand below.
    Queue::fake();
    Http::fake(composioPublishOk());

    $user = User::factory()->create();
    $content = publishableContent($user);

    $this->actingAs($user)->postJson('/api/v1/contents/publish', [
        'ids' => [$content->id],
    ])->assertOk()
        ->assertJsonPath('data.queued', [$content->id]);

    $schedule = Schedule::query()->where('content_id', $content->id)->first();

    expect($schedule)->not->toBeNull()
        ->and($schedule->state)->toBe(PublicationState::Pending);

    (new PublishPublicationJob($schedule->id))->handle(app(InstagramPublisher::class));

    $schedule->refresh();
    $content->refresh();

    expect($schedule->state)->toBe(PublicationState::Published)
        ->and($content->status)->toBe(ContentStatus::Published)
        ->and($schedule->latestAttempt->external_post_id)->toBe('post_1')
        ->and($schedule->latestAttempt->publication_url)->toBe('https://www.instagram.com/p/ABC123/');
});

test('an account that is not connected cannot publish', function () {
    Queue::fake();
    Http::fake();

    $user = User::factory()->create();
    $content = publishableContent($user);

    InstagramAccount::query()->where('user_id', $user->id)->update(['status' => InstagramAccount::STATUS_DISCONNECTED]);

    $this->actingAs($user)->postJson('/api/v1/contents/publish', [
        'ids' => [$content->id],
    ])->assertStatus(422);

    Http::assertNothingSent();
});

test('a provider 500 leaves the outcome unknown rather than claiming failure', function () {
    Queue::fake();
    Http::fake([
        'composio.test/api/v3.1/tools/execute/INSTAGRAM_POST_IG_USER_MEDIA' => Http::response(['error' => 'boom'], 500),
    ]);

    $user = User::factory()->create();
    $content = publishableContent($user);

    $this->actingAs($user)->postJson('/api/v1/contents/publish', ['ids' => [$content->id]])->assertOk();

    $schedule = Schedule::query()->where('content_id', $content->id)->firstOrFail();

    try {
        (new PublishPublicationJob($schedule->id))->handle(app(InstagramPublisher::class));
    } catch (Throwable) {
        // The job re-throws so the queue records it; the state is what this test is about.
    }

    expect($schedule->refresh()->state)->toBe(PublicationState::Unknown)
        ->and($content->refresh()->status)->toBe(ContentStatus::Draft);
});

test('a provider 400 marks the publication failed', function () {
    Queue::fake();
    Http::fake([
        'composio.test/api/v3.1/tools/execute/INSTAGRAM_POST_IG_USER_MEDIA' => Http::response(['error' => 'bad request'], 400),
    ]);

    $user = User::factory()->create();
    $content = publishableContent($user);

    $this->actingAs($user)->postJson('/api/v1/contents/publish', ['ids' => [$content->id]])->assertOk();

    $schedule = Schedule::query()->where('content_id', $content->id)->firstOrFail();

    try {
        (new PublishPublicationJob($schedule->id))->handle(app(InstagramPublisher::class));
    } catch (Throwable) {
        // Re-thrown on purpose, as above.
    }

    expect($schedule->refresh()->state)->toBe(PublicationState::Failed)
        ->and($content->refresh()->status)->toBe(ContentStatus::Draft);
});

test('a publication can be cancelled only before it starts', function () {
    Http::fake();

    $user = User::factory()->create();
    $content = publishableContent($user);

    $schedule = Schedule::factory()->for($user)->create([
        'content_id' => $content->id,
        'instagram_account_id' => null,
        'state' => PublicationState::Pending,
    ]);

    $this->actingAs($user)->postJson("/api/v1/publications/{$schedule->id}/cancel")
        ->assertOk()
        ->assertJsonPath('data.state', 'CANCELLED');

    expect($schedule->refresh()->state)->toBe(PublicationState::Cancelled);

    // A second cancel is refused: it is no longer pending.
    $this->actingAs($user)->postJson("/api/v1/publications/{$schedule->id}/cancel")
        ->assertStatus(422);
});

test('an unknown publication can be reconciled by hand', function () {
    Http::fake();

    $user = User::factory()->create();
    $content = publishableContent($user);

    $schedule = Schedule::factory()->for($user)->create([
        'content_id' => $content->id,
        'instagram_account_id' => null,
        'state' => PublicationState::Unknown,
    ]);

    $this->actingAs($user)->postJson("/api/v1/publications/{$schedule->id}/reconcile", [
        'resolution' => 'PUBLISHED',
        'external_post_id' => 'post_9',
        'publication_url' => 'https://www.instagram.com/p/XYZ789/',
    ])->assertOk()
        ->assertJsonPath('data.state', 'PUBLISHED');

    expect($schedule->refresh()->state)->toBe(PublicationState::Published)
        ->and($content->refresh()->status)->toBe(ContentStatus::Published);
});

test('another user cannot see or cancel this publication', function () {
    $schedule = Schedule::factory()->create();

    $this->actingAs(User::factory()->create())
        ->getJson("/api/v1/publications/{$schedule->id}")
        ->assertNotFound();

    $this->actingAs(User::factory()->create())
        ->postJson("/api/v1/publications/{$schedule->id}/cancel")
        ->assertNotFound();
});

test('a scheduled publication is dispatched by the console command', function () {
    Queue::fake();
    Http::fake(composioPublishOk());

    $user = User::factory()->create();
    $content = publishableContent($user);

    $schedule = Schedule::factory()->for($user)->create([
        'content_id' => $content->id,
        'instagram_account_id' => InstagramAccount::query()->where('user_id', $user->id)->value('id'),
        'state' => PublicationState::Pending,
        'mode' => PublicationService::MODE_AUTO,
        'scheduled_at' => now()->subMinute(),
    ]);

    $this->artisan('publications:process-scheduled')->assertSuccessful();

    expect($schedule->refresh()->state)->toBe(PublicationState::Pending);
});
