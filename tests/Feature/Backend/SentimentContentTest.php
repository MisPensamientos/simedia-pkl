<?php

use App\Models\Content;
use App\Models\InstagramAccount;
use App\Models\SentimentPost;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('generating a stance seeds a content draft and links it to the slot', function () {
    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create(['template_id' => 'signal']);
    $post = SentimentPost::factory()->for($user)->create([
        'caption' => 'Banjir di kalteng merendam jalan utama.',
        'hashtags' => ['#kalteng'],
        'slide_count' => 2,
        'image_urls' => ['https://cdn.test/cover.jpg'],
    ]);

    $this->actingAs($user)
        ->postJson("/api/v1/sentiment-posts/{$post->id}/contents", [
            'stance' => 'contra',
            'account_id' => $account->id,
        ])
        ->assertCreated()
        ->assertJsonPath('data.stance', 'contra')
        ->assertJsonPath('data.content.content_type', 'Carousel');

    $content = Content::query()->firstOrFail();

    expect($content->user_id)->toBe($user->id)
        ->and($content->targets()->first()?->instagram_account_id)->toBe($account->id)
        ->and($content->targets()->first()?->template_id)->toBe('signal')
        ->and($post->fresh()->contra_content_id)->toBe($content->id)
        ->and($post->fresh()->pro_content_id)->toBeNull();
});

test('asking for the same stance again reuses the linked draft', function () {
    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create();
    $post = SentimentPost::factory()->for($user)->create();

    $first = $this->actingAs($user)->postJson("/api/v1/sentiment-posts/{$post->id}/contents", [
        'stance' => 'pro',
        'account_id' => $account->id,
    ])->assertCreated()->json('data.content.id');

    $second = $this->actingAs($user)->postJson("/api/v1/sentiment-posts/{$post->id}/contents", [
        'stance' => 'pro',
        'account_id' => $account->id,
    ])->assertOk()->json('data.content.id');

    expect($second)->toBe($first)->and(Content::count())->toBe(1);
});

test('changing the slide count creates a new seed for the stance', function () {
    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create();
    $post = SentimentPost::factory()->for($user)->create([
        'slide_count' => 1,
        'image_urls' => ['https://cdn.test/cover.jpg'],
    ]);

    $first = $this->actingAs($user)->postJson("/api/v1/sentiment-posts/{$post->id}/contents", [
        'stance' => 'contra',
        'account_id' => $account->id,
        'slides' => 1,
    ])->assertCreated()->json('data.content.id');

    $second = $this->actingAs($user)->postJson("/api/v1/sentiment-posts/{$post->id}/contents", [
        'stance' => 'contra',
        'account_id' => $account->id,
        'slides' => 3,
    ])->assertOk()->json('data.content.id');

    $content = Content::query()->findOrFail($second);

    expect($second)->not->toBe($first)
        ->and($content->content_type->value)->toBe('Carousel')
        ->and($content->versions()->first()->slide_bodies)->toHaveCount(3)
        ->and($post->fresh()->contra_content_id)->toBe($second);
});

test('another operator account is rejected', function () {
    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for(User::factory())->create();
    $post = SentimentPost::factory()->for($user)->create();

    $this->actingAs($user)->postJson("/api/v1/sentiment-posts/{$post->id}/contents", [
        'stance' => 'contra',
        'account_id' => $account->id,
    ])->assertUnprocessable()->assertJsonValidationErrors('account_id');
});

test('a disconnected account is rejected', function () {
    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create(['status' => 'disconnected']);
    $post = SentimentPost::factory()->for($user)->create();

    $this->actingAs($user)->postJson("/api/v1/sentiment-posts/{$post->id}/contents", [
        'stance' => 'contra',
        'account_id' => $account->id,
    ])->assertUnprocessable()->assertJsonValidationErrors('account_id');
});

test('another operator post is a 404', function () {
    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create();
    $post = SentimentPost::factory()->for(User::factory())->create();

    $this->actingAs($user)->postJson("/api/v1/sentiment-posts/{$post->id}/contents", [
        'stance' => 'contra',
        'account_id' => $account->id,
    ])->assertNotFound();
});

test('deleting the content clears the slot', function () {
    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create();
    $post = SentimentPost::factory()->for($user)->create();

    $this->actingAs($user)->postJson("/api/v1/sentiment-posts/{$post->id}/contents", [
        'stance' => 'contra',
        'account_id' => $account->id,
    ])->assertCreated();

    Content::query()->delete();

    expect($post->fresh()->contra_content_id)->toBeNull();
});

test('the dialog generates full content through the create pipeline', function () {
    $dialog = file_get_contents(resource_path('js/components/simedia/sentiment/SentimentDetailDialog.tsx'));
    $page = file_get_contents(resource_path('js/pages/sentiment.tsx'));
    $loader = file_get_contents(resource_path('js/components/simedia/sentiment/GenerationDialog.tsx'));

    expect($dialog)->toContain('onGenerate')
        ->and($dialog)->toContain('Generate')
        ->and($dialog)->toContain('accounts: InstagramAccount[]')
        ->and($dialog)->not->toContain('draftToText')
        ->and($dialog)->not->toContain('Copy')
        ->and($page)->toContain('accounts: InstagramAccount[]')
        ->and($page)->toContain('GenerationDialog')
        ->and($loader)->toContain('generateContent')
        ->and($loader)->toContain('/contents`');
});

