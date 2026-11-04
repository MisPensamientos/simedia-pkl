<?php

use App\Enums\ContentStatus;
use App\Enums\VersionSource;
use App\Models\Content;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/** A draft with two versions: the one it was saved with, and an AI candidate. */
function twoVersionDraft(User $user): Content
{
    $content = Content::factory()->for($user)->create([
        'status' => ContentStatus::Draft,
        'draft_ready_at' => now(),
    ]);

    $userVersion = $content->versions()->create([
        'label' => 'Versi User #1',
        'source' => VersionSource::User,
        'headline' => 'Typed headline',
        'caption' => 'Typed caption',
        'hashtags' => [],
        'user_edited' => true,
    ]);

    $aiVersion = $content->versions()->create([
        'label' => 'Versi AI #1',
        'source' => VersionSource::Ai,
        'headline' => 'Written headline',
        'caption' => 'Written caption',
        'hashtags' => ['#ai'],
        'user_edited' => false,
    ]);

    $content->forceFill(['selected_version_id' => $userVersion->id])->save();

    return $content->refresh();
}

test('picking an ai version makes it the one the content shows', function () {
    $user = User::factory()->create();
    $content = twoVersionDraft($user);
    $aiVersion = $content->versions()->where('source', VersionSource::Ai)->firstOrFail();

    $this->actingAs($user)
        ->patchJson("/api/v1/contents/{$content->id}/selected-version", [
            'version_id' => $aiVersion->id,
        ])
        ->assertOk()
        ->assertJsonPath('data.selected_version_id', $aiVersion->id)
        ->assertJsonPath('data.versions.1.source', 'AI')
        ->assertJsonPath('data.versions.1.headline', 'Written headline');

    expect($content->refresh()->selected_version_id)->toBe($aiVersion->id);
});

test('a version from another content cannot be selected', function () {
    $user = User::factory()->create();
    $mine = twoVersionDraft($user);
    $theirs = twoVersionDraft($user);
    $foreign = $theirs->versions()->firstOrFail();

    $this->actingAs($user)
        ->patchJson("/api/v1/contents/{$mine->id}/selected-version", [
            'version_id' => $foreign->id,
        ])
        ->assertStatus(422);

    expect($mine->refresh()->selected_version_id)->not->toBe($foreign->id);
});

test('a published content keeps the version it was published with', function () {
    $user = User::factory()->create();
    $content = twoVersionDraft($user);
    $content->forceFill(['status' => ContentStatus::Published])->save();
    $aiVersion = $content->versions()->where('source', VersionSource::Ai)->firstOrFail();

    $this->actingAs($user)
        ->patchJson("/api/v1/contents/{$content->id}/selected-version", [
            'version_id' => $aiVersion->id,
        ])
        ->assertStatus(409);
});

test('another user cannot select a version on this content', function () {
    $content = twoVersionDraft(User::factory()->create());
    $version = $content->versions()->firstOrFail();

    $this->actingAs(User::factory()->create())
        ->patchJson("/api/v1/contents/{$content->id}/selected-version", [
            'version_id' => $version->id,
        ])
        ->assertNotFound();
});
