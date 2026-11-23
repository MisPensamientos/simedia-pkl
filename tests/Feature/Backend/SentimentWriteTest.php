<?php

use App\Enums\Sentiment;
use App\Models\SentimentPost;
use App\Models\User;
use App\Services\Instagram\ApifyInstagramClient;
use App\Services\Instagram\PostImageStore;
use App\Services\Sentiment\NewsGate;
use App\Services\Sentiment\SentimentClassifier;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('searching answers 201 with the stored count', function () {
    $user = User::factory()->create();
    $this->mock(ApifyInstagramClient::class, fn ($mock) => $mock->shouldReceive('searchPosts')->andReturn(fakeKeywordItems('kalteng', 2)));
    $this->mock(PostImageStore::class, fn ($mock) => $mock->shouldReceive('downloadMany')->andReturn([]));
    $this->mock(NewsGate::class, fn ($mock) => $mock->shouldReceive('keep')
        ->andReturnUsing(fn (array $posts): array => array_column($posts, 'short_code')));
    $this->mock(SentimentClassifier::class, fn ($mock) => $mock->shouldReceive('classify')->andReturn([
        'KW-0' => ['sentiment' => Sentiment::Positive, 'reason' => 'R'],
        'KW-1' => ['sentiment' => Sentiment::Negative, 'reason' => 'R'],
    ]));

    $this->actingAs($user)->postJson('/api/v1/sentiment-searches', ['keyword' => 'kalteng'])
        ->assertCreated()
        ->assertJsonPath('data.stored', 2);
});

test('a keyword shorter than two characters is rejected', function () {
    $this->actingAs(User::factory()->create())
        ->postJson('/api/v1/sentiment-searches', ['keyword' => 'a'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('keyword');
});

test('a keyword longer than sixty characters is rejected', function () {
    $this->actingAs(User::factory()->create())
        ->postJson('/api/v1/sentiment-searches', ['keyword' => str_repeat('a', 61)])
        ->assertUnprocessable();
});

test('a guest cannot search', function () {
    $this->postJson('/api/v1/sentiment-searches', ['keyword' => 'kalteng'])->assertUnauthorized();
});

test('a provider outage is a warning on a created answer, and stores nothing', function () {
    $user = User::factory()->create();
    $this->mock(ApifyInstagramClient::class, fn ($mock) => $mock->shouldReceive('searchPosts')->andThrow(new RuntimeException('Instagram scraping was refused (HTTP 503).')));

    $this->actingAs($user)->postJson('/api/v1/sentiment-searches', ['keyword' => 'kalteng'])
        ->assertCreated()
        ->assertJsonPath('data.stored', 0)
        ->assertJsonPath('data.warning', 'Instagram scraping was refused (HTTP 503).');

    expect(SentimentPost::count())->toBe(0);
});

test('clearing removes only the caller sentiment rows and keeps generated content', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $content = \App\Models\Content::factory()->for($user)->create();
    SentimentPost::factory()->for($user)->create(['contra_content_id' => $content->id]);
    SentimentPost::factory()->for($user)->create();
    SentimentPost::factory()->for($other)->create();

    $this->actingAs($user)->deleteJson('/api/v1/sentiment-posts')
        ->assertOk()
        ->assertJsonPath('data.deleted', 2);

    expect(SentimentPost::query()->where('user_id', $user->id)->count())->toBe(0)
        ->and(SentimentPost::query()->where('user_id', $other->id)->count())->toBe(1)
        ->and(\App\Models\Content::query()->whereKey($content->id)->exists())->toBeTrue();
});

test('a guest cannot clear sentiment history', function () {
    $this->deleteJson('/api/v1/sentiment-posts')->assertUnauthorized();
});
