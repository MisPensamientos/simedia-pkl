<?php

use App\Enums\ContentStatus;
use App\Enums\PublicationState;
use App\Models\Content;
use App\Models\ContentTarget;
use App\Models\ContentVersion;
use App\Models\InstagramAccount;
use App\Models\Schedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

test('the content page lists unfinished drafts as well as finished ones', function () {
    $user = User::factory()->create();

    // A draft is unfinished until the operator saves it; the page is where they go to find it and
    // finish it, so hiding it until it is ready made the work disappear.
    $unfinished = Content::factory()->for($user)->create(['draft_ready_at' => null]);
    $ready = Content::factory()->for($user)->create(['draft_ready_at' => now()]);

    $this->actingAs($user)->get('/simedia/content')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('contents', 2)
            // Newest first, and the id breaks a tie when both rows share a created_at second.
            ->where('contents.0.id', $ready->id)
            ->where('contents.1.id', $unfinished->id)
        );
});

test('another users draft never reaches the page', function () {
    $mine = User::factory()->create();
    $theirs = User::factory()->create();

    Content::factory()->for($theirs)->create(['draft_ready_at' => null]);

    $this->actingAs($mine)->get('/simedia/content')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('contents', 0));
});

test('the content page receives contents, publications and accounts', function () {
    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create();
    $content = Content::factory()->for($user)->create(['draft_ready_at' => now()]);
    ContentTarget::factory()->create([
        'content_id' => $content->id,
        'instagram_account_id' => $account->id,
    ]);
    Schedule::factory()->for($user)->create([
        'content_id' => $content->id,
        'instagram_account_id' => $account->id,
        'state' => PublicationState::Published,
        'mode' => 'now',
    ]);

    $this->actingAs($user)->get('/simedia/content')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('content')
            ->has('contents', 1)
            ->has('publications', 1)
            ->has('accounts', 1)
            ->where('publications.0.state', 'PUBLISHED')
            ->where('contents.0.id', $content->id)
        );
});

test('the content page never includes another users rows', function () {
    $mine = User::factory()->create();
    $theirs = User::factory()->create();
    Content::factory()->for($theirs)->create(['draft_ready_at' => now()]);

    $this->actingAs($mine)->get('/simedia/content')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('contents', 0));
});

test('a user cannot delete another users content', function () {
    $content = Content::factory()->for(User::factory()->create())->create();

    $this->actingAs(User::factory()->create())
        ->deleteJson("/api/v1/contents/{$content->id}")
        ->assertNotFound();
});

test('deleting a draft removes it and its versions', function () {
    $user = User::factory()->create();
    $content = Content::factory()->for($user)->create(['draft_ready_at' => now()]);
    $content->versions()->create([
        'label' => 'Versi User #1', 'source' => 'User',
        'headline' => 'h', 'caption' => 'c', 'hashtags' => [], 'user_edited' => true,
    ]);

    $this->actingAs($user)
        ->deleteJson("/api/v1/contents/{$content->id}")
        ->assertOk();

    expect(Content::find($content->id))->toBeNull()
        ->and(ContentVersion::where('content_id', $content->id)->count())->toBe(0);
});

test('a published content can be deleted from Simedia', function () {
    $user = User::factory()->create();
    $content = Content::factory()->for($user)->create(['status' => ContentStatus::Published]);

    $this->actingAs($user)
        ->deleteJson("/api/v1/contents/{$content->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $content->id)
        ->assertJsonPath('data.published_deleted', 1);

    expect(Content::find($content->id))->toBeNull();
});

test('a content actively being published cannot be deleted', function () {
    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create();
    $content = Content::factory()->for($user)->create(['status' => ContentStatus::Draft]);
    Schedule::factory()->for($user)->for($content)->for($account)->create([
        'state' => PublicationState::Submitting,
        'scheduled_at' => now(),
    ]);

    $this->actingAs($user)
        ->deleteJson("/api/v1/contents/{$content->id}")
        ->assertStatus(409);

    expect(Content::find($content->id))->not->toBeNull();
});

test('bulk delete removes both draft and published content while skipping actively publishing posts', function () {
    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create();
    $draft = Content::factory()->for($user)->create(['status' => ContentStatus::Draft]);
    $published = Content::factory()->for($user)->create(['status' => ContentStatus::Published]);
    $publishing = Content::factory()->for($user)->create(['status' => ContentStatus::Draft]);
    Schedule::factory()->for($user)->for($publishing)->for($account)->create([
        'state' => PublicationState::Submitting,
        'scheduled_at' => now(),
    ]);

    $this->actingAs($user)
        ->deleteJson('/api/v1/contents/bulk', [
            'ids' => [$draft->id, $published->id, $publishing->id],
        ])
        ->assertOk()
        ->assertJsonPath('data.published_deleted', 1);

    expect(Content::find($draft->id))->toBeNull()
        ->and(Content::find($published->id))->toBeNull()
        ->and(Content::find($publishing->id))->not->toBeNull();
});

test('nested collections reach the page as arrays and not resource objects', function () {
    $user = User::factory()->create();
    $content = Content::factory()->for($user)->create(['draft_ready_at' => null]);
    $content->versions()->create([
        'label' => 'Versi User #1',
        'source' => 'User',
        'headline' => 'Headline',
        'caption' => 'Caption',
        'hashtags' => ['#tag'],
        'user_edited' => true,
    ]);

    $response = $this->actingAs($user)->get('/simedia/content');

    // `->resolve()` leaves each nested `Resource::collection()` as an object, so the browser got
    // `{"0": {...}}` and every `.find`/`.map` on `versions` or `targets` threw.
    $props = $response->viewData('page')['props'];

    expect($props['contents'][0]['versions'])->toBeArray()
        ->and($props['contents'][0]['targets'])->toBeArray()
        ->and($props['contents'][0]['versions'][0]['headline'])->toBe('Headline');
});

test('the wizard save keeps the slide media on the target account', function () {
    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create();

    // Publishing checks the target's own media list, so a save without it leaves a draft that can
    // never go out even though its slides are all there.
    $this->actingAs($user)
        ->postJson('/api/v1/contents', [
            'title' => 'Carousel with media',
            'content_type' => 'Carousel',
            'headline' => 'h',
            'caption' => 'c',
            'hashtags' => [],
            'slide_headlines' => ['', 'Point', ''],
            'slide_bodies' => ['', 'Body', 'Follow us'],
            'slide_media_urls' => [
                'https://example.test/1.jpg',
                'https://example.test/2.jpg',
                'https://example.test/3.jpg',
            ],
            'targets' => [[
                'account_id' => $account->id,
                'template_id' => 'simedia-single-portal',
                'media_urls' => [
                    'https://example.test/1.jpg',
                    'https://example.test/2.jpg',
                    'https://example.test/3.jpg',
                ],
            ]],
            'draft_ready' => false,
        ])
        ->assertCreated()
        ->assertJsonPath('data.targets.0.media_urls.1', 'https://example.test/2.jpg');

    expect(ContentTarget::query()->first()->media_urls)
        ->toBe(['https://example.test/1.jpg', 'https://example.test/2.jpg', 'https://example.test/3.jpg']);
});

test('an image draft accepts null clip slots', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->postJson('/api/v1/contents', [
        'title' => 'Harbour at dusk',
        'content_type' => 'Single Image',
        'headline' => 'h',
        'caption' => 'c',
        'hashtags' => [],
        'media_url' => 'https://example.test/photo.jpg',
        'slide_media_urls' => ['https://example.test/photo.jpg'],
        'slide_media_types' => ['image'],
        'slide_clips' => [null],
        'slide_audio' => [null],
        'slide_covers' => [null],
        'slide_template_overlays' => [null],
        'draft_ready' => false,
    ])->assertCreated();
});

