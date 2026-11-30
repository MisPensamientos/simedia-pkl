<?php

use App\Enums\ContentStatus;
use App\Enums\ContentType;
use App\Enums\PublicationState;
use App\Enums\VersionSource;
use App\Exceptions\Publishing\ComposioException;
use App\Jobs\PublishPublicationJob;
use App\Models\Content;
use App\Models\InstagramAccount;
use App\Models\PublicationStateLog;
use App\Models\Schedule;
use App\Models\User;
use App\Services\Publishing\InstagramPublisher;
use App\Services\Publishing\PublicationService;
use App\Services\Video\VideoRenderer;
use Carbon\Carbon;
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
        'slide_template_overlays' => ['https://example.test/overlay.png'],
    ]);

    $content->forceFill(['selected_version_id' => $version->id])->save();

    // Both columns, as the wizard saves them: the photograph it edited and the slide a follower
    // sees. The gate refuses a target with no rendered slide, so a fixture without one would test
    // a request the real app never sends.
    $content->targets()->create([
        'instagram_account_id' => $account->id,
        'template_id' => 'simedia-single-portal',
        'media_urls' => ['https://example.test/cover.jpg'],
        'rendered_media_urls' => ['https://example.test/slide-1.png'],
    ]);

    return $content->refresh();
}

