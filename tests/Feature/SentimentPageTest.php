<?php

use App\Enums\Sentiment;
use App\Models\InstagramAccount;
use App\Models\NewsItem;
use App\Models\SentimentPost;
use App\Models\User;
use App\Services\Sentiment\NewsSentimentClassifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

test('the page lists only the caller keywords and posts', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    SentimentPost::factory()->for($user)->create(['keyword' => 'kalteng']);
    SentimentPost::factory()->for($other)->create(['keyword' => 'rahasia']);
    InstagramAccount::factory()->for($user)->create(['status' => 'connected']);
    InstagramAccount::factory()->for($other)->create(['status' => 'connected']);

    $this->actingAs($user)->get('/simedia/sentiment')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('sentiment')
            ->where('keywords', ['kalteng'])
            ->where('selectedKeyword', 'kalteng')
            ->has('posts', 1)
            ->has('accounts', 1));
});

test('the page honors a keyword in the query string', function () {
    $user = User::factory()->create();
    SentimentPost::factory()->for($user)->create(['keyword' => 'kalteng']);
    SentimentPost::factory()->for($user)->create(['keyword' => 'banjir']);

    $this->actingAs($user)->get('/simedia/sentiment?keyword=banjir')
        ->assertInertia(fn (Assert $page) => $page
            ->where('selectedKeyword', 'banjir')
            ->has('posts', 1)
            ->where('posts.0.keyword', 'banjir'));
});

test('a first visit sends an empty board', function () {
    $this->actingAs(User::factory()->create())->get('/simedia/sentiment')
        ->assertInertia(fn (Assert $page) => $page
            ->has('keywords', 0)
            ->where('selectedKeyword', null)
            ->has('posts', 0));
});

test('a guest is sent to the login page', function () {
    $this->get('/simedia/sentiment')->assertRedirect('/login');
});

test('the sidebar carries the sentiment destination with a phosphor icon', function () {
    $config = file_get_contents(resource_path('js/configs/navConfig.ts'));

    expect($config)->toContain("label: 'Sentiment'")
        ->and($config)->toContain('/simedia/sentiment')
        ->and($config)->toContain('PulseIcon');
});

test('the page sends the English copy the auditor checks', function () {
    $page = file_get_contents(resource_path('js/pages/sentiment.tsx'));

    expect($page)->toContain('Sentiment')
        ->and($page)->toContain('Search')
        ->and($page)->not->toContain('Sentimen ');
});

test('the page sends only the ten ranked posts and hides unranked drafts', function () {
    $user = User::factory()->create();
    SentimentPost::factory()->for($user)->count(12)->sequence(
        fn ($sequence) => ['rank' => $sequence->index + 1]
    )->create(['keyword' => 'kalteng']);
    SentimentPost::factory()->for($user)->create(['keyword' => 'lama', 'rank' => null]);

    $this->actingAs($user)->get('/simedia/sentiment?keyword=kalteng')
        ->assertInertia(fn (Assert $page) => $page
            ->has('posts', 10)
            ->has('posts.0')
            ->has('posts.9'));
});

test('the page sends recent articles whose title or summary mentions the keyword', function () {
    $this->mock(NewsSentimentClassifier::class, fn ($mock) => $mock->shouldReceive('classify')
        ->andReturn([1 => ['sentiment' => Sentiment::Negative, 'reason' => 'Reports damage.']]));
    $user = User::factory()->create();
    NewsItem::factory()->create([
        'title' => 'Banjir di Kalteng',
        'summary' => 'Warga Kalteng terdampak.',
        'published_at' => now()->subDay(),
    ]);
    NewsItem::factory()->create([
        'title' => 'Kalteng lama',
        'summary' => '',
        'published_at' => now()->subDays(31),
    ]);

    $this->actingAs($user)->get('/simedia/sentiment?keyword=kalteng')
        ->assertInertia(fn (Assert $page) => $page
            ->has('news', 1)
            ->where('news.0.title', 'Banjir di Kalteng')
            ->where('news.0.sentiment', 'negative'));
});
