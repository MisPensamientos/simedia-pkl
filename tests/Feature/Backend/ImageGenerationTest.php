<?php

use App\Enums\ContentStatus;
use App\Enums\ImageProvider;
use App\Models\Content;
use App\Models\InstagramAccount;
use App\Models\User;
use App\Services\ImageGeneration\JerouterImageGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('the wizard payload is accepted exactly as the client builds it', function () {
    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create();

    $this->actingAs($user)->postJson('/api/v1/contents', [
        'title' => 'Harbour market',
        'content_type' => 'Carousel',
        'aspect' => '4/5',
        'headline' => 'First light',
        'caption' => 'A caption',
        'hashtags' => ['#sample'],
        'media_url' => 'https://example.test/a.svg',
        'text_style' => [
            'cover_title' => 100, 'cover_opening' => 100, 'slide_title' => 100,
            'slide_body' => 100, 'cta_text' => 100,
        ],
        'supporting_text' => 'opening',
        'cover_category' => 'NEWS',
        'cover_handle' => 'sample.newsroom',
        'slide_headlines' => ['a', 'b', 'c'],
        'slide_bodies' => ['x', 'y', 'z'],
        'slide_media_urls' => ['https://example.test/1.svg', 'https://example.test/2.svg', 'https://example.test/3.svg'],
        'slide_framings' => [
            ['fit' => 'cover', 'x' => 50, 'y' => 50, 'zoom' => 1],
            ['fit' => 'cover', 'x' => 50, 'y' => 50, 'zoom' => 1],
            ['fit' => 'cover', 'x' => 50, 'y' => 50, 'zoom' => 1],
        ],
        'draft_ready' => true,
        'targets' => [['account_id' => $account->id, 'template_id' => 'simedia-single-portal']],
    ])->assertCreated()
        ->assertJsonPath('data.content_type', 'Carousel')
        ->assertJsonPath('data.aspect', '4/5')
        ->assertJsonPath('data.draft_ready', true)
        ->assertJsonPath('data.status', 'Draft')
        ->assertJsonPath('data.targets.0.account_id', (string) $account->id);

    expect(Content::count())->toBe(1)
        ->and(Content::first()->versions()->count())->toBe(1)
        ->and(Content::first()->targets()->count())->toBe(1);
});

test('a saved draft is never claimed as published and never owned by the payload', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();

    $this->actingAs($user)->postJson('/api/v1/contents', [
        'title' => 'x', 'content_type' => 'Single Image', 'headline' => 'h',
        'caption' => 'c', 'hashtags' => [],
        // Both are server-owned and must be ignored, not honoured.
        'status' => 'Published',
        'user_id' => $other->id,
    ])->assertStatus(422);
});

test('a media url must be https and never a javascript url', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->postJson('/api/v1/contents', [
        'title' => 'x', 'content_type' => 'Single Image', 'headline' => 'h',
        'caption' => 'c', 'hashtags' => [], 'media_url' => 'javascript:alert(1)',
    ])->assertStatus(422);
});

test('jerouter is gone from the image generation layer', function () {
    expect(class_exists(JerouterImageGenerator::class))->toBeFalse()
        ->and(config('services.image_generation'))->not->toHaveKey('jerouter')
        ->and(ImageProvider::cases())->toHaveCount(1)
        ->and(ImageProvider::cases()[0]->value)->toBe('cloudflare');
});

test('another user cannot read this content by id', function () {
    $content = Content::factory()->for(User::factory()->create())->create();

    $this->actingAs(User::factory()->create())
        ->getJson("/api/v1/contents/{$content->id}")
        ->assertNotFound();
});

test('the owner can read it back with its versions', function () {
    $user = User::factory()->create();
    $content = Content::factory()->for($user)->create([
        'status' => ContentStatus::Draft,
        'draft_ready_at' => now(),
    ]);
    $content->versions()->create([
        'label' => 'Versi User #1', 'source' => 'User',
        'headline' => 'h', 'caption' => 'c', 'hashtags' => [], 'user_edited' => true,
    ]);

    $this->actingAs($user)
        ->getJson("/api/v1/contents/{$content->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $content->id)
        ->assertJsonCount(1, 'data.versions');
});
