<?php

use App\Models\Content;
use App\Models\ContentVersion;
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

test('a failed readiness check leaves no content row behind', function () {
    $user = User::factory()->create();

    // A Single Image without media cannot be marked ready. The check now runs inside the
    // transaction, so a 422 must not leave the draft half-saved for the client to retry.
    $this->actingAs($user)
        ->postJson('/api/v1/contents', [
            'title' => 'No media',
            'content_type' => 'Single Image',
            'headline' => 'No media',
            'caption' => 'Caption',
            'hashtags' => [],
            'draft_ready' => true,
        ])
        ->assertStatus(422);

    expect(Content::count())->toBe(0)
        ->and(ContentVersion::count())->toBe(0);
});

test('a failed readiness check on update keeps the old version selected', function () {
    $user = User::factory()->create();
    $content = Content::factory()->for($user)->create([
        'title' => 'Saved',
        'content_type' => 'Single Image',
        'media_url' => 'https://example.test/cover.jpg',
    ]);
    $version = $content->versions()->create([
        'label' => 'Versi User #1', 'source' => 'User',
        'headline' => 'h', 'caption' => 'c', 'hashtags' => [], 'user_edited' => true,
    ]);
    $content->forceFill(['selected_version_id' => $version->id])->save();

    $this->actingAs($user)
        ->patchJson("/api/v1/contents/{$content->id}", [
            'title' => 'Broken edit',
            'content_type' => 'Single Image',
            'headline' => 'h2',
            'caption' => 'c2',
            'hashtags' => [],
            'media_url' => null,
            'draft_ready' => true,
        ])
        ->assertStatus(422);

    $content->refresh();

    expect($content->title)->toBe('Saved')
        ->and($content->versions()->count())->toBe(1)
        ->and($content->selected_version_id)->toBe($version->id);
});

test('a two slide carousel can be saved as ready', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson('/api/v1/contents', [
            'title' => 'Short carousel',
            'content_type' => 'Carousel',
            'headline' => 'Cover',
            'caption' => 'Caption',
            'hashtags' => [],
            'slide_headlines' => ['', ''],
            'slide_bodies' => ['', 'Follow us'],
            'slide_media_urls' => ['https://example.test/1.jpg', 'https://example.test/2.jpg'],
            'draft_ready' => true,
        ])
        ->assertCreated()
        ->assertJsonPath('data.draft_ready', true);
});

test('a one slide carousel is still refused', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson('/api/v1/contents', [
            'title' => 'Too short',
            'content_type' => 'Carousel',
            'headline' => 'Cover',
            'caption' => 'Caption',
            'hashtags' => [],
            'slide_bodies' => [''],
            'slide_media_urls' => ['https://example.test/1.jpg'],
            'draft_ready' => false,
        ])
        ->assertStatus(422);
});

test('a text size of one percent is accepted', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson('/api/v1/contents', [
            'title' => 'Small text',
            'content_type' => 'Single Image',
            'headline' => 'Cover',
            'caption' => 'Caption',
            'hashtags' => [],
            'text_style' => ['cover_title' => 1, 'cover_opening' => 100],
        ])
        ->assertCreated()
        ->assertJsonPath('data.text_style.cover_title', 1);
});

test('a text size up to two hundred is accepted and two hundred one is refused', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson('/api/v1/contents', [
            'title' => 'Large text',
            'content_type' => 'Single Image',
            'headline' => 'Cover',
            'caption' => 'Caption',
            'hashtags' => [],
            'text_style' => ['cover_title' => 200],
        ])
        ->assertCreated()
        ->assertJsonPath('data.text_style.cover_title', 200);

    $this->actingAs($user)
        ->postJson('/api/v1/contents', [
            'title' => 'Huge text',
            'content_type' => 'Single Image',
            'headline' => 'Cover',
            'caption' => 'Caption',
            'hashtags' => [],
            'text_style' => ['cover_title' => 201],
        ])
        ->assertStatus(422);
});
