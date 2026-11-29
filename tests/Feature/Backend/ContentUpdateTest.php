<?php

use App\Enums\ContentStatus;
use App\Enums\VersionSource;
use App\Models\Content;
use App\Models\InstagramAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * The AI flow saves a seed draft before it asks the model to write; the wizard then edits that same
 * row. Saving has to update it, or every generated post leaves a second, invisible draft behind.
 */
function seedDraft(User $user): Content
{
    $content = Content::factory()->for($user)->create([
        'status' => ContentStatus::Draft,
        'title' => 'Seed title',
    ]);

    $aiVersion = $content->versions()->create([
        'label' => 'Versi AI #1',
        'source' => VersionSource::Ai,
        'headline' => 'Written headline',
        'caption' => 'Written caption',
        'hashtags' => ['#ai'],
        'user_edited' => false,
    ]);

    $content->forceFill(['selected_version_id' => $aiVersion->id])->save();

    return $content->refresh();
}

test('editing a generated draft saves into the same row and keeps the ai version', function () {
    $user = User::factory()->create();
    $content = seedDraft($user);

    $this->actingAs($user)
        ->patchJson("/api/v1/contents/{$content->id}", [
            'title' => 'Edited title',
            'content_type' => 'Single Image',
            'headline' => 'Edited headline',
            'caption' => 'Edited caption',
            'hashtags' => ['#edited'],
            'media_url' => 'https://example.test/cover.jpg',
            'draft_ready' => true,
        ])
        ->assertOk()
        ->assertJsonPath('data.title', 'Edited title')
        ->assertJsonPath('data.draft_ready', true);

    $content->refresh();

    // The operator's text becomes a new version of their own; the model's answer stays as history.
    expect(Content::count())->toBe(1)
        ->and($content->versions()->count())->toBe(2)
        ->and($content->selectedVersion->source)->toBe(VersionSource::User)
        ->and($content->selectedVersion->headline)->toBe('Edited headline')
        ->and($content->draft_ready_at)->not->toBeNull();
});

test('a draft that is not ready yet can still be edited without being claimed ready', function () {
    $user = User::factory()->create();
    $content = seedDraft($user);

    $this->actingAs($user)
        ->patchJson("/api/v1/contents/{$content->id}", [
            'title' => 'Still writing',
            'content_type' => 'Single Image',
            'headline' => 'h',
            'caption' => 'c',
            'hashtags' => [],
        ])
        ->assertOk()
        ->assertJsonPath('data.draft_ready', false);

    expect($content->refresh()->draft_ready_at)->toBeNull();
});

test('a published content cannot be edited', function () {
    $user = User::factory()->create();
    $content = seedDraft($user);
    $content->forceFill(['status' => ContentStatus::Published])->save();

    $this->actingAs($user)
        ->patchJson("/api/v1/contents/{$content->id}", [
            'title' => 'x', 'content_type' => 'Single Image', 'headline' => 'h',
            'caption' => 'c', 'hashtags' => [],
        ])
        ->assertStatus(409);
});

test('another user cannot edit this content', function () {
    $content = seedDraft(User::factory()->create());

    $this->actingAs(User::factory()->create())
        ->patchJson("/api/v1/contents/{$content->id}", [
            'title' => 'x', 'content_type' => 'Single Image', 'headline' => 'h',
            'caption' => 'c', 'hashtags' => [],
        ])
        ->assertNotFound();
});

test('an edit that does not mention the news source keeps it', function () {
    $user = User::factory()->create();
    $content = seedDraft($user);
    $content->forceFill([
        'news_source' => 'Antara',
        'news_url' => 'https://www.antaranews.com/berita/1/a',
    ])->save();

    // The wizard's PATCH may leave the provenance out; an absent key must not erase what a save
    // already recorded, or every edit loses the attribution the caption and the UI rely on.
    $this->actingAs($user)
        ->patchJson("/api/v1/contents/{$content->id}", [
            'title' => 'Edited', 'content_type' => 'Single Image', 'headline' => 'h',
            'caption' => 'c', 'hashtags' => [],
        ])
        ->assertOk();

    expect($content->refresh()->news_source)->toBe('Antara')
        ->and($content->news_url)->toBe('https://www.antaranews.com/berita/1/a');
});