test('the post dialog keeps stance instructions but no article selector', function () {
    $dialog = file_get_contents(resource_path('js/components/simedia/sentiment/SentimentDetailDialog.tsx'));
    $lib = file_get_contents(resource_path('js/lib/sentiment.ts'));

    $loader = file_get_contents(resource_path('js/components/simedia/sentiment/GenerationDialog.tsx'));

    expect($loader)->toContain('stanceInstructions')
        ->and($dialog)->not->toContain('Reference article')
        ->and($dialog)->not->toContain('news_item_id')
        ->and($lib)->toContain('Argue against')
        ->and($lib)->toContain('Defend the position');
});

test('the post detail slide count controls the seeded content type', function () {
    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create();
    $post = SentimentPost::factory()->for($user)->create(['slide_count' => 1]);

    $this->actingAs($user)->postJson("/api/v1/sentiment-posts/{$post->id}/contents", [
        'stance' => 'contra',
        'account_id' => $account->id,
        'slides' => 3,
    ])->assertCreated();

    $content = Content::firstOrFail();

    expect($content->content_type->value)->toBe('Carousel')
        ->and($content->versions()->first()->slide_bodies)->toHaveCount(3);
});

test('a slide count outside one to five is rejected', function () {
    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create();
    $post = SentimentPost::factory()->for($user)->create();

    $this->actingAs($user)->postJson("/api/v1/sentiment-posts/{$post->id}/contents", [
        'stance' => 'contra',
        'account_id' => $account->id,
        'slides' => 6,
    ])->assertUnprocessable()->assertJsonValidationErrors('slides');
});

test('the post dialog offers automatic and custom prompt generation', function () {
    $dialog = file_get_contents(resource_path('js/components/simedia/sentiment/SentimentDetailDialog.tsx'));
    $loader = file_get_contents(resource_path('js/components/simedia/sentiment/GenerationDialog.tsx'));
    $lib = file_get_contents(resource_path('js/lib/sentiment.ts'));

    expect($dialog)->toContain('Custom prompt')
        ->and($dialog)->toContain('maxLength={800}')
        ->and($dialog)->toContain('Enter a custom prompt before generating.')
        ->and($dialog)->toContain('promptMode')
        ->and($dialog)->toContain('Generate Contra')
        ->and($dialog)->toContain('Generate Pro')
        ->and($dialog)->toContain('Open original post')
        ->and($loader)->toContain('request.promptMode')
        ->and($loader)->toContain('request.customPrompt')
        ->and($lib)->toContain('User instructions:')
        ->and($lib)->toContain('.slice(0, 1000)');
});

test('seeding a one-slide draft from a scraped sentiment video carries the video as a reel', function () {
    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create([
        'status' => InstagramAccount::STATUS_CONNECTED,
    ]);
    $post = SentimentPost::factory()->for($user)->create([
        'type' => 'Video',
        'aspect' => '9/16',
        'slide_count' => 1,
        'image_urls' => ['https://example.test/storage/media/cover.jpg'],
        'video_url' => 'https://example.test/storage/media/reel.mp4',
    ]);

    $response = $this->actingAs($user)
        ->postJson("/api/v1/sentiment-posts/{$post->id}/contents", [
            'stance' => 'pro',
            'account_id' => $account->id,
            'slides' => 1,
        ])
        ->assertCreated();

    $content = Content::query()->with(['versions', 'targets'])->findOrFail($response->json('data.content.id'));
    $version = $content->versions->firstOrFail();
    $target = $content->targets->firstOrFail();

    expect($content->content_type->value)->toBe('Reels')
        ->and($content->aspect->value)->toBe('9/16')
        ->and($content->media_url)->toBe('https://example.test/storage/media/reel.mp4')
        ->and($version->slide_media_urls)->toBe(['https://example.test/storage/media/reel.mp4'])
        ->and($version->slide_media_types)->toBe(['video'])
        ->and($version->slide_covers)->toBe(['https://example.test/storage/media/cover.jpg'])
        ->and($target->media_urls)->toBe(['https://example.test/storage/media/reel.mp4']);
});

test('seeding a multi-slide carousel from a scraped sentiment video puts the video on slide 1 with its cover', function () {
    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create([
        'status' => InstagramAccount::STATUS_CONNECTED,
    ]);
    $post = SentimentPost::factory()->for($user)->create([
        'type' => 'Video',
        'aspect' => '9/16',
        'slide_count' => 1,
        'image_urls' => ['https://example.test/storage/media/cover.jpg'],
        'video_url' => 'https://example.test/storage/media/reel.mp4',
    ]);

    $response = $this->actingAs($user)
        ->postJson("/api/v1/sentiment-posts/{$post->id}/contents", [
            'stance' => 'contra',
            'account_id' => $account->id,
            'slides' => 3,
        ])
        ->assertCreated();

    $content = Content::query()->with(['versions', 'targets'])->findOrFail($response->json('data.content.id'));
    $version = $content->versions->firstOrFail();

    expect($content->content_type->value)->toBe('Carousel')
        ->and($content->aspect->value)->toBe('4/5')
        ->and($content->media_url)->toBe('https://example.test/storage/media/reel.mp4')
        ->and($version->slide_media_urls)->toBe(['https://example.test/storage/media/reel.mp4', '', ''])
        ->and($version->slide_media_types)->toBe(['video', 'image', 'image'])
        ->and($version->slide_covers)->toBe(['https://example.test/storage/media/cover.jpg', null, null]);
});
