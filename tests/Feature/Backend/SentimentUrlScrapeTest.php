<?php

use App\Enums\Sentiment;
use App\Models\Content;
use App\Models\InstagramAccount;
use App\Models\SentimentPost;
use App\Models\User;
use App\Services\Media\UrlSafetyGuard;
use App\Services\Sentiment\SentimentClassifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    app()->instance(UrlSafetyGuard::class, new UrlSafetyGuard(fn (string $host): array => ['93.184.216.34']));
});

function sentimentStoryHtml(): string
{
    return <<<'HTML'
        <html><head>
          <meta property="og:title" content="A city story">
          <meta property="og:description" content="A readable caption with #city.">
          <meta property="og:site_name" content="Example News">
          <meta property="og:image:width" content="1200">
          <meta property="og:image:height" content="630">
        </head><body><article><p>A story paragraph.</p></article></body></html>
        HTML;
}

test('sentiment URL ingest requires authentication', function () {
    $this->postJson('/api/v1/sentiment-posts', ['url' => 'https://example.test/story'])
        ->assertUnauthorized();
});

test('a private sentiment URL is rejected', function () {
    $this->actingAs(User::factory()->create())
        ->postJson('/api/v1/sentiment-posts', ['url' => 'http://127.0.0.1/post'])
        ->assertStatus(422);
});

test('a web URL is scraped, classified, and stored', function () {
    Http::fake([
        'https://example.test/story' => Http::response(sentimentStoryHtml(), 200, ['Content-Type' => 'text/html']),
    ]);

    $classifier = Mockery::mock(SentimentClassifier::class);
    $classifier->shouldReceive('classify')->once()->andReturn([
        substr(hash('sha256', 'https://example.test/story'), 0, 16) => [
            'sentiment' => Sentiment::Positive,
            'reason' => 'The story reports a positive development.',
        ],
    ]);
    app()->instance(SentimentClassifier::class, $classifier);

    $user = User::factory()->create();

    $response = $this->actingAs($user)
        ->postJson('/api/v1/sentiment-posts', ['url' => 'https://example.test/story'])
        ->assertCreated()
        ->assertJsonPath('data.platform', 'web')
        ->assertJsonPath('data.sentiment', 'positive')
        ->assertJsonPath('data.aspect', '16/9');

    expect(SentimentPost::query()->where('user_id', $user->id)->first()?->aspect)->toBe('16/9');
});

test('re-scraping the same URL refreshes facts without spending on a verdict again', function () {
    Http::fake([
        'https://example.test/story' => Http::response(sentimentStoryHtml(), 200, ['Content-Type' => 'text/html']),
    ]);

    $user = User::factory()->create();
    $content = Content::factory()->for($user)->create();
    $url = 'https://example.test/story';
    $post = SentimentPost::factory()->for($user)->create([
        'url' => $url,
        'url_hash' => hash('sha256', $url),
        'platform' => 'web',
        'keyword' => null,
        'caption' => 'Old caption',
        'sentiment' => Sentiment::Negative,
        'sentiment_reason' => 'Old verdict.',
        'contra_content_id' => $content->id,
    ]);

    $classifier = Mockery::mock(SentimentClassifier::class);
    $classifier->shouldNotReceive('classify');
    app()->instance(SentimentClassifier::class, $classifier);

    $this->actingAs($user)
        ->postJson('/api/v1/sentiment-posts', ['url' => $url])
        ->assertOk()
        ->assertJsonPath('data.id', $post->id)
        ->assertJsonPath('data.sentiment', 'negative');

    $post->refresh();

    expect($post->sentiment)->toBe(Sentiment::Negative)
        ->and($post->sentiment_reason)->toBe('Old verdict.')
        ->and($post->contra_content_id)->toBe($content->id)
        ->and($post->caption)->toContain('A readable caption');
});

test('the sentiment page lists only the caller posts and accounts', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    SentimentPost::factory()->for($user)->create(['platform' => 'tiktok']);
    SentimentPost::factory()->for($other)->create(['platform' => 'web']);
    InstagramAccount::factory()->for($user)->create(['status' => 'connected']);
    InstagramAccount::factory()->for($other)->create(['status' => 'connected']);

    $this->actingAs($user)->get('/simedia/sentiment')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('sentiment')
            ->has('posts', 1)
            ->has('accounts', 1));
});
