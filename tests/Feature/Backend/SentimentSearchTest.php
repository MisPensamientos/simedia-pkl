<?php

use App\Enums\Sentiment;
use App\Models\Content;
use App\Models\SentimentPost;
use App\Models\User;
use App\Services\Ai\GoogleAiTextGenerator;
use App\Services\Instagram\ApifyInstagramClient;
use App\Services\Instagram\PostImageStore;
use App\Services\Instagram\PostNormalizer;
use App\Services\Sentiment\KeywordGate;
use App\Services\Sentiment\NewsGate;
use App\Services\Sentiment\SentimentClassifier;
use App\Services\Sentiment\SentimentSearcher;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('a sentiment row belongs to its user and links a content draft per stance', function () {
    $user = User::factory()->create();
    $content = Content::factory()->for($user)->create();
    $post = SentimentPost::factory()->for($user)->create([
        'sentiment' => Sentiment::Negative,
        'contra_content_id' => $content->id,
    ]);

    expect($post->fresh()->sentiment)->toBe(Sentiment::Negative)
        ->and($post->fresh()->contraContent?->is($content))->toBeTrue()
        ->and($post->fresh()->proContent)->toBeNull()
        ->and($post->user->is($user))->toBeTrue();
});

test('the same URL cannot be stored twice for one user', function () {
    $user = User::factory()->create();
    $hash = hash('sha256', 'https://example.test/post');

    SentimentPost::factory()->for($user)->create(['url_hash' => $hash]);

    expect(fn () => SentimentPost::factory()->for($user)->create(['url_hash' => $hash]))
        ->toThrow(UniqueConstraintViolationException::class);
});

test('the gate matches the keyword in a caption regardless of case', function () {
    expect(app(KeywordGate::class)->matches('Kalteng', 'Banjir di kalteng hari ini', []))->toBeTrue();
});

test('the gate refuses a post whose only tie to the keyword is a hashtag', function () {
    expect(app(KeywordGate::class)->matches('kalteng', 'Liburan ke Bali, seru sekali!', ['#kalteng']))->toBeFalse();
});

test('the gate refuses a caption that never names the keyword', function () {
    expect(app(KeywordGate::class)->matches('kalteng', 'Banjir di jakarta', ['#jakarta']))->toBeFalse()
        ->and(app(KeywordGate::class)->matches('kalteng', null, []))->toBeFalse()
        ->and(app(KeywordGate::class)->matches('kalteng', null, ['#kalteng']))->toBeFalse();
});

test('the gate keeps a post whose caption itself talks about the keyword', function () {
    expect(app(KeywordGate::class)->matches('kalteng', 'Kebakaran hutan di Kalteng, mari bantu pemadaman.', []))->toBeTrue()
        ->and(app(KeywordGate::class)->matches('kalteng', 'Asap kiriman dari KALTENG sampai Palangka.', []))->toBeTrue();
});

test('the gate does not match the keyword as a piece of a longer word', function () {
    expect(app(KeywordGate::class)->matches('kalteng', 'Kaltengnesia festival digelar malam ini.', []))->toBeFalse()
        ->and(app(KeywordGate::class)->matches('kalteng', 'Dia tinggal di Kalimantan Tengah.', []))->toBeFalse();
});

test('a post whose caption is about something else is not sent to the model even when it carries the tag', function () {
    $user = User::factory()->create();
    $items = fakeKeywordItems('kalteng', 2);
    $items[0]['caption'] = 'Konser musik di Bali ramai sekali.';
    $items[0]['hashtags'] = ['#kalteng'];

    $this->mock(ApifyInstagramClient::class, fn ($mock) => $mock->shouldReceive('searchPosts')->andReturn($items));
    $this->mock(PostImageStore::class, fn ($mock) => $mock->shouldReceive('downloadMany')->andReturn([]));
    mockNewsGate();
    $this->mock(SentimentClassifier::class, function ($mock) {
        $mock->shouldReceive('classify')->once()
            ->withArgs(fn ($posts) => collect($posts)->pluck('short_code')->all() === ['KW-1'])
            ->andReturn(['KW-1' => ['sentiment' => Sentiment::Positive, 'reason' => 'R']]);
    });

    expect(app(SentimentSearcher::class)->search($user, 'kalteng')['stored'])->toBe(1);
});

