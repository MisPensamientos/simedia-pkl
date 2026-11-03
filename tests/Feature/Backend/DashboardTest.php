<?php

use App\Enums\PublicationState;
use App\Models\Content;
use App\Models\InstagramAccount;
use App\Models\Schedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

test('the dashboard receives the same collections the content page builds from', function () {
    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create();
    $content = Content::factory()->for($user)->create(['draft_ready_at' => now()]);
    Schedule::create([
        'user_id' => $user->id,
        'content_id' => $content->id,
        'instagram_account_id' => $account->id,
        'state' => PublicationState::Published,
        'mode' => 'now',
    ]);

    $this->actingAs($user)->get('/simedia/home')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->has('contents', 1)
            ->has('publications', 1)
            ->has('accounts', 1)
            ->has('accountRows', 1)
        );
});

test('the dashboard never counts another users rows', function () {
    $theirs = User::factory()->create();
    InstagramAccount::factory()->for($theirs)->create();
    Content::factory()->for($theirs)->create(['draft_ready_at' => now()]);

    $this->actingAs(User::factory()->create())->get('/simedia/home')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('contents', 0)
            ->has('accounts', 0)
            ->has('accountRows', 0)
        );
});