test('a reels draft accepts the reels type and the nine by sixteen aspect', function () {
    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create();

    $this->actingAs($user)->postJson('/api/v1/contents', [
        'title' => 'Harbour at dusk',
        'content_type' => 'Reels',
        'aspect' => '9/16',
        'headline' => 'Harbour at dusk',
        'caption' => 'A short reel.',
        'hashtags' => [],
        'media_url' => 'https://example.test/reel.mp4',
        'slide_media_urls' => ['https://example.test/reel.mp4'],
        'targets' => [[
            'account_id' => $account->id,
            'template_id' => 'simedia-single-portal',
            'media_urls' => ['https://example.test/reel.mp4'],
        ]],
        'draft_ready' => false,
    ])->assertCreated()
        ->assertJsonPath('data.content_type', 'Reels')
        ->assertJsonPath('data.aspect', '9/16');
});

test('video clip metadata is saved with the version', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->postJson('/api/v1/contents', [
        'title' => 'Harbour at dusk',
        'content_type' => 'Reels',
        'aspect' => '9/16',
        'headline' => 'Harbour at dusk',
        'caption' => 'A short reel.',
        'hashtags' => [],
        'media_url' => 'https://example.test/reel.mp4',
        'slide_media_urls' => ['https://example.test/reel.mp4'],
        'slide_framings' => [['fit' => 'cover', 'x' => 50, 'y' => 50, 'zoom' => 1]],
        'slide_media_types' => ['video'],
        'slide_clips' => [['start' => 3.5, 'end' => 40.5]],
        'slide_audio' => [false],
        'slide_covers' => ['https://example.test/cover.jpg'],
        'slide_cover_selected' => [true],
        'slide_template_overlays' => ['https://example.test/overlay.png'],
        'draft_ready' => false,
    ])->assertCreated()
        ->assertJsonPath('data.versions.0.slide_media_types.0', 'video')
        ->assertJsonPath('data.versions.0.slide_clips.0.end', 40.5)
        ->assertJsonPath('data.versions.0.slide_audio.0', false)
        ->assertJsonPath('data.versions.0.slide_cover_selected.0', true)
        ->assertJsonPath('data.versions.0.slide_template_overlays.0', 'https://example.test/overlay.png');
});

test('a ready reel saves with exactly one video', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->postJson('/api/v1/contents', [
        'title' => 'Harbour at dusk',
        'content_type' => 'Reels',
        'aspect' => '9/16',
        'headline' => 'Harbour at dusk',
        'caption' => 'A short reel.',
        'hashtags' => [],
        'media_url' => 'https://example.test/reel.mp4',
        'slide_media_urls' => ['https://example.test/reel.mp4'],
        'slide_template_overlays' => ['https://example.test/overlay.png'],
        'draft_ready' => true,
    ])->assertCreated()
        ->assertJsonPath('data.draft_ready', true);
});

test('a ready reel refuses a second video', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->postJson('/api/v1/contents', [
        'title' => 'Harbour at dusk',
        'content_type' => 'Reels',
        'aspect' => '9/16',
        'headline' => 'Harbour at dusk',
        'caption' => 'A short reel.',
        'hashtags' => [],
        'media_url' => 'https://example.test/reel.mp4',
        'slide_media_urls' => ['https://example.test/reel.mp4', 'https://example.test/second.mp4'],
        'draft_ready' => true,
    ])->assertStatus(422)
        ->assertJsonValidationErrors('slide_media_urls');
});

test('wide 16:9 aspect is rejected when saving content', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->postJson('/api/v1/contents', [
        'title' => 'Wide attempt',
        'content_type' => 'Single Image',
        'aspect' => '16/9',
    ])->assertStatus(422)
        ->assertJsonValidationErrors(['aspect']);
});
