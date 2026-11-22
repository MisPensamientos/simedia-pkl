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

test('the sentiment page shows the scraped post grid without article search', function () {
    $page = file_get_contents(resource_path('js/pages/sentiment.tsx'));
    $card = file_get_contents(resource_path('js/components/simedia/sentiment/SentimentReferenceCard.tsx'));

    expect($page)->toContain('SentimentReferenceCard')
        ->and($page)->toContain("kind: 'post'")
        ->and($page)->not->toContain("kind: 'article'")
        ->and($page)->not->toContain('Find articles')
        ->and($page)->not->toContain('/api/v1/news/search')
        ->and($card)->toContain('reference.kind')
        ->and($card)->toContain('platform')
        ->and($card)->toContain('object-cover');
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

test('the post dialog discovers content generation through the shared pipeline', function () {
    $page = file_get_contents(resource_path('js/pages/sentiment.tsx'));
    $dialog = file_get_contents(resource_path('js/components/simedia/sentiment/SentimentDetailDialog.tsx'));
    $loader = file_get_contents(resource_path('js/components/simedia/sentiment/GenerationDialog.tsx'));

    expect($page)->not->toContain('setArticleForContent')
        ->and($page)->toContain('SentimentDetailDialog')
        ->and($page)->toContain('GenerationDialog')
        ->and($dialog)->toContain('onGenerate')
        ->and($loader)->toContain('/contents`')
        ->and($loader)->toContain('generateContent')
        ->and($loader)->toContain('stanceInstructions')
        ->and($loader)->toContain('openCreate');
});

test('article cards stay clean and the article detail stays one column', function () {
    $card = file_get_contents(resource_path('js/components/simedia/sentiment/SentimentReferenceCard.tsx'));
    $dialog = file_get_contents(resource_path('js/components/simedia/sentiment/NewsArticleContentDialog.tsx'));

    expect($card)->toContain("aria-label='Reels video'")
        ->and($card)->toContain('Article')
        ->and($card)->not->toContain('articleStatus')
        ->and($card)->not->toContain('SENTIMENT_LABEL')
        ->and($dialog)->toContain('sm:max-w-2xl')
        ->and($dialog)->toContain('sentimentReason')
        ->and($dialog)->not->toContain('lg:grid-cols');
});

test('long post captions use a pager while short ones stay whole', function () {
    $pager = file_get_contents(resource_path('js/components/simedia/sentiment/PostCaption.tsx'));
    $dialog = file_get_contents(resource_path('js/components/simedia/sentiment/SentimentDetailDialog.tsx'));

    expect($pager)->toContain('Read more')
        ->and($pager)->toContain('Show less')
        ->and($pager)->toContain('overflow-y-auto')
        ->and($pager)->toContain('aria-expanded')
        ->and($pager)->toContain('h-36')
        ->and($dialog)->toContain('PostCaption');
});

test('the post detail is a flip card with a full preview and interactive back', function () {
    $post = file_get_contents(resource_path('js/components/simedia/sentiment/SentimentDetailDialog.tsx'));

    expect($post)->toContain('CardFlip')
        ->and($post)->toContain('detailCardSize(cardAspect)')
        ->and($post)->toContain('SlideTrack')
        ->and($post)->toContain('PostCaption')
        ->and($post)->toContain('Custom prompt')
        ->and($post)->not->toContain('sm:max-w-4xl');
});

test('an article can seed a carousel with the requested slide count', function () {
    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create();
    $article = NewsItem::factory()->create();

    $this->actingAs($user)->postJson("/api/v1/news/{$article->id}/contents", [
        'stance' => 'pro',
        'account_id' => $account->id,
        'slides' => 4,
    ])->assertCreated();

    $content = Content::firstOrFail();

    expect($content->content_type->value)->toBe('Carousel')
        ->and($content->versions()->first()->slide_bodies)->toHaveCount(4);
});

test('both detail dialogs offer slides and show the create progress view', function () {
    $post = file_get_contents(resource_path('js/components/simedia/sentiment/SentimentDetailDialog.tsx'));
    $article = file_get_contents(resource_path('js/components/simedia/sentiment/NewsArticleContentDialog.tsx'));
    $loader = file_get_contents(resource_path('js/components/simedia/sentiment/GenerationDialog.tsx'));
    $pipeline = file_get_contents(resource_path('js/lib/content-generation.ts'));

    expect($post)->toContain('sentiment-slides')
        ->and($article)->toContain('article-slides')
        ->and($loader)->toContain('AiProcessView')
        ->and($loader)->toContain('DialogContent')
        ->and($loader)->toContain('w-[770px]!')
        ->and($loader)->toContain('activeStage')
        ->and($loader)->toContain('onDone={openDraft}')
        ->and($loader)->toContain('simedia:open-at')
        ->and($pipeline)->toContain('stance');
});
