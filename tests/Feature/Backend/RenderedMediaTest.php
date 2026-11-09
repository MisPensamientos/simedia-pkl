<?php

use App\Enums\ContentStatus;
use App\Enums\ContentType;
use App\Enums\VersionSource;
use App\Jobs\PublishPublicationJob;
use App\Models\Content;
use App\Models\ContentTarget;
use App\Models\InstagramAccount;
use App\Models\Schedule;
use App\Models\User;
use App\Services\Publishing\InstagramPublisher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

test('the publisher sends the rendered slides, not the source photographs', function () {
    config([
        'services.composio.api_key' => 'test-key',
        'services.composio.base_url' => 'https://composio.test',
        'services.composio.tool_version' => '20260915_00',
    ]);

    $user = User::factory()->create();
    $content = publishableDraft($user);
    // Both lists are present: the photographs the operator edited and the slides a follower sees.
    $content->targets()->firstOrFail()->forceFill([
        'rendered_media_urls' => ['https://example.test/slide-rendered.png'],
    ])->save();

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

    $this->actingAs($user)->postJson('/api/v1/contents/publish', ['ids' => [$content->id]])->assertOk();

    (new PublishPublicationJob(Schedule::query()->firstOrFail()->id))->handle(app(InstagramPublisher::class));

    // The container was created from the rendered slide; the photograph never reached Instagram.
    Http::assertSent(function ($request) {
        $body = json_encode($request->data());

        return str_contains($body, 'slide-rendered.png') && ! str_contains($body, 'cover.jpg');
    });
});

/** A ready draft whose publication can reach the provider's tools. */
function publishableDraft(User $user): Content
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

test('a target keeps both the photographs and the rendered slides', function () {
    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create();
    $content = Content::factory()->for($user)->create(['content_type' => ContentType::Carousel]);

    $target = $content->targets()->create([
        'instagram_account_id' => $account->id,
        'template_id' => 'simedia-carousel-newsroom',
        'media_urls' => ['https://example.test/photo-1.jpg'],
        'rendered_media_urls' => ['https://example.test/slide-1.png', 'https://example.test/slide-2.png'],
    ]);

    expect($target->fresh()->rendered_media_urls)->toBe([
        'https://example.test/slide-1.png',
        'https://example.test/slide-2.png',
    ]);
});

test('the save endpoint stores the rendered slides it is given', function () {
    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create();

    $this->actingAs($user)->postJson('/api/v1/contents', [
        'title' => 'A rendered carousel',
        'content_type' => 'Carousel',
        'headline' => 'A rendered carousel',
        'caption' => 'Caption.',
        'hashtags' => ['#simedia'],
        'slide_headlines' => ['one', 'two'],
        'slide_bodies' => ['body one', 'body two'],
        'targets' => [[
            'account_id' => $account->id,
            'template_id' => 'simedia-carousel-newsroom',
            'media_urls' => ['https://example.test/photo-1.jpg'],
            'rendered_media_urls' => ['https://example.test/slide-1.png', 'https://example.test/slide-2.png'],
        ]],
    ])->assertCreated();

    $target = ContentTarget::query()->where('instagram_account_id', $account->id)->firstOrFail();

    expect($target->media_urls)->toBe(['https://example.test/photo-1.jpg'])
        ->and($target->rendered_media_urls)->toBe([
            'https://example.test/slide-1.png',
            'https://example.test/slide-2.png',
        ]);
});

test('a rendered url must be absolute https, like every other media url', function () {
    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create();

    $this->actingAs($user)->postJson('/api/v1/contents', [
        'title' => 'A rendered carousel',
        'content_type' => 'Carousel',
        'headline' => 'A rendered carousel',
        'caption' => 'Caption.',
        'hashtags' => [],
        'targets' => [[
            'account_id' => $account->id,
            'media_urls' => ['https://example.test/photo-1.jpg'],
            'rendered_media_urls' => ['blob:http://127.0.0.1/abc'],
        ]],
    ])->assertStatus(422)->assertJsonValidationErrors('targets.0.rendered_media_urls.0');
});
