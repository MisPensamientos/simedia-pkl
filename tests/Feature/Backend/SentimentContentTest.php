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

    expect($dialog)->toContain('generateContent')
        ->and($dialog)->toContain('/contents`')
        ->and($dialog)->toContain('Open in Create')
        ->and($dialog)->toContain('Generate')
        ->and($dialog)->toContain('accounts: InstagramAccount[]')
        ->and($dialog)->not->toContain('draftToText')
        ->and($dialog)->not->toContain('Copy')
        ->and($page)->toContain('accounts: InstagramAccount[]')
        ->and($page)->toContain('accounts={accounts}');
});

test('the post dialog keeps stance instructions but no article selector', function () {
    $dialog = file_get_contents(resource_path('js/components/simedia/sentiment/SentimentDetailDialog.tsx'));
    $lib = file_get_contents(resource_path('js/lib/sentiment.ts'));

    expect($dialog)->toContain('stanceInstructions')
        ->and($dialog)->not->toContain('Reference article')
        ->and($dialog)->not->toContain('news_item_id')
        ->and($lib)->toContain('Argue against')
        ->and($lib)->toContain('Defend the position');
});