test('an edit can clear the news source on purpose', function () {
    $user = User::factory()->create();
    $content = seedDraft($user);
    $content->forceFill([
        'news_source' => 'Antara',
        'news_url' => 'https://www.antaranews.com/berita/1/a',
    ])->save();

    $this->actingAs($user)
        ->patchJson("/api/v1/contents/{$content->id}", [
            'title' => 'Edited', 'content_type' => 'Single Image', 'headline' => 'h',
            'caption' => 'c', 'hashtags' => [],
            'news_source' => null, 'news_url' => null,
        ])
        ->assertOk();

    expect($content->refresh()->news_source)->toBeNull()
        ->and($content->news_url)->toBeNull();
});

test('saving a draft preserves the target rendered media when the payload omits it', function () {
    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create();
    $content = seedDraft($user);

    $content->targets()->create([
        'instagram_account_id' => $account->id,
        'template_id' => 'simedia-carousel-instadeck',
        'media_urls' => ['https://example.test/cover.jpg'],
        'rendered_media_urls' => ['https://example.test/rendered.png'],
        'rendered_fingerprint' => 'fingerprint',
        'rendered_video_url' => 'https://example.test/rendered.mp4',
        'rendered_video_fingerprint' => 'fingerprint',
    ]);

    $this->actingAs($user)
        ->patchJson("/api/v1/contents/{$content->id}", [
            'title' => 'Edited title',
            'content_type' => 'Single Image',
            'headline' => 'Edited headline',
            'caption' => 'Edited caption',
            'hashtags' => ['#edited'],
            'media_url' => 'https://example.test/cover.jpg',
            'targets' => [[
                'account_id' => $account->id,
                'template_id' => 'simedia-carousel-instadeck',
                'media_urls' => ['https://example.test/cover.jpg'],
            ]],
        ])
        ->assertOk();

    $target = $content->targets()->firstOrFail()->refresh();

    expect($target->rendered_media_urls)->toBe(['https://example.test/rendered.png'])
        ->and($target->rendered_fingerprint)->toBe('fingerprint')
        ->and($target->rendered_video_url)->toBe('https://example.test/rendered.mp4')
        ->and($target->rendered_video_fingerprint)->toBe('fingerprint');
});

test('show_category false is persisted on the content version and returned by the resource', function () {
    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create();
    $content = Content::factory()->for($user)->create();

    $response = $this->actingAs($user)
        ->patchJson("/api/v1/contents/{$content->id}", [
            'title' => 'No label draft',
            'content_type' => 'Single Image',
            'aspect' => '4/5',
            'headline' => 'Headline without category pill',
            'caption' => 'Caption body',
            'hashtags' => ['#news'],
            'cover_category' => 'BERITA',
            'show_category' => false,
            'media_url' => 'https://example.test/cover.jpg',
            'targets' => [[
                'account_id' => $account->id,
                'template_id' => 'simedia-carousel-instadeck',
                'media_urls' => ['https://example.test/cover.jpg'],
            ]],
        ])
        ->assertOk();

    $version = $content->refresh()->versions()->latest('id')->firstOrFail();

    expect($version->show_category)->toBeFalse()
        ->and($response->json('data.versions.0.show_category'))->toBeFalse();
});

test('slide_hidden_slots is persisted per slide on the content version', function () {
    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create();
    $content = Content::factory()->for($user)->create();

    $response = $this->actingAs($user)
        ->patchJson("/api/v1/contents/{$content->id}", [
            'title' => 'Hidden slots draft',
            'content_type' => 'Carousel',
            'aspect' => '4/5',
            'headline' => 'Cover headline',
            'caption' => 'Caption body',
            'hashtags' => ['#news'],
            'slide_hidden_slots' => [['handle'], ['headline', 'opening']],
            'media_url' => 'https://example.test/cover.jpg',
            'targets' => [[
                'account_id' => $account->id,
                'template_id' => 'simedia-carousel-instadeck',
                'media_urls' => ['https://example.test/cover.jpg', 'https://example.test/slide2.jpg'],
            ]],
        ])
        ->assertOk();

    $version = $content->refresh()->versions()->latest('id')->firstOrFail();

    expect($version->slide_hidden_slots)->toBe([['handle'], ['headline', 'opening']])
        ->and($response->json('data.versions.0.slide_hidden_slots'))->toBe([['handle'], ['headline', 'opening']]);
});
