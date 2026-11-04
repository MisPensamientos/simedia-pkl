<?php

use App\Models\InstagramAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * The seed draft the AI flow saves before it asks the model to write.
 *
 * Its slide arrays are placeholders — the model rewrites them — so every slot is an empty string.
 * That is the shape a real request carries, and it has to survive the request pipeline: Laravel's
 * `ConvertEmptyStringsToNull` turns those empty slots into nulls before validation runs, which made
 * every carousel seed fail with "The slide_headlines.0 field must be a string. (and 5 more errors)".
 */
function seedPayload(int $accountId): array
{
    return [
        'title' => 'Seed title',
        'content_type' => 'Carousel',
        'aspect' => '4/5',
        'headline' => 'Seed title',
        'caption' => 'Seed caption',
        'hashtags' => [],
        'media_url' => null,
        'news_source' => 'Antara',
        'news_url' => 'https://www.antaranews.com/berita/5001/a',
        'supporting_text' => 'Seed summary',
        'cover_handle' => null,
        'slide_headlines' => ['', '', ''],
        'slide_bodies' => ['', '', ''],
        'slide_media_urls' => ['', '', ''],
        'targets' => [['account_id' => $accountId, 'template_id' => null]],
        'draft_ready' => false,
    ];
}

test('a carousel seed with empty placeholder slides is accepted', function () {
    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create();

    $this->actingAs($user)
        ->postJson('/api/v1/contents', seedPayload($account->id))
        ->assertCreated()
        ->assertJsonPath('data.title', 'Seed title');
});

test('an empty slide slot is stored empty, not as null', function () {
    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create();

    $response = $this->actingAs($user)
        ->postJson('/api/v1/contents', seedPayload($account->id))
        ->assertCreated();

    $version = $response->json('data.versions.0');

    // Null and "" are the same statement to the model, but only "" keeps the array the shape the
    // rest of the app reads; null made the validator reject the whole seed.
    expect($version['slide_headlines'])->toBe(['', '', '']);
});

test('a single image seed without slide arrays is still accepted', function () {
    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create();

    $payload = [
        'title' => 'Single',
        'content_type' => 'Single Image',
        'headline' => 'Single',
        'caption' => 'Caption',
        'hashtags' => [],
        'slide_headlines' => [],
        'slide_bodies' => [],
        'targets' => [['account_id' => $account->id, 'template_id' => null]],
    ];

    $this->actingAs($user)->postJson('/api/v1/contents', $payload)->assertCreated();
});