function publishableReels(User $user): Content
{
    $account = InstagramAccount::factory()->for($user)->create([
        'connected_account_id' => 'ca_123',
        'ig_user_id' => '17841400000',
        'username' => 'sample.newsroom',
        'status' => InstagramAccount::STATUS_CONNECTED,
    ]);

    $content = Content::factory()->for($user)->create([
        'title' => 'Harbour at dusk',
        'content_type' => ContentType::Reels,
        'status' => ContentStatus::Draft,
        'media_url' => 'https://example.test/reel.mp4',
        'draft_ready_at' => now(),
    ]);

    $version = $content->versions()->create([
        'label' => 'Versi User #1',
        'source' => VersionSource::User,
        'headline' => 'Harbour at dusk',
        'caption' => 'A caption',
        'hashtags' => ['#harbour'],
        'user_edited' => true,
        'slide_template_overlays' => ['https://example.test/overlay.png'],
    ]);

    $content->forceFill(['selected_version_id' => $version->id, 'aspect' => '9/16'])->save();

    $content->targets()->create([
        'instagram_account_id' => $account->id,
        'template_id' => 'simedia-single-portal',
        'media_urls' => ['https://example.test/reel.mp4'],
        'rendered_media_urls' => ['https://example.test/cover.png'],
        'rendered_video_url' => 'https://example.test/rendered-reel.mp4',
        'rendered_video_fingerprint' => hash('sha256', (string) json_encode([
            'https://example.test/reel.mp4',
            'https://example.test/overlay.png',
            null,
            true,
            '9/16',
            true,
        ])),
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

    // The job is sent after the batch commits; a success that queued nothing would never publish.
    Queue::assertPushed(PublishPublicationJob::class, 1);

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

test('a pending publication can be moved to another time', function () {
    Http::fake();

    $user = User::factory()->create();
    $content = publishableContent($user);

    $schedule = Schedule::factory()->for($user)->create([
        'content_id' => $content->id,
        'instagram_account_id' => null,
        'state' => PublicationState::Pending,
        'scheduled_at' => now()->addDay(),
    ]);

    $at = now()->addDays(3)->toIso8601String();

    $this->actingAs($user)
        ->patchJson("/api/v1/publications/{$schedule->id}/schedule", ['scheduled_at' => $at])
        ->assertOk()
        ->assertJsonPath('data.state', 'PENDING');

    expect($schedule->refresh()->scheduled_at->equalTo(Carbon::parse($at)->utc()))->toBeTrue();
});

test('a publication cannot be moved into the past or after it starts', function () {
    Http::fake();

    $user = User::factory()->create();
    $content = publishableContent($user);

    $schedule = Schedule::factory()->for($user)->create([
        'content_id' => $content->id,
        'instagram_account_id' => null,
        'state' => PublicationState::Pending,
        'scheduled_at' => now()->addDay(),
    ]);

    // The clock rule is shared with create, so a past moment is refused the same way.
    $this->actingAs($user)
        ->patchJson("/api/v1/publications/{$schedule->id}/schedule", [
            'scheduled_at' => now()->subHour()->toIso8601String(),
        ])
        ->assertStatus(422);

    $schedule->forceFill(['state' => PublicationState::Submitting])->save();

    $this->actingAs($user)
        ->patchJson("/api/v1/publications/{$schedule->id}/schedule", [
            'scheduled_at' => now()->addDays(2)->toIso8601String(),
        ])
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

    $this->actingAs(User::factory()->create())
        ->patchJson("/api/v1/publications/{$schedule->id}/schedule", [
            'scheduled_at' => now()->addDay()->toIso8601String(),
        ])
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

test('the wizard can schedule a draft for a future time', function () {
    Queue::fake();
    Http::fake();

    $user = User::factory()->create();
    $content = publishableContent($user);
    $at = now()->addDay()->toIso8601String();

    $this->actingAs($user)
        ->postJson("/api/v1/contents/{$content->id}/schedule", ['scheduled_at' => $at])
        ->assertStatus(201)
        ->assertJsonPath('data.state', 'PENDING');

    $schedule = Schedule::query()->where('content_id', $content->id)->firstOrFail();

    // Stored in UTC, and the content stays a draft until the post really exists.
    expect($schedule->mode)->toBe(PublicationService::MODE_AUTO)
        ->and($schedule->scheduled_at->equalTo(Carbon::parse($at)->utc()))->toBeTrue()
        ->and($content->refresh()->status)->toBe(ContentStatus::Draft);
});

test('a schedule in the past is refused', function () {
    Queue::fake();
    Http::fake();

    $user = User::factory()->create();
    $content = publishableContent($user);

    $this->actingAs($user)
        ->postJson("/api/v1/contents/{$content->id}/schedule", [
            'scheduled_at' => now()->subHour()->toIso8601String(),
        ])
        ->assertStatus(422);

    expect(Schedule::query()->count())->toBe(0);
});

test('a schedule without a time is refused', function () {
    Queue::fake();
    Http::fake();

    $user = User::factory()->create();
    $content = publishableContent($user);

    $this->actingAs($user)
        ->postJson("/api/v1/contents/{$content->id}/schedule", [])
        ->assertStatus(422);
});

test('another user cannot schedule this draft', function () {
    Queue::fake();
    Http::fake();

    $content = publishableContent(User::factory()->create());

    $this->actingAs(User::factory()->create())
        ->postJson("/api/v1/contents/{$content->id}/schedule", [
            'scheduled_at' => now()->addDay()->toIso8601String(),
        ])
        ->assertNotFound();
});

test('a reels draft creates a reels container and publishes it', function () {
    Queue::fake();
    Http::fake(composioPublishOk());

    $user = User::factory()->create();
    $content = publishableReels($user);

    $this->actingAs($user)->postJson('/api/v1/contents/publish', ['ids' => [$content->id]])->assertOk();
    $schedule = Schedule::query()->where('content_id', $content->id)->first();

    (new PublishPublicationJob($schedule->id))->handle(app(InstagramPublisher::class));

    Http::assertSent(fn ($request) => $request->url() === 'https://composio.test/api/v3.1/tools/execute/INSTAGRAM_POST_IG_USER_MEDIA'
        && $request['arguments']['media_type'] === 'REELS'
        && $request['arguments']['video_url'] === 'https://example.test/rendered-reel.mp4'
        && $request['arguments']['cover_url'] === 'https://example.test/cover.png'
        && $request['arguments']['share_to_feed'] === true);
});

test('a reel without a rendered video renders the clip before publishing', function () {
    Queue::fake();
    Http::fake(composioPublishOk());

    $user = User::factory()->create();
    $content = publishableReels($user);
    $content->targets()->first()->forceFill(['rendered_video_url' => null])->save();
    $content->selectedVersion->forceFill([
        'slide_template_overlays' => ['https://example.test/overlay.png'],
        'slide_clips' => [['start' => 2.0, 'end' => 12.0]],
        'slide_audio' => [false],
    ])->save();

    $renderer = Mockery::mock(VideoRenderer::class);
    $renderer->shouldReceive('render')
        ->once()
        ->with(
            'https://example.test/reel.mp4',
            'https://example.test/overlay.png',
            ['start' => 2.0, 'end' => 12.0],
            false,
            '9/16',
        )
        ->andReturn('https://example.test/rendered-reel.mp4');
    app()->instance(VideoRenderer::class, $renderer);
    app()->forgetInstance(InstagramPublisher::class);

    $publisher = app(InstagramPublisher::class);

    $this->actingAs($user)->postJson('/api/v1/contents/publish', ['ids' => [$content->id]])->assertOk();
    $schedule = Schedule::query()->where('content_id', $content->id)->first();

    (new PublishPublicationJob($schedule->id))->handle($publisher);

    expect($content->targets()->first()->refresh()->rendered_video_url)
        ->toBe('https://example.test/rendered-reel.mp4');

    Http::assertSent(fn ($request) => $request->url() === 'https://composio.test/api/v3.1/tools/execute/INSTAGRAM_POST_IG_USER_MEDIA'
        && $request['arguments']['video_url'] === 'https://example.test/rendered-reel.mp4');
});

test('a changed overlay invalidates the cached video render', function () {
    Queue::fake();
    Http::fake(composioPublishOk());

    $user = User::factory()->create();
    $content = publishableReels($user);
    $content->targets()->first()->forceFill([
        'rendered_video_url' => 'https://example.test/old-render.mp4',
        'rendered_video_fingerprint' => 'stale',
    ])->save();

    $renderer = Mockery::mock(VideoRenderer::class);
    $renderer->shouldReceive('render')
        ->once()
        ->andReturn('https://example.test/new-render.mp4');
    app()->instance(VideoRenderer::class, $renderer);
    app()->forgetInstance(InstagramPublisher::class);
    $publisher = app(InstagramPublisher::class);

    $this->actingAs($user)->postJson('/api/v1/contents/publish', ['ids' => [$content->id]])->assertOk();
    $schedule = Schedule::query()->where('content_id', $content->id)->first();

    (new PublishPublicationJob($schedule->id))->handle($publisher);

    $target = $content->targets()->first()->refresh();
    expect($target->rendered_video_url)->toBe('https://example.test/new-render.mp4')
        ->and($target->rendered_video_fingerprint)->not->toBe('stale')
        ->and($target->rendered_video_fingerprint)->toHaveLength(64);
});

test('a two slide carousel can be published', function () {
    Queue::fake();
    Http::fake(composioPublishOk());

    $user = User::factory()->create();
    $content = publishableContent($user);

    $content->forceFill(['content_type' => ContentType::Carousel])->save();
    $version = $content->selectedVersion;
    $version->forceFill([
        'slide_headlines' => ['', ''],
        'slide_bodies' => ['', 'Follow us'],
        'slide_media_urls' => ['https://example.test/1.jpg', 'https://example.test/2.jpg'],
    ])->save();
    $content->targets()->first()->forceFill([
        'media_urls' => ['https://example.test/1.jpg', 'https://example.test/2.jpg'],
        'rendered_media_urls' => ['https://example.test/s1.png', 'https://example.test/s2.png'],
    ])->save();

    $this->actingAs($user)
        ->postJson('/api/v1/contents/publish', ['ids' => [$content->id]])
        ->assertOk()
        ->assertJsonPath('data.queued', [$content->id]);
});

test('a one slide carousel is refused at publish time', function () {
    Queue::fake();
    Http::fake(composioPublishOk());

    $user = User::factory()->create();
    $content = publishableContent($user);

    $content->forceFill(['content_type' => ContentType::Carousel])->save();
    $content->targets()->first()->forceFill([
        'media_urls' => ['https://example.test/1.jpg'],
        'rendered_media_urls' => ['https://example.test/s1.png'],
    ])->save();

    $this->actingAs($user)
        ->postJson('/api/v1/contents/publish', ['ids' => [$content->id]])
        ->assertStatus(422);
});

test('a batch that cannot publish one draft leaves no schedule behind', function () {
    Queue::fake();

    $user = User::factory()->create();
    $publishable = publishableContent($user);
    // No target account, so this draft cannot go out; it is second in the request on purpose.
    $orphan = Content::factory()->for($user)->create([
        'content_type' => ContentType::SingleImage,
        'status' => ContentStatus::Draft,
        'media_url' => 'https://example.test/cover.jpg',
        'draft_ready_at' => now(),
    ]);

    $this->actingAs($user)->postJson('/api/v1/contents/publish', [
        'ids' => [$publishable->id, $orphan->id],
    ])->assertStatus(422);

    expect(Schedule::query()->where('content_id', $publishable->id)->exists())->toBeFalse();
    Queue::assertNothingPushed();
});

test('the state log records where a publication came from', function () {
    Queue::fake();
    Http::fake();

    $user = User::factory()->create();
    $content = publishableContent($user);
    $at = now()->addDay()->toIso8601String();

    $this->actingAs($user)
        ->postJson("/api/v1/contents/{$content->id}/schedule", ['scheduled_at' => $at])
        ->assertStatus(201);

    $schedule = Schedule::query()->where('content_id', $content->id)->firstOrFail();

    $created = PublicationStateLog::query()->where('schedule_id', $schedule->id)->orderBy('id')->firstOrFail();

    // A brand new schedule came from nothing, not from PENDING.
    expect($created->from_state)->toBeNull()
        ->and($created->to_state)->toBe(PublicationState::Pending->value);

    $this->actingAs($user)->postJson("/api/v1/publications/{$schedule->id}/cancel")->assertOk();

    $cancelled = PublicationStateLog::query()->where('schedule_id', $schedule->id)->orderByDesc('id')->firstOrFail();

    expect($cancelled->from_state)->toBe(PublicationState::Pending->value)
        ->and($cancelled->to_state)->toBe(PublicationState::Cancelled->value);
});

test('a cancelled publication remembers it was cancelled when it is scheduled again', function () {
    Queue::fake();
    Http::fake();

    $user = User::factory()->create();
    $content = publishableContent($user);
    $at = now()->addDay()->toIso8601String();

    $this->actingAs($user)
        ->postJson("/api/v1/contents/{$content->id}/schedule", ['scheduled_at' => $at])
        ->assertStatus(201);

    $schedule = Schedule::query()->where('content_id', $content->id)->firstOrFail();

    $this->actingAs($user)->postJson("/api/v1/publications/{$schedule->id}/cancel")->assertOk();

    $this->actingAs($user)
        ->postJson("/api/v1/contents/{$content->id}/schedule", ['scheduled_at' => $at])
        ->assertStatus(201);

    $retried = PublicationStateLog::query()->where('schedule_id', $schedule->id)->orderByDesc('id')->firstOrFail();

    expect($retried->from_state)->toBe(PublicationState::Cancelled->value)
        ->and($retried->to_state)->toBe(PublicationState::Pending->value);
});

test('scheduling the same draft twice keeps one row and explains the second', function () {
    Queue::fake();
    Http::fake();

    $user = User::factory()->create();
    $content = publishableContent($user);
    $at = now()->addDay()->toIso8601String();

    $this->actingAs($user)
        ->postJson("/api/v1/contents/{$content->id}/schedule", ['scheduled_at' => $at])
        ->assertStatus(201);

    $this->actingAs($user)
        ->postJson("/api/v1/contents/{$content->id}/schedule", ['scheduled_at' => $at])
        ->assertStatus(422);

    expect(Schedule::query()->where('content_id', $content->id)->count())->toBe(1);
});

test('a mixed image and video carousel publishes ordered children', function () {
    Queue::fake();

    $user = User::factory()->create();
    $content = publishableContent($user);
    $content->forceFill(['content_type' => ContentType::Carousel, 'aspect' => '4/5'])->save();
    $version = $content->selectedVersion;
    $version->forceFill([
        'slide_headlines' => ['', ''],
        'slide_bodies' => ['', 'A video point'],
        'slide_media_types' => ['image', 'video'],
        'slide_media_urls' => ['https://example.test/one.jpg', 'https://example.test/two.mp4'],
        'slide_template_overlays' => [null, 'https://example.test/overlay-2.png'],
        'slide_clips' => [null, ['start' => 2.0, 'end' => 10.0]],
        'slide_audio' => [null, true],
    ])->save();
    $content->targets()->first()->forceFill([
        'media_urls' => ['https://example.test/one.jpg', 'https://example.test/two.mp4'],
        'rendered_media_urls' => ['https://example.test/one.png', 'https://example.test/two-cover.png'],
        'rendered_video_urls' => [],
        'rendered_video_fingerprints' => [],
    ])->save();

    $renderer = Mockery::mock(VideoRenderer::class);
    $renderer->shouldReceive('render')
        ->once()
        ->with('https://example.test/two.mp4', 'https://example.test/overlay-2.png', ['start' => 2.0, 'end' => 10.0], true, '4/5')
        ->andReturn('https://example.test/rendered-two.mp4');
    app()->instance(VideoRenderer::class, $renderer);
    app()->forgetInstance(InstagramPublisher::class);

    $child = 0;
    Http::fake(function ($request) use (&$child) {
        if (str_contains($request->url(), 'INSTAGRAM_GET_POST_STATUS')) {
            return Http::response(['successful' => true, 'data' => ['status_code' => 'FINISHED']]);
        }

        if (str_contains($request->url(), 'INSTAGRAM_POST_IG_USER_MEDIA_PUBLISH')) {
            return Http::response(['successful' => true, 'data' => ['id' => 'post-mixed']]);
        }

        if (str_contains($request->url(), 'INSTAGRAM_POST_IG_USER_MEDIA')) {
            $child++;

            return Http::response(['successful' => true, 'data' => ['id' => 'child-'.$child]]);
        }

        if (str_contains($request->url(), 'INSTAGRAM_CREATE_CAROUSEL_CONTAINER')) {
            return Http::response(['successful' => true, 'data' => ['id' => 'carousel-mixed']]);
        }

        return Http::response(['successful' => true, 'data' => ['id' => 'post-mixed', 'permalink' => 'https://www.instagram.com/p/MIXED/']]);
    });

    $this->actingAs($user)->postJson('/api/v1/contents/publish', ['ids' => [$content->id]])->assertOk();
    $schedule = Schedule::query()->where('content_id', $content->id)->firstOrFail();

    (new PublishPublicationJob($schedule->id))->handle(app(InstagramPublisher::class));

    Http::assertSent(function ($request) {
        if (! str_contains($request->url(), 'INSTAGRAM_CREATE_CAROUSEL_CONTAINER')) {
            return false;
        }

        return $request['arguments']['children'] === ['child-1', 'child-2'];
    });

    Http::assertSent(fn ($request) => str_contains($request->url(), 'INSTAGRAM_POST_IG_USER_MEDIA')
        && ($request['arguments']['video_url'] ?? null) === 'https://example.test/rendered-two.mp4');

    expect($content->targets()->first()->refresh()->rendered_video_urls)
        ->toBe([null, 'https://example.test/rendered-two.mp4']);
});

test('a mixed carousel with a template-off video publishes and uses is_carousel_item', function () {
    Queue::fake();

    $user = User::factory()->create();
    $content = publishableContent($user);
    $content->forceFill(['content_type' => ContentType::Carousel, 'aspect' => '4/5'])->save();
    $version = $content->selectedVersion;
    $version->forceFill([
        'slide_media_types' => ['video', 'image'],
        'slide_media_urls' => ['https://example.test/one.mp4', 'https://example.test/two.jpg'],
        'slide_template_overlays' => [null, null],
        'slide_template_enabled' => [false, true],
        'slide_clips' => [['start' => 1.0, 'end' => 5.0], null],
        'slide_audio' => [true, null],
    ])->save();
    $content->targets()->first()->forceFill([
        'media_urls' => ['https://example.test/one.mp4', 'https://example.test/two.jpg'],
        'rendered_media_urls' => ['https://example.test/one.png', 'https://example.test/two.png'],
        'rendered_video_urls' => [],
        'rendered_video_fingerprints' => [],
    ])->save();

    $renderer = Mockery::mock(VideoRenderer::class);
    $renderer->shouldReceive('render')
        ->once()
        ->with('https://example.test/one.mp4', null, ['start' => 1.0, 'end' => 5.0], true, '4/5')
        ->andReturn('https://example.test/rendered-one.mp4');
    app()->instance(VideoRenderer::class, $renderer);
    app()->forgetInstance(InstagramPublisher::class);

    $child = 0;
    Http::fake(function ($request) use (&$child) {
        if (str_contains($request->url(), 'INSTAGRAM_GET_POST_STATUS')) {
            return Http::response(['successful' => true, 'data' => ['status_code' => 'FINISHED']]);
        }

        if (str_contains($request->url(), 'INSTAGRAM_POST_IG_USER_MEDIA_PUBLISH')) {
            return Http::response(['successful' => true, 'data' => ['id' => 'post-off']]);
        }

        if (str_contains($request->url(), 'INSTAGRAM_POST_IG_USER_MEDIA')) {
            $child++;

            return Http::response(['successful' => true, 'data' => ['id' => 'child-'.$child]]);
        }

        if (str_contains($request->url(), 'INSTAGRAM_CREATE_CAROUSEL_CONTAINER')) {
            return Http::response(['successful' => true, 'data' => ['id' => 'carousel-off']]);
        }

        return Http::response(['successful' => true, 'data' => ['id' => 'post-off', 'permalink' => 'https://www.instagram.com/p/OFF/']]);
    });

    $this->actingAs($user)->postJson('/api/v1/contents/publish', ['ids' => [$content->id]])->assertOk();
    $schedule = Schedule::query()->where('content_id', $content->id)->firstOrFail();
    (new PublishPublicationJob($schedule->id))->handle(app(InstagramPublisher::class));

    Http::assertSent(fn ($request) => str_contains($request->url(), 'INSTAGRAM_POST_IG_USER_MEDIA')
        && ($request['arguments']['is_carousel_item'] ?? false) === true
        && ($request['arguments']['media_type'] ?? null) === 'VIDEO'
        && ($request['arguments']['video_url'] ?? null) === 'https://example.test/rendered-one.mp4'
        && ! array_key_exists('content_type', $request['arguments']));

    Http::assertSent(fn ($request) => str_contains($request->url(), 'INSTAGRAM_POST_IG_USER_MEDIA')
        && ($request['arguments']['is_carousel_item'] ?? false) === true
        && ($request['arguments']['image_url'] ?? null) === 'https://example.test/two.png'
        && ! array_key_exists('content_type', $request['arguments']));
});

test('a mixed video with template enabled still requires its overlay', function () {
    Queue::fake();

    $user = User::factory()->create();
    $content = publishableContent($user);
    $content->forceFill(['content_type' => ContentType::Carousel, 'aspect' => '4/5'])->save();
    $content->selectedVersion->forceFill([
        'slide_media_types' => ['video', 'image'],
        'slide_media_urls' => ['https://example.test/one.mp4', 'https://example.test/two.jpg'],
        'slide_template_overlays' => [null, null],
        'slide_template_enabled' => [true, true],
    ])->save();
    $content->targets()->first()->forceFill([
        'media_urls' => ['https://example.test/one.mp4', 'https://example.test/two.jpg'],
        'rendered_media_urls' => ['https://example.test/one.png', 'https://example.test/two.png'],
    ])->save();

    Http::fake();
    $this->actingAs($user)->postJson('/api/v1/contents/publish', ['ids' => [$content->id]])->assertOk();
    $schedule = Schedule::query()->where('content_id', $content->id)->firstOrFail();

    expect(fn () => (new PublishPublicationJob($schedule->id))->handle(app(InstagramPublisher::class)))
        ->toThrow(ComposioException::class, 'Slide 0 needs a video and template overlay.');
});

test('a template-off Reel renders without an overlay', function () {
    Queue::fake();

    $user = User::factory()->create();
    $content = publishableReels($user);
    $content->selectedVersion->forceFill([
        'slide_template_overlays' => [null],
        'slide_template_enabled' => [false],
    ])->save();
    $content->targets()->first()->forceFill([
        'rendered_video_url' => null,
        'rendered_video_fingerprint' => null,
    ])->save();

    $renderer = Mockery::mock(VideoRenderer::class);
    $renderer->shouldReceive('render')
        ->once()
        ->with('https://example.test/reel.mp4', null, null, true, '9/16')
        ->andReturn('https://example.test/rendered-off-reel.mp4');
    app()->instance(VideoRenderer::class, $renderer);
    app()->forgetInstance(InstagramPublisher::class);

    Http::fake(composioPublishOk());
    $this->actingAs($user)->postJson('/api/v1/contents/publish', ['ids' => [$content->id]])->assertOk();
    $schedule = Schedule::query()->where('content_id', $content->id)->firstOrFail();
    (new PublishPublicationJob($schedule->id))->handle(app(InstagramPublisher::class));

    Http::assertSent(fn ($request) => str_contains($request->url(), 'INSTAGRAM_POST_IG_USER_MEDIA')
        && ($request['arguments']['video_url'] ?? null) === 'https://example.test/rendered-off-reel.mp4');
});

test('cancelling a scheduled publication keeps the content as a draft and allows rescheduling', function () {
    Queue::fake();

    $user = User::factory()->create();
    $content = publishableContent($user);
    $firstSlot = now()->addHours(2)->startOfMinute()->toIso8601String();
    $secondSlot = now()->addHours(4)->startOfMinute()->toIso8601String();

    $scheduled = $this->actingAs($user)
        ->postJson("/api/v1/contents/{$content->id}/schedule", ['scheduled_at' => $firstSlot])
        ->assertCreated();

    $scheduleId = $scheduled->json('data.id');

    $this->actingAs($user)
        ->postJson("/api/v1/publications/{$scheduleId}/cancel")
        ->assertOk()
        ->assertJsonPath('data.state', PublicationState::Cancelled->value);

    expect($content->fresh()->status)->toBe(ContentStatus::Draft);

    $rescheduled = $this->actingAs($user)
        ->postJson("/api/v1/contents/{$content->id}/schedule", ['scheduled_at' => $secondSlot])
        ->assertCreated()
        ->assertJsonPath('data.id', $scheduleId)
        ->assertJsonPath('data.state', PublicationState::Pending->value)
        ->assertJsonPath('data.latest_attempt.state', PublicationState::Pending->value);

    $schedule = Schedule::query()->with('latestAttempt')->findOrFail($scheduleId);

    expect($schedule->latestAttempt?->attempt_number)->toBe(2)
        ->and($rescheduled->json('data.latest_attempt.state'))->toBe(PublicationState::Pending->value);
});
