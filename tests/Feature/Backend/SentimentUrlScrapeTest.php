<?php

use App\Enums\Sentiment;
use App\Jobs\DownloadSentimentMediaJob;
use App\Models\Content;
use App\Models\InstagramAccount;
use App\Models\SentimentPost;
use App\Models\User;
use App\Services\Media\MediaImporter;
use App\Services\Media\UrlSafetyGuard;
use App\Services\Sentiment\SentimentClassifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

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
          <meta property="og:image" content="https://cdn.example.test/story.jpg">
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

test('a web URL is scraped without calling SentimentClassifier and queues media mirroring', function () {
    Queue::fake();
    Http::fake([
        'https://example.test/story' => Http::response(sentimentStoryHtml(), 200, ['Content-Type' => 'text/html']),
    ]);

    $classifier = Mockery::mock(SentimentClassifier::class);
    $classifier->shouldNotReceive('classify');
    app()->instance(SentimentClassifier::class, $classifier);

    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson('/api/v1/sentiment-posts', ['url' => 'https://example.test/story'])
        ->assertCreated()
        ->assertJsonPath('data.platform', 'web')
        ->assertJsonPath('data.sentiment', null)
        ->assertJsonPath('data.sentiment_reason', null)
        ->assertJsonPath('data.aspect', '16/9')
        ->assertJsonPath('data.image_urls.0', 'https://cdn.example.test/story.jpg');

    $stored = SentimentPost::query()->where('user_id', $user->id)->first();

    expect($stored)->not->toBeNull()
        ->and($stored->sentiment)->toBeNull()
        ->and($stored->aspect)->toBe('16/9');

    Queue::assertPushed(DownloadSentimentMediaJob::class, fn (DownloadSentimentMediaJob $job): bool => $job->sentimentPostId === $stored->id
        && $job->coverUrl === 'https://cdn.example.test/story.jpg');
});

test('re-submitting an existing URL returns immediately without scraping or calling AI', function () {
    Http::fake();

    $user = User::factory()->create();
    $content = Content::factory()->for($user)->create();
    $url = 'https://example.test/story';
    $post = SentimentPost::factory()->for($user)->create([
        'url' => $url,
        'url_hash' => hash('sha256', $url),
        'platform' => 'web',
        'keyword' => null,
        'caption' => 'Existing cached caption',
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
        ->assertJsonPath('data.sentiment', 'negative')
        ->assertJsonPath('data.caption', 'Existing cached caption');

    Http::assertNothingSent();
});

test('DownloadSentimentMediaJob mirrors cover and video to local storage', function () {
    Storage::fake('public');
    config(['filesystems.media_disk' => 'public']);

    $png = (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
    $mp4 = "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom";

    Http::fake([
        'https://cdn.example.test/cover.png' => Http::response($png, 200, ['Content-Type' => 'image/png']),
        'https://cdn.example.test/clip.mp4' => Http::response($mp4, 200, ['Content-Type' => 'video/mp4']),
    ]);

    $user = User::factory()->create();
    $post = SentimentPost::factory()->for($user)->create([
        'image_urls' => ['https://cdn.example.test/cover.png'],
        'video_url' => null,
        'aspect' => null,
    ]);

    (new DownloadSentimentMediaJob(
        sentimentPostId: $post->id,
        sourceUrl: 'https://example.test/post',
        coverUrl: 'https://cdn.example.test/cover.png',
        videoUrl: 'https://cdn.example.test/clip.mp4',
        videoImportMode: 'http',
    ))->handle(app(MediaImporter::class));

    $post->refresh();

    expect($post->image_urls)->toHaveCount(1)
        ->and($post->image_urls[0])->toContain('/storage/media/')
        ->and($post->aspect)->toBe('1/1')
        ->and($post->video_url)->toContain('/storage/media/')
        ->and($post->video_url)->toEndWith('.mp4');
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

test('manual article entry stores article text, source, and queues cover mirroring', function () {
    Queue::fake();
    $user = User::factory()->create();

    $response = $this->actingAs($user)
        ->post('/api/v1/sentiment-posts/manual', [
            'title' => 'Proyek Kereta Api Kalimantan Masuk Babak Baru',
            'caption' => 'Konsorsium baru menyiapkan studi jalur kereta api logistik di Kalimantan.',
            'url' => 'https://eksposkaltim.com/berita-19521.html',
            'image_url' => 'https://cdn.example.test/kereta.jpg',
        ])
        ->assertCreated()
        ->assertJsonPath('data.platform', 'web')
        ->assertJsonPath('data.handle', 'eksposkaltim.com')
        ->assertJsonPath('data.image_urls.0', 'https://cdn.example.test/kereta.jpg')
        ->assertJsonPath('data.sentiment', null);

    $postId = $response->json('data.id');
    Queue::assertPushed(DownloadSentimentMediaJob::class, fn (DownloadSentimentMediaJob $job): bool => $job->sentimentPostId === $postId
        && $job->coverUrl === 'https://cdn.example.test/kereta.jpg');
});
