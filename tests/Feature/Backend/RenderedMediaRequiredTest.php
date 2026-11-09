<?php

use App\Enums\ContentStatus;
use App\Enums\ContentType;
use App\Enums\VersionSource;
use App\Jobs\PublishPublicationJob;
use App\Models\Content;
use App\Models\InstagramAccount;
use App\Models\Schedule;
use App\Models\User;
use App\Services\Publishing\InstagramPublisher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

/**
 * A draft saved before slides were rendered must not reach Instagram as a bare photograph.
 *
 * The photograph is the edit surface, not the post: publishing it is the bug this whole column
 * exists to prevent, and a post on Instagram can never be retracted by this system.
 */
beforeEach(function () {
    config([
        'services.composio.api_key' => 'test-key',
        'services.composio.base_url' => 'https://composio.test',
        'services.composio.tool_version' => '20260915_00',
    ]);
});

function legacyDraft(User $user): Content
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

    // `rendered_media_urls` stays empty: this is the row shape saved before rendering existed.
    $content->targets()->create([
        'instagram_account_id' => $account->id,
        'template_id' => 'simedia-single-portal',
        'media_urls' => ['https://example.test/cover.jpg'],
    ]);

    return $content->refresh();
}

test('a draft with no rendered slide fails instead of publishing its photograph', function () {
    Http::fake(['composio.test/*' => Http::response(['successful' => true, 'data' => ['id' => 'x']])]);

    $user = User::factory()->create();
    $content = legacyDraft($user);

    // Refused at the request that would start the publication, with a reason the operator can act
    // on: the same request would otherwise queue a post nobody can take down.
    $this->actingAs($user)->postJson('/api/v1/contents/publish', ['ids' => [$content->id]])
        ->assertStatus(422)
        ->assertJsonValidationErrors('content_id');

    // Nothing was created and nothing was sent.
    expect(Schedule::query()->count())->toBe(0);
    Http::assertNothingSent();
});

test('the same draft publishes once its slides are rendered', function () {
    Http::fake([
        'composio.test/api/v3.1/tools/execute/INSTAGRAM_POST_IG_USER_MEDIA' => Http::response([
            'successful' => true, 'data' => ['id' => 'creation_1'],
        ]),
        'composio.test/api/v3.1/tools/execute/INSTAGRAM_POST_IG_USER_MEDIA_PUBLISH' => Http::response([
            'successful' => true, 'data' => ['id' => 'post_1'],
        ]),
        'composio.test/api/v3.1/tools/execute/INSTAGRAM_GET_IG_MEDIA' => Http::response([
            'successful' => true, 'data' => ['permalink' => 'https://www.instagram.com/p/ABC123/'],
        ]),
        'example.test/*' => Http::response('', 200, ['Content-Type' => 'image/png']),
    ]);

    $user = User::factory()->create();
    $content = legacyDraft($user);

    $content->targets()->firstOrFail()->forceFill([
        'rendered_media_urls' => ['https://example.test/slide-rendered.png'],
    ])->save();

    $this->actingAs($user)->postJson('/api/v1/contents/publish', ['ids' => [$content->id]])->assertOk();

    $schedule = Schedule::query()->firstOrFail();

    (new PublishPublicationJob($schedule->id))->handle(app(InstagramPublisher::class));

    expect($schedule->fresh()->state->value)->toBe('PUBLISHED');
});
