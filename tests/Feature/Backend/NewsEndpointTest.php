<?php

use App\Enums\NewsScope;
use App\Models\NewsItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

test('the news endpoint returns one edition newest first', function () {
    $user = User::factory()->create();

    NewsItem::factory()->create(['title' => 'Older', 'published_at' => now()->subDays(2)]);
    NewsItem::factory()->create(['title' => 'Newer', 'published_at' => now()]);
    NewsItem::factory()->local('loc-jakarta')->create(['title' => 'Jakarta only']);

    $this->actingAs($user)
        ->getJson('/api/v1/news?scope=national')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.title', 'Newer')
        ->assertJsonPath('data.1.title', 'Older');
});

test('the news endpoint filters by location', function () {
    $user = User::factory()->create();

    NewsItem::factory()->local('loc-jakarta')->create(['title' => 'Jakarta']);

    $this->actingAs($user)
        ->getJson('/api/v1/news?scope=local&location_id=loc-jakarta')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.title', 'Jakarta');
});

test('the news endpoint rejects a limit outside its range', function () {
    $user = User::factory()->create();
    NewsItem::factory()->count(60)->create();

    // Rejected rather than silently clamped: a caller asking for 500 should learn it did not get it.
    $this->actingAs($user)->getJson('/api/v1/news?limit=500')->assertStatus(422);
    $this->actingAs($user)->getJson('/api/v1/news?limit=-1')->assertStatus(422);

    $this->actingAs($user)->getJson('/api/v1/news?limit=50')
        ->assertOk()
        ->assertJsonCount(50, 'data');
});

test('the news endpoint needs a signed in user', function () {
    $this->getJson('/api/v1/news')->assertUnauthorized();
});

test('the create page receives the news rows as props', function () {
    $user = User::factory()->create();

    NewsItem::factory()->create([
        'title' => 'Harbour market at first light',
        'source' => 'Kompas',
        'url' => 'https://regional.kompas.com/read/2026/10/25/harbour',
        'scope' => NewsScope::National,
    ]);

    $this->actingAs($user)->get('/simedia/content/create')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('create')
            ->has('news', 1)
            ->where('news.0.title', 'Harbour market at first light')
            ->where('news.0.source', 'Kompas')
            ->where('news.0.imageUrl', null)
        );
});
