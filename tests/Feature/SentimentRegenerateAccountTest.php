<?php

use App\Enums\ContentStatus;
use App\Models\Content;
use App\Models\InstagramAccount;
use App\Models\SentimentPost;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('regenerating a sentiment stance with a different account reassigns the target account, template, and cover handle', function () {
    $user = User::factory()->create();
    $firstAccount = InstagramAccount::factory()->for($user)->create([
        'username' => 'narvianews',
        'template_id' => 'simedia-single-portal',
        'status' => InstagramAccount::STATUS_CONNECTED,
    ]);
    $secondAccount = InstagramAccount::factory()->for($user)->create([
        'username' => 'bogor.info_',
        'template_id' => 'simedia-editorial-card',
        'status' => InstagramAccount::STATUS_CONNECTED,
    ]);

    $post = SentimentPost::create([
        'user_id' => $user->id,
        'keyword' => 'polda',
        'platform' => 'instagram',
        'short_code' => 'sc_regen_1',
        'handle' => '@tanahbumbuinfo',
        'caption' => 'Tongkat kepemimpinan Polda Kalsel resmi berganti.',
        'image_urls' => ['https://example.test/cover.jpg'],
        'type' => 'Image',
        'slide_count' => 3,
        'sentiment' => 'positive',
        'sentiment_reason' => 'Neutral news report.',
        'sentiment_at' => now(),
        'synced_at' => now(),
    ]);

    $first = $this->actingAs($user)
        ->postJson("/api/v1/sentiment-posts/{$post->id}/contents", [
            'stance' => 'contra',
            'account_id' => $firstAccount->id,
            'slides' => 3,
        ])
        ->assertCreated();

    $contentId = (int) $first->json('data.content.id');
    $content = Content::query()->with(['targets', 'versions'])->findOrFail($contentId);
    $content->targets()->first()->forceFill(['rendered_media_urls' => ['https://example.test/old-render.png']])->save();

    $second = $this->actingAs($user)
        ->postJson("/api/v1/sentiment-posts/{$post->id}/contents", [
            'stance' => 'contra',
            'account_id' => $secondAccount->id,
            'slides' => 3,
        ])
        ->assertOk();

    expect((int) $second->json('data.content.id'))->toBe($contentId)
        ->and((int) $second->json('data.content.targets.0.account_id'))->toBe($secondAccount->id)
        ->and($second->json('data.content.targets.0.template_id'))->toBe('simedia-editorial-card');

    $refreshed = Content::query()->with(['targets', 'versions'])->findOrFail($contentId);
    expect($refreshed->targets->first()->rendered_media_urls)->toBe([])
        ->and($refreshed->versions->first()->cover_handle)->toBe('@bogor.info_');
});

test('regenerating a sentiment stance creates a fresh draft when the previous content was already published', function () {
    $user = User::factory()->create();
    $firstAccount = InstagramAccount::factory()->for($user)->create([
        'username' => 'narvianews',
        'status' => InstagramAccount::STATUS_CONNECTED,
    ]);
    $secondAccount = InstagramAccount::factory()->for($user)->create([
        'username' => 'bogor.info_',
        'status' => InstagramAccount::STATUS_CONNECTED,
    ]);

    $post = SentimentPost::create([
        'user_id' => $user->id,
        'keyword' => 'polda',
        'platform' => 'instagram',
        'short_code' => 'sc_regen_2',
        'handle' => '@tanahbumbuinfo',
        'caption' => 'Berita yang sudah pernah terbit.',
        'image_urls' => ['https://example.test/cover.jpg'],
        'type' => 'Image',
        'slide_count' => 3,
        'sentiment' => 'positive',
        'sentiment_reason' => 'Neutral news report.',
        'sentiment_at' => now(),
        'synced_at' => now(),
    ]);

    $first = $this->actingAs($user)
        ->postJson("/api/v1/sentiment-posts/{$post->id}/contents", [
            'stance' => 'pro',
            'account_id' => $firstAccount->id,
            'slides' => 3,
        ])
        ->assertCreated();

    $publishedId = (int) $first->json('data.content.id');
    Content::query()->whereKey($publishedId)->update(['status' => ContentStatus::Published->value]);

    $second = $this->actingAs($user)
        ->postJson("/api/v1/sentiment-posts/{$post->id}/contents", [
            'stance' => 'pro',
            'account_id' => $secondAccount->id,
            'slides' => 3,
        ])
        ->assertOk();

    expect((int) $second->json('data.content.id'))->not->toBe($publishedId)
        ->and((int) $second->json('data.content.targets.0.account_id'))->toBe($secondAccount->id);

    $original = Content::query()->with('targets')->findOrFail($publishedId);
    expect((int) $original->targets->first()->instagram_account_id)->toBe($firstAccount->id);
});