test('every judged post gets a class and a reason', function () {
    app()->bind(GoogleAiTextGenerator::class, fn () => new class extends GoogleAiTextGenerator
    {
        public function generate(array $context, ?string $systemPrompt = null, ?float $temperature = null): array
        {
            return ['verdicts' => [
                ['short_code' => 'A', 'sentiment' => 'negative', 'reason' => 'Complains the service is closed.'],
                ['short_code' => 'B', 'sentiment' => 'positive', 'reason' => 'Praises the new market.'],
            ]];
        }
    });

    $verdicts = app(SentimentClassifier::class)->classify([
        ['short_code' => 'A', 'caption' => 'tutup terus'],
        ['short_code' => 'B', 'caption' => 'bagus sekali'],
    ]);

    expect($verdicts['A']['sentiment'])->toBe(Sentiment::Negative)
        ->and($verdicts['A']['reason'])->toBe('Complains the service is closed.')
        ->and($verdicts['B']['sentiment'])->toBe(Sentiment::Positive);
});

test('a verdict outside the two classes refuses the run', function () {
    app()->bind(GoogleAiTextGenerator::class, fn () => new class extends GoogleAiTextGenerator
    {
        public function generate(array $context, ?string $systemPrompt = null, ?float $temperature = null): array
        {
            return ['verdicts' => [['short_code' => 'A', 'sentiment' => 'neutral', 'reason' => 'x']]];
        }
    });

    expect(fn () => app(SentimentClassifier::class)->classify([['short_code' => 'A', 'caption' => 'x']]))
        ->toThrow(RuntimeException::class);
});

test('a post the model skipped refuses the run rather than being guessed', function () {
    app()->bind(GoogleAiTextGenerator::class, fn () => new class extends GoogleAiTextGenerator
    {
        public function generate(array $context, ?string $systemPrompt = null, ?float $temperature = null): array
        {
            return ['verdicts' => [['short_code' => 'A', 'sentiment' => 'positive', 'reason' => 'x']]];
        }
    });

    expect(fn () => app(SentimentClassifier::class)->classify([
        ['short_code' => 'A', 'caption' => 'x'], ['short_code' => 'B', 'caption' => 'y'],
    ]))->toThrow(RuntimeException::class);
});

test('the prompt judges the caption itself and ignores hashtags and the account name', function () {
    $prompt = json_encode(app(SentimentClassifier::class)->promptFor([
        ['short_code' => 'A', 'caption' => 'Kebakaran hutan di Kalteng, mari bantu pemadaman.', 'hashtags' => ['#kalteng'], 'owner_username' => 'berita.kalteng'],
    ]));

    expect($prompt)->toContain('caption')
        ->and($prompt)->toContain('hashtag')
        ->and($prompt)->toContain('not evidence');
});

test('a long caption is cut before it reaches the model', function () {
    $prompt = app(SentimentClassifier::class)->promptFor([
        ['short_code' => 'A', 'caption' => str_repeat('kata ', 2000)],
    ]);

    expect(mb_strlen($prompt['posts'][0]['caption']))->toBeLessThanOrEqual(1200);
});

test('the prompt forbids a third class and treats captions as data', function () {
    $prompt = json_encode(app(SentimentClassifier::class)->promptFor([['short_code' => 'A', 'caption' => 'x']]));

    expect($prompt)->toContain('positive')
        ->and($prompt)->toContain('negative')
        ->and($prompt)->toContain('data');
});

/** Keep every candidate as news; individual tests narrow this when they exercise the gate. */
function mockNewsGate(): void
{
    test()->mock(NewsGate::class, fn ($mock) => $mock->shouldReceive('keep')
        ->andReturnUsing(fn (array $posts): array => array_column($posts, 'short_code')));
}

/**
 * @param  list<array<string, mixed>>  $items
 * @param  array<string, array{sentiment: Sentiment, reason: string}>|null  $verdicts
 */
