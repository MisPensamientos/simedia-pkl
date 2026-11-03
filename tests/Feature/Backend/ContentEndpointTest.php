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

test('the content page receives contents, publications and accounts', function () {
    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create();
    $content = Content::factory()->for($user)->create(['draft_ready_at' => now()]);
    ContentTarget::factory()->create([
        'content_id' => $content->id,
        'instagram_account_id' => $account->id,
    ]);
    Schedule::create([
        'user_id' => $user->id,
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

test('a published content cannot be deleted', function () {
    $user = User::factory()->create();
    $content = Content::factory()->for($user)->create(['status' => ContentStatus::Published]);

    $this->actingAs($user)
        ->deleteJson("/api/v1/contents/{$content->id}")
        ->assertStatus(409);
});
