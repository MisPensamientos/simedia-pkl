<?php

use App\Enums\PublicationState;
use App\Models\Content;
use App\Models\InstagramAccount;
use App\Models\PostMetric;
use App\Models\Schedule;
use App\Models\User;
use Database\Seeders\DemoMetricsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

test('analytics sends the collections and one metric row per published content', function () {
    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create();
    $content = Content::factory()->for($user)->create(['draft_ready_at' => now()]);
    $day = now('Asia/Makassar')->subDays(3)->toDateString();
    PostMetric::factory()->create([
        'user_id' => $user->id,
        'content_id' => $content->id,
        'instagram_account_id' => $account->id,
        'date' => $day,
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
            ->has('series.all', 90)
            ->where('series.all.86.date', $day)
            ->where('series.all.86.likes', 12)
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

test('the demo metrics seeder keeps the owner when run outside the seed command', function () {
    $user = User::factory()->create(['email' => 'demo@simedia.test']);
    $account = InstagramAccount::factory()->for($user)->create();
    $content = Content::factory()->for($user)->create(['draft_ready_at' => now()]);
    $publishedAt = now('Asia/Makassar')->subDays(9)->startOfDay();
    Schedule::factory()->for($user)->create([
        'content_id' => $content->id,
        'instagram_account_id' => $account->id,
        'state' => PublicationState::Published,
        'published_at' => $publishedAt,
    ]);

    // Called directly, not through `$this->seed()`: the seed command wraps everything in
    // `Model::unguarded()`, which hides the fact that `user_id` is not fillable.
    (new DemoMetricsSeeder)->run();

    $rows = PostMetric::query()->where('content_id', $content->id)->orderBy('date')->get();

    // One row per day since the post went out, never one before it: nine days back plus today.
    expect($rows)->toHaveCount(10)
        ->and($rows->where('user_id', $user->id))->toHaveCount(10)
        ->and($rows->first()->date->toDateString())->toBe($publishedAt->toDateString());
});

test('the analytics series keeps every day of the ninety day window', function () {
    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create();
    $content = Content::factory()->for($user)->create(['draft_ready_at' => now()]);
    $day = now('Asia/Makassar')->subDays(3)->toDateString();

    PostMetric::factory()->create([
        'user_id' => $user->id,
        'content_id' => $content->id,
        'instagram_account_id' => $account->id,
        'date' => $day,
        'likes' => 12,
        'comments' => 3,
        'views' => 400,
    ]);

    $this->actingAs($user)->get('/simedia/analytics')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('series.all', 90)
            ->has("series.{$account->id}", 90)
            // Four days back: the metric sits at index 86; the empty last day still exists and is zero.
            ->where('series.all.86.date', $day)
            ->where('series.all.86.likes', 12)
            ->where('series.all.89.likes', 0)
            ->where('series.all.0.date', now('Asia/Makassar')->subDays(89)->toDateString())
            ->where('lastDay', now('Asia/Makassar')->toDateString())
        );
});

test('metrics older than the window are not sent', function () {
    $user = User::factory()->create();
    $content = Content::factory()->for($user)->create(['draft_ready_at' => now()]);

    PostMetric::factory()->create([
        'user_id' => $user->id,
        'content_id' => $content->id,
        'date' => now('Asia/Makassar')->subDays(200)->toDateString(),
        'likes' => 999,
    ]);

    $this->actingAs($user)->get('/simedia/analytics')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('series.all', 90)
            ->where('series.all', fn ($rows) => collect($rows)->sum('likes') === 0)
        );
});

test('a publication carries when it actually went out, not when it was scheduled', function () {
    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create();
    $content = Content::factory()->for($user)->create(['draft_ready_at' => now()]);
    $scheduledFor = now()->subDays(20);
    $wentOut = now()->subDay();

    Schedule::factory()->for($user)->create([
        'content_id' => $content->id,
        'instagram_account_id' => $account->id,
        'state' => PublicationState::Published,
        'published_at' => $wentOut,
        'created_at' => $scheduledFor,
        'updated_at' => $wentOut,
    ]);

    $this->actingAs($user)->get('/simedia/analytics')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            // A post scheduled three weeks early belongs on the day it went out, not the day the
            // attempt row was created.
            ->where('publications.0.published_at', $wentOut->toIso8601String())
        );
});

test('a schedule that never went out is not a published post', function () {
    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create();
    $content = Content::factory()->for($user)->create(['draft_ready_at' => now()]);

    Schedule::factory()->for($user)->create([
        'content_id' => $content->id,
        'instagram_account_id' => $account->id,
        'state' => PublicationState::Pending,
        'scheduled_at' => now()->addWeek(),
    ]);

    $this->actingAs($user)->get('/simedia/analytics')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            // The page filters by state before it filters by date; a pending schedule must never
            // reach the "Published posts" grid, most of all under All time.
            ->has('publications', 1)
            ->where('publications.0.state', 'PENDING')
        );
});