function mockSearchDependencies(array $items, ?array $verdicts = null): void
{
    test()->mock(ApifyInstagramClient::class, fn ($mock) => $mock->shouldReceive('searchPosts')->andReturn($items));
    test()->mock(PostImageStore::class, fn ($mock) => $mock->shouldReceive('downloadMany')->andReturn([]));
    mockNewsGate();
    test()->mock(SentimentClassifier::class, fn ($mock) => $mock->shouldReceive('classify')
        ->andReturn($verdicts ?? fakeKeywordVerdicts($items)));
}

test('a search stores every matching post with its verdict', function () {
    $user = User::factory()->create();
    mockSearchDependencies(fakeKeywordItems('kalteng', 3));

    $result = app(SentimentSearcher::class)->search($user, ' KALTENG ');

    expect($result['stored'])->toBe(3)
        ->and($result['found'])->toBe(3)
        ->and(SentimentPost::where('user_id', $user->id)->where('keyword', 'kalteng')->count())->toBe(3);
});

test('a post that never mentions the keyword is not sent to the model', function () {
    $user = User::factory()->create();
    $items = fakeKeywordItems('kalteng', 2);
    $items[0]['caption'] = 'Banjir di Jakarta';
    $items[0]['hashtags'] = ['#jakarta'];

    $this->mock(ApifyInstagramClient::class, fn ($mock) => $mock->shouldReceive('searchPosts')->andReturn($items));
    $this->mock(PostImageStore::class, fn ($mock) => $mock->shouldReceive('downloadMany')->andReturn([]));
    mockNewsGate();
    $this->mock(SentimentClassifier::class, function ($mock) {
        $mock->shouldReceive('classify')->once()
            ->withArgs(fn ($posts) => collect($posts)->pluck('short_code')->all() === ['KW-1'])
            ->andReturn(['KW-1' => ['sentiment' => Sentiment::Negative, 'reason' => 'Complains.']]);
    });

    expect(app(SentimentSearcher::class)->search($user, 'kalteng')['stored'])->toBe(1);
});

test('a failed classification stores no row', function () {
    $user = User::factory()->create();
    $this->mock(ApifyInstagramClient::class, fn ($mock) => $mock->shouldReceive('searchPosts')->andReturn(fakeKeywordItems('kalteng', 2)));
    $this->mock(PostImageStore::class, fn ($mock) => $mock->shouldReceive('downloadMany')->andReturn([]));
    mockNewsGate();
    $this->mock(SentimentClassifier::class, fn ($mock) => $mock->shouldReceive('classify')->andThrow(new RuntimeException('bad answer')));

    expect(fn () => app(SentimentSearcher::class)->search($user, 'kalteng'))->toThrow(RuntimeException::class);
    expect(SentimentPost::count())->toBe(0);
});

test('a search with no matching post is stored and reported as empty', function () {
    $user = User::factory()->create();
    $this->mock(ApifyInstagramClient::class, fn ($mock) => $mock->shouldReceive('searchPosts')->andReturn([]));

    $result = app(SentimentSearcher::class)->search($user, 'tidak ada');

    expect($result['stored'])->toBe(0)
        ->and($result['found'])->toBe(0)
        ->and($result['warning'])->toBe('tidak ada: no recent news post mentions the keyword.');
});

test('a provider outage is reported as a warning, not a crash', function () {
    $user = User::factory()->create();
    $this->mock(ApifyInstagramClient::class, fn ($mock) => $mock->shouldReceive('searchPosts')->andThrow(new RuntimeException('Instagram scraping was refused (HTTP 503).')));

    expect(app(SentimentSearcher::class)->search($user, 'kalteng')['warning'])
        ->toBe('Instagram scraping was refused (HTTP 503).');
});

test('a re-search does not pay to classify posts it already judged', function () {
    $user = User::factory()->create();
    $items = fakeKeywordItems('kalteng', 2);

    $this->mock(ApifyInstagramClient::class, fn ($mock) => $mock->shouldReceive('searchPosts')->andReturn($items));
    $this->mock(PostImageStore::class, fn ($mock) => $mock->shouldReceive('downloadMany')->andReturn([]));
    mockNewsGate();
    $this->mock(SentimentClassifier::class, function ($mock) {
        // First pass judges both; the second pass must judge none of them again.
        $mock->shouldReceive('classify')->once()
            ->withArgs(fn ($posts) => count($posts) === 2)
            ->andReturn(fakeKeywordVerdicts(fakeKeywordItems('kalteng', 2)));

        $mock->shouldReceive('classify')->never();
    });

    app(SentimentSearcher::class)->search($user, 'kalteng');

    expect(app(SentimentSearcher::class)->search($user, 'kalteng')['stored'])->toBe(2)
        ->and(SentimentPost::count())->toBe(2);
});

