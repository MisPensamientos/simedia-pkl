<?php

use App\Models\InstagramAccount;
use App\Models\SentimentPost;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

test('the page lists only the caller posts and accounts', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    SentimentPost::factory()->for($user)->create(['platform' => 'tiktok']);
    SentimentPost::factory()->for($other)->create(['platform' => 'web']);
    InstagramAccount::factory()->for($user)->create(['status' => 'connected']);
    InstagramAccount::factory()->for($other)->create(['status' => 'connected']);

    $this->actingAs($user)->get('/simedia/sentiment')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('sentiment')
            ->has('posts', 1)
            ->where('posts.0.platform', 'tiktok')
            ->has('accounts', 1)
            ->missing('keywords')
            ->missing('news'));
});

test('a first visit sends an empty board', function () {
    $this->actingAs(User::factory()->create())->get('/simedia/sentiment')
        ->assertInertia(fn (Assert $page) => $page
            ->has('posts', 0)
            ->has('accounts', 0));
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
    $bar = file_get_contents(resource_path('js/components/simedia/sentiment/SentimentUrlBar.tsx'));

    expect($page)->toContain('Sentiment')
        ->and($bar)->toContain('Scrape post')
        ->and($page)->toContain('SentimentUrlBar')
        ->and($page)->not->toContain('SentimentSearchBar')
        ->and($page)->not->toContain('Find articles')
        ->and($page)->not->toContain('NewsArticleContentDialog')
        ->and($page)->not->toContain('Sentimen ');
});

test('the page keeps the newest forty posts', function () {
    $user = User::factory()->create();
    SentimentPost::factory()->for($user)->count(42)->sequence(
        fn ($sequence) => ['synced_at' => now()->subMinutes($sequence->index)]
    )->create();

    $this->actingAs($user)->get('/simedia/sentiment')
        ->assertInertia(fn (Assert $page) => $page
            ->has('posts', 40));
});

test('the sentiment header and cards do not show positive or negative counters', function () {
    $page = file_get_contents(resource_path('js/pages/sentiment.tsx'));
    $card = file_get_contents(resource_path('js/components/simedia/sentiment/SentimentReferenceCard.tsx'));
    $reference = file_get_contents(resource_path('js/components/simedia/reference/ReferenceCard.tsx'));

    expect($page)->not->toContain('TrendUpIcon')
        ->and($page)->not->toContain('TrendDownIcon')
        ->and($page)->not->toContain('SENTIMENT_LABEL')
        ->and($card)->not->toContain('TrendUpIcon')
        ->and($card)->not->toContain('TrendDownIcon')
        ->and($card)->not->toContain('SENTIMENT_LABEL')
        ->and($card)->toContain('PlayIcon')
        ->and($reference)->toContain('PlayIcon')
        ->and($reference)->not->toContain('VideoCameraIcon');
});

test('the sentiment history offers a confirmed clear-all action', function () {
    $page = file_get_contents(resource_path('js/pages/sentiment.tsx'));

    expect($page)->toContain('TrashIcon')
        ->and($page)->toContain("aria-label={t('Clear all scraped sentiment posts')}")
        ->and($page)->toContain("{t('Clear sentiment history')}")
        ->and($page)->toContain("t('Clear history')")
        ->and($page)->toContain("'DELETE', '/api/v1/sentiment-posts'")
        ->and($page)->toContain("router.reload({ only: ['posts'] })")
        ->and($page)->not->toContain("'DELETE', '/api/v1/contents");
});

test('the sentiment detail card uses container queries for narrow 9:16 cards and plays scraped videos', function () {
    $dialog = file_get_contents(resource_path('js/components/simedia/sentiment/SentimentDetailDialog.tsx'));

    expect($dialog)->toContain('@container flex h-full w-full flex-col')
        ->and($dialog)->toContain('@md:grid-cols-2')
        ->and($dialog)->not->toContain('sm:grid-cols-2')
        ->and($dialog)->toContain('VideoPlayToggle')
        ->and($dialog)->toContain('playableVideoUrl')
        ->and($dialog)->toContain('<video');

    $user = User::factory()->create();
    SentimentPost::factory()->for($user)->create([
        'type' => 'Video',
        'aspect' => '9/16',
        'video_url' => 'https://example.test/storage/media/reel.mp4',
    ]);

    $this->actingAs($user)->get('/simedia/sentiment')
        ->assertInertia(fn (Assert $page) => $page
            ->where('posts.0.video_url', 'https://example.test/storage/media/reel.mp4'));
});
