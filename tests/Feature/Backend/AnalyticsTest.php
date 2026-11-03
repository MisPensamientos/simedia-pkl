<?php

use App\Models\Content;
use App\Models\InstagramAccount;
use App\Models\PostMetric;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

test('analytics sends the collections and one metric row per published content', function () {
    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create();
    $content = Content::factory()->for($user)->create(['draft_ready_at' => now()]);
    PostMetric::factory()->create([
        'user_id' => $user->id,
        'content_id' => $content->id,
        'instagram_account_id' => $account->id,
        'date' => '2026-11-01',
        'likes' => 12,
        'comments' => 3,
        'views' => 400,
    ]);

    $this->actingAs($user)->get('/simedia/analytics')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('analytics')
            ->has('contents')
            ->has('publications')
            ->has('accounts')
            ->has('accountRows')
            ->has('metrics', 1)
            ->where('metrics.0.content_id', $content->id)
            ->where('metrics.0.likes', 12)
            ->has('series.all', 1)
            ->where('series.all.0.date', '2026-11-01')
            ->where('series.all.0.likes', 12)
            ->has('lastDay')
        );
});

test('analytics never leaks another users metrics', function () {
    $other = User::factory()->create();
    PostMetric::factory()->create(['user_id' => $other->id, 'likes' => 999_999]);

    $this->actingAs(User::factory()->create())->get('/simedia/analytics')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('metrics', 0)
            ->has('contents', 0)
        );
});