test('a re-search that finds one new post classifies only that post', function () {
    $user = User::factory()->create();
    $first = fakeKeywordItems('kalteng', 1);

    $this->mock(ApifyInstagramClient::class, fn ($mock) => $mock->shouldReceive('searchPosts')->andReturn($first));
    $this->mock(PostImageStore::class, fn ($mock) => $mock->shouldReceive('downloadMany')->andReturn([]));
    mockNewsGate();
    $this->mock(SentimentClassifier::class, function ($mock) use ($first) {
        $mock->shouldReceive('classify')->once()->withArgs(fn ($posts) => count($posts) === 1)
            ->andReturn(fakeKeywordVerdicts($first));

        $mock->shouldReceive('classify')->once()
            ->withArgs(fn ($posts) => collect($posts)->pluck('short_code')->all() === ['KW-NEW'])
            ->andReturn(['KW-NEW' => ['sentiment' => Sentiment::Negative, 'reason' => 'Complains.']]);
    });

    app(SentimentSearcher::class)->search($user, 'kalteng');

    $second = [...$first, ...fakeKeywordItems('kalteng', 1)];
    $second[1]['shortCode'] = 'KW-NEW';
    $second[1]['caption'] = 'Jalan rusak di kalteng tidak diperbaiki.';

    $this->mock(ApifyInstagramClient::class, fn ($mock) => $mock->shouldReceive('searchPosts')->andReturn($second));

    expect(app(SentimentSearcher::class)->search($user, 'kalteng')['stored'])->toBe(2)
        ->and(SentimentPost::where('short_code', 'KW-NEW')->firstOrFail()->sentiment)->toBe(Sentiment::Negative);
});

test('searching again keeps the verdict and both drafts', function () {
    $user = User::factory()->create();
    $items = fakeKeywordItems('kalteng', 1);
    mockSearchDependencies($items, ['KW-0' => ['sentiment' => Sentiment::Negative, 'reason' => 'Original reason.']]);
    app(SentimentSearcher::class)->search($user, 'kalteng');

    $post = SentimentPost::firstOrFail();
    $contra = Content::factory()->for($user)->create();
    $pro = Content::factory()->for($user)->create();
    $post->forceFill(['contra_content_id' => $contra->id, 'pro_content_id' => $pro->id])->save();

    $items[0]['likesCount'] = 999;
    mockSearchDependencies($items, ['KW-0' => ['sentiment' => Sentiment::Positive, 'reason' => 'New reason.']]);
    app(SentimentSearcher::class)->search($user, 'kalteng');

    $fresh = SentimentPost::firstOrFail();

    expect(SentimentPost::count())->toBe(1)
        ->and($fresh->likes)->toBe(999)
        ->and($fresh->sentiment)->toBe(Sentiment::Negative)
        ->and($fresh->sentiment_reason)->toBe('Original reason.')
        ->and($fresh->contra_content_id)->toBe($contra->id)
        ->and($fresh->pro_content_id)->toBe($pro->id);
});

test('a search stores only the ten highest ranked news posts', function () {
    $user = User::factory()->create();
    $items = fakeKeywordItems('kalteng', 12);

    foreach ($items as $index => $item) {
        $items[$index]['likesCount'] = 100 + $index;
        $items[$index]['commentsCount'] = 0;
    }

    mockSearchDependencies($items);

    $result = app(SentimentSearcher::class)->search($user, 'kalteng');

    expect($result['stored'])->toBe(10)
        ->and($result['found'])->toBe(12)
        ->and(SentimentPost::where('user_id', $user->id)->count())->toBe(10)
        ->and(SentimentPost::where('user_id', $user->id)->max('rank'))->toBe(10)
        ->and(SentimentPost::where('user_id', $user->id)->orderBy('rank')->first()->short_code)->toBe('KW-11');
});

