<?php

use App\Models\Content;
use App\Models\InstagramAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function slideTemplatePayload(int $accountId, array $enabled = [true, false, true]): array
{
    return [
        'title' => 'Carousel with template toggles',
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
        'slide_template_enabled' => $enabled,
        'targets' => [[
            'account_id' => $accountId,
            'template_id' => 'simedia-single-portal',
            'media_urls' => [
                'https://example.test/1.jpg',
                'https://example.test/2.jpg',
                'https://example.test/3.jpg',
            ],
        ]],
        'draft_ready' => false,
    ];
}

test('a create save persists the per-slide template flags', function () {
    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create();

    $this->actingAs($user)
        ->postJson('/api/v1/contents', slideTemplatePayload($account->id))
        ->assertCreated()
        ->assertJsonPath('data.versions.0.slide_template_enabled', [true, false, true]);

    expect(Content::firstOrFail()->versions()->firstOrFail()->slide_template_enabled)
        ->toBe([true, false, true]);
});

test('an edit save updates the per-slide template flags', function () {
    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create();

    $contentId = $this->actingAs($user)
        ->postJson('/api/v1/contents', slideTemplatePayload($account->id))
        ->assertCreated()
        ->json('data.id');

    $this->actingAs($user)
        ->patchJson("/api/v1/contents/{$contentId}", slideTemplatePayload($account->id, [false, true, true]))
        ->assertOk();

    expect(Content::findOrFail($contentId)->versions()->latest('id')->firstOrFail()->slide_template_enabled)
        ->toBe([false, true, true]);
});

test('non-boolean template flags are rejected', function () {
    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create();
    $payload = slideTemplatePayload($account->id);
    $payload['slide_template_enabled'] = [true, 'yes', 'no'];

    $this->actingAs($user)
        ->postJson('/api/v1/contents', $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['slide_template_enabled.1', 'slide_template_enabled.2']);
});

test('an old version without the field stays valid and reads as null', function () {
    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create();
    $payload = slideTemplatePayload($account->id);
    unset($payload['slide_template_enabled']);

    $this->actingAs($user)
        ->postJson('/api/v1/contents', $payload)
        ->assertCreated();

    expect(Content::firstOrFail()->versions()->firstOrFail()->slide_template_enabled)->toBeNull();
});
