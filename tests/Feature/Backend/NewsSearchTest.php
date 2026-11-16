<?php

use App\Models\Content;
use App\Models\InstagramAccount;
use App\Models\NewsItem;
use App\Models\User;
use App\Services\News\NewsKeywordSearcher;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('a keyword article search stores the results as reference rows', function () {
    $user = User::factory()->create();
    $this->mock(NewsKeywordSearcher::class, fn ($mock) => $mock->shouldReceive('search')
        ->once()
        ->with('kalteng')
        ->andReturn([
            'items' => [[
                'title' => 'Banjir merendam Kalteng',
                'source' => 'Kompas',
                'url' => 'https://www.kompas.com/read/2026/11/16/banjir-kalteng',
                'publishedAt' => now()->subHour()->toIso8601String(),
                'summary' => 'Ratusan rumah terdampak.',
                'imageUrl' => 'https://cdn.test/banjir.jpg',
            ]],
            'warnings' => [],
        ]));

    $this->actingAs($user)->postJson('/api/v1/news/search', ['keyword' => 'kalteng'])
        ->assertOk()
        ->assertJsonPath('data.0.title', 'Banjir merendam Kalteng')
        ->assertJsonPath('data.0.source', 'Kompas');

    expect(NewsItem::where('url', 'https://www.kompas.com/read/2026/11/16/banjir-kalteng')->exists())->toBeTrue();
});

test('a keyword shorter than two characters is rejected', function () {
    $this->actingAs(User::factory()->create())
        ->postJson('/api/v1/news/search', ['keyword' => 'a'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('keyword');
});

test('a guest cannot search articles', function () {
    $this->postJson('/api/v1/news/search', ['keyword' => 'kalteng'])->assertUnauthorized();
});

test('the dialog can find articles when the feed cache has none', function () {
    $dialog = file_get_contents(resource_path('js/components/simedia/sentiment/SentimentDetailDialog.tsx'));

    expect($dialog)->toContain('Find articles')
        ->and($dialog)->toContain('/api/v1/news/search')
        ->and($dialog)->toContain('Refresh references');
});

test('the sentiment page shows references before a post is opened', function () {
    $page = file_get_contents(resource_path('js/pages/sentiment.tsx'));
    $panel = file_get_contents(resource_path('js/components/simedia/sentiment/SentimentNewsReferences.tsx'));

    expect($page)->toContain('SentimentNewsReferences')
        ->and($page)->toContain('findNews')
        ->and($panel)->toContain('Reference articles')
        ->and($panel)->toContain('article.imageUrl')
        ->and($panel)->toContain('object-cover')
        ->and($page)->toContain('/api/v1/news/search');
});

test('an article can seed a content draft for a stance', function () {
    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create();
    $article = NewsItem::factory()->create([
        'title' => 'Banjir merendam Kalteng',
        'summary' => 'Ratusan rumah terdampak.',
        'source' => 'Kompas',
        'url' => 'https://www.kompas.com/read/2026/11/16/banjir-kalteng',
        'image_url' => 'https://cdn.test/banjir.jpg',
    ]);

    $this->actingAs($user)->postJson("/api/v1/news/{$article->id}/contents", [
        'stance' => 'contra',
        'account_id' => $account->id,
    ])->assertCreated()
        ->assertJsonPath('data.title', 'Banjir merendam Kalteng');

    expect(Content::firstOrFail()->news_url)->toBe($article->url);
});

test('another operator account cannot seed article content', function () {
    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for(User::factory())->create();
    $article = NewsItem::factory()->create();

    $this->actingAs($user)->postJson("/api/v1/news/{$article->id}/contents", [
        'stance' => 'pro',
        'account_id' => $account->id,
    ])->assertUnprocessable()->assertJsonValidationErrors('account_id');
});

test('the article row offers content generation and the dialog uses the shared pipeline', function () {
    $panel = file_get_contents(resource_path('js/components/simedia/sentiment/SentimentNewsReferences.tsx'));
    $dialog = file_get_contents(resource_path('js/components/simedia/sentiment/NewsArticleContentDialog.tsx'));

    expect($panel)->toContain('onGenerate')
        ->and($panel)->toContain('Generate')
        ->and($dialog)->toContain('/contents`')
        ->and($dialog)->toContain('generateContent')
        ->and($dialog)->toContain('articleStanceInstructions')
        ->and($dialog)->toContain('openCreate');
});