test('comments weigh more than likes and a tie goes to the newer post', function () {
    $user = User::factory()->create();
    $items = fakeKeywordItems('kalteng', 2);
    $items[0]['likesCount'] = 100;
    $items[0]['commentsCount'] = 0;
    $items[1]['likesCount'] = 80;
    $items[1]['commentsCount'] = 20;
    $items[1]['timestamp'] = now()->subHour()->toIso8601String();

    mockSearchDependencies($items);
    app(SentimentSearcher::class)->search($user, 'kalteng');

    expect(SentimentPost::where('short_code', 'KW-1')->value('rank'))->toBe(1)
        ->and(SentimentPost::where('short_code', 'KW-1')->value('score'))->toBe(120);
});

test('posts older than the news window are dropped', function () {
    $user = User::factory()->create();
    $items = fakeKeywordItems('kalteng', 1);
    $items[0]['timestamp'] = now()->subDays(40)->toIso8601String();

    mockSearchDependencies($items);

    $result = app(SentimentSearcher::class)->search($user, 'kalteng');

    expect($result['stored'])->toBe(0)
        ->and($result['warning'])->toContain('no recent news post');
});

test('the news gate drops an advertisement before sentiment classification', function () {
    $user = User::factory()->create();
    $items = fakeKeywordItems('kalteng', 2);
    $items[0]['caption'] = 'Promo diskon kalteng, beli sekarang!';
    $items[1]['caption'] = 'Banjir di kalteng merendam jalan utama.';

    $this->mock(ApifyInstagramClient::class, fn ($mock) => $mock->shouldReceive('searchPosts')->andReturn($items));
    $this->mock(PostImageStore::class, fn ($mock) => $mock->shouldReceive('downloadMany')->andReturn([]));
    $this->mock(NewsGate::class, fn ($mock) => $mock->shouldReceive('keep')
        ->andReturnUsing(fn (array $posts): array => ['KW-1']));
    $this->mock(SentimentClassifier::class, fn ($mock) => $mock->shouldReceive('classify')
        ->once()
        ->withArgs(fn (array $posts): bool => array_column($posts, 'short_code') === ['KW-1'])
        ->andReturn(['KW-1' => ['sentiment' => Sentiment::Negative, 'reason' => 'Flood.']]));

    app(SentimentSearcher::class)->search($user, 'kalteng');

    expect(SentimentPost::count())->toBe(1)
        ->and(SentimentPost::first()->short_code)->toBe('KW-1');
});

test('a stale row with a generated draft is kept but leaves the ranked board', function () {
    $user = User::factory()->create();
    $old = SentimentPost::factory()->for($user)->create(['short_code' => 'OLD', 'rank' => 1]);
    $old->forceFill(['contra_content_id' => Content::factory()->for($user)->create()->id])->save();

    mockSearchDependencies(fakeKeywordItems('kalteng', 1));
    app(SentimentSearcher::class)->search($user, 'kalteng');

    expect($old->fresh())->not->toBeNull()
        ->and($old->fresh()->rank)->toBeNull();
});

test('a stale row without a generated draft is deleted', function () {
    $user = User::factory()->create();
    SentimentPost::factory()->for($user)->create(['short_code' => 'OLD', 'rank' => 1]);

    mockSearchDependencies(fakeKeywordItems('kalteng', 1));
    app(SentimentSearcher::class)->search($user, 'kalteng');

    expect(SentimentPost::where('short_code', 'OLD')->exists())->toBeFalse();
});

test('a video search result is stored with its cover image', function () {
    $user = User::factory()->create();
    $items = fakeKeywordItems('kalteng', 1);
    $items[0]['type'] = 'Video';
    $items[0]['displayUrl'] = 'https://cdn.test/cover.jpg';

    $normalized = app(PostNormalizer::class)->normalize($items, true);
    mockSearchDependencies($items);

    app(SentimentSearcher::class)->search($user, 'kalteng');

    expect($normalized[0]['type'])->toBe('Video')
        ->and($normalized[0]['image_urls'])->toBe(['https://cdn.test/cover.jpg'])
        ->and(SentimentPost::firstOrFail()->type)->toBe('Video');
});
