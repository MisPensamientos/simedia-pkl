<?php

use App\Enums\PublicationState;
use App\Models\Content;
use App\Models\InstagramAccount;
use App\Models\InstagramAccountDailyInsight;
use App\Models\InstagramAccountMedia;
use App\Models\PublicationAttempt;
use App\Models\Schedule;
use App\Models\User;
use App\Support\AppTimezone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'services.composio.api_key' => 'test-key',
        'services.composio.base_url' => 'https://composio.test',
    ]);
});

test('syncing instagram insights pulls profile stats, 30d account insights, and organic posts published outside simedia', function () {
    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create([
        'username' => 'jabar.informasi',
        'connected_account_id' => 'ca_jabar',
        'ig_user_id' => '17841453657015304',
        'status' => InstagramAccount::STATUS_CONNECTED,
    ]);

    // One post published from simedia so deduplication links `content_id` and skips double counting.
    $simediaContent = Content::factory()->for($user)->create([
        'title' => 'Simedia post',
        'draft_ready_at' => now(),
    ]);
    $schedule = Schedule::factory()->for($user)->create([
        'content_id' => $simediaContent->id,
        'instagram_account_id' => $account->id,
        'state' => PublicationState::Published,
        'published_at' => now()->subDays(2),
    ]);
    PublicationAttempt::query()->create([
        'schedule_id' => $schedule->id,
        'attempt_number' => 1,
        'state' => PublicationState::Published,
        'attempted_at' => now()->subDays(2),
        'external_post_id' => 'media-simedia-1',
    ]);

    $yesterdayIso = now()->subDay()->utc()->toIso8601String();
    $twoDaysAgoIso = now()->subDays(2)->utc()->toIso8601String();

    Http::fake([
        '*INSTAGRAM_GET_USER_INFO*' => Http::response([
            'successful' => true,
            'data' => [
                'id' => '17841453657015304',
                'username' => 'jabar.informasi',
                'followers_count' => 17155,
                'follows_count' => 1073,
                'media_count' => 857,
            ],
            'log_id' => 'log-info',
        ]),
        '*INSTAGRAM_GET_USER_INSIGHTS*' => function ($request) use ($yesterdayIso) {
            $metricType = $request['arguments']['metric_type'] ?? null;

            if ($metricType === 'time_series') {
                return Http::response([
                    'successful' => true,
                    'data' => [
                        'data' => [
                            [
                                'name' => 'reach',
                                'values' => [
                                    ['end_time' => $yesterdayIso, 'value' => 120],
                                ],
                            ],
                            [
                                'name' => 'follower_count',
                                'values' => [
                                    ['end_time' => $yesterdayIso, 'value' => 14],
                                ],
                            ],
                        ],
                    ],
                    'log_id' => 'log-ts',
                ]);
            }

            return Http::response([
                'successful' => true,
                'data' => [
                    'data' => [
                        ['name' => 'views', 'total_value' => ['value' => 540]],
                        ['name' => 'likes', 'total_value' => ['value' => 95]],
                        ['name' => 'comments', 'total_value' => ['value' => 12]],
                        ['name' => 'total_interactions', 'total_value' => ['value' => 118]],
                        ['name' => 'accounts_engaged', 'total_value' => ['value' => 88]],
                    ],
                ],
                'log_id' => 'log-tv',
            ]);
        },
        '*INSTAGRAM_GET_IG_USER_MEDIA*' => Http::response([
            'successful' => true,
            'data' => [
                'data' => [
                    [
                        'id' => 'media-organic-1',
                        'media_type' => 'VIDEO',
                        'media_product_type' => 'REELS',
                        'caption' => 'Posted directly from Instagram app',
                        'thumbnail_url' => 'https://cdn.example.test/thumb.jpg',
                        'permalink' => 'https://www.instagram.com/reel/ABC123/',
                        'timestamp' => $yesterdayIso,
                        'like_count' => 146,
                        'comments_count' => 9,
                    ],
                    [
                        'id' => 'media-simedia-1',
                        'media_type' => 'IMAGE',
                        'media_product_type' => 'FEED',
                        'caption' => 'Published via simedia',
                        'media_url' => 'https://cdn.example.test/feed.jpg',
                        'permalink' => 'https://www.instagram.com/p/XYZ789/',
                        'timestamp' => $twoDaysAgoIso,
                        'like_count' => 20,
                        'comments_count' => 3,
                    ],
                ],
            ],
            'log_id' => 'log-media',
        ]),
        '*INSTAGRAM_GET_IG_MEDIA_INSIGHTS*' => function ($request) {
            $id = $request['arguments']['ig_media_id'] ?? '';

            if ($id === 'media-organic-1') {
                return Http::response([
                    'successful' => true,
                    'data' => [
                        'data' => [
                            ['name' => 'views', 'values' => [['value' => 2400]]],
                            ['name' => 'reach', 'values' => [['value' => 1850]]],
                            ['name' => 'likes', 'values' => [['value' => 146]]],
                            ['name' => 'comments', 'values' => [['value' => 9]]],
                            ['name' => 'saved', 'values' => [['value' => 31]]],
                            ['name' => 'shares', 'values' => [['value' => 18]]],
                        ],
                    ],
                    'log_id' => 'log-mi-organic',
                ]);
            }

            return Http::response([
                'successful' => true,
                'data' => [
                    'data' => [
                        ['name' => 'views', 'values' => [['value' => 300]]],
                        ['name' => 'likes', 'values' => [['value' => 20]]],
                        ['name' => 'comments', 'values' => [['value' => 3]]],
                    ],
                ],
                'log_id' => 'log-mi-simedia',
            ]);
        },
    ]);

    $this->actingAs($user)
        ->postJson('/api/v1/analytics/refresh', [
            'account_id' => $account->id,
            'include_instagram' => true,
        ])
        ->assertOk()
        ->assertJsonPath('data.accounts_synced', 1)
        ->assertJsonPath('data.media_synced', 2)
        ->assertJsonPath('data.refreshed', 1);

    $account->refresh();
    expect($account->followers_count)->toBe(17155)
        ->and($account->follows_count)->toBe(1073)
        ->and($account->media_count)->toBe(857)
        ->and($account->insights_synced_at)->not->toBeNull()
        ->and($account->insights_summary['views'])->toBe(540)
        ->and($account->insights_summary['reach'])->toBe(120)
        ->and($account->insights_summary['total_interactions'])->toBe(118);

    $organic = InstagramAccountMedia::query()
        ->where('external_media_id', 'media-organic-1')
        ->firstOrFail();
    $linked = InstagramAccountMedia::query()
        ->where('external_media_id', 'media-simedia-1')
        ->firstOrFail();

    expect($organic->content_id)->toBeNull()
        ->and($organic->views)->toBe(2400)
        ->and($organic->reach)->toBe(1850)
        ->and($organic->likes)->toBe(146)
        ->and($organic->saved)->toBe(31)
        ->and($organic->shares)->toBe(18)
        ->and($linked->content_id)->toBe($simediaContent->id)
        ->and(InstagramAccountDailyInsight::query()->where('instagram_account_id', $account->id)->count())->toBe(1);

    // Account detail page includes profile stats, ONLY non-simedia organic posts in `externalMedia`,
    // and merges organic post metrics into the 90-day series!
    $yesterdayWita = now()->subDay()->timezone(AppTimezone::name())->toDateString();

    $this->actingAs($user)
        ->get("/simedia/accounts/{$account->id}")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('account-detail')
            ->where('accountStats.followers_count', 17155)
            ->where('accountStats.media_count', 857)
            ->where('accountStats.insights_summary.views', 540)
            ->has('externalMedia', 1)
            ->where('externalMedia.0.external_media_id', 'media-organic-1')
            ->where('externalMedia.0.views', 2400)
            ->where('externalMedia.0.likes', 146)
            ->where('series', fn ($series) => collect($series)
                ->firstWhere('date', $yesterdayWita)['views'] === 2400)
        );

    // Global analytics page also receives externalMedia and merges into series!
    $this->actingAs($user)
        ->get('/simedia/analytics')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('analytics')
            ->has('externalMedia', 1)
            ->where('externalMedia.0.external_media_id', 'media-organic-1')
            ->where('series.all', fn ($series) => collect($series)
                ->firstWhere('date', $yesterdayWita)['views'] === 2400)
        );
});

test('organic post sync preserves public like and comment counts when media insights call fails', function () {
    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create([
        'username' => 'legacy.account',
        'connected_account_id' => 'ca_legacy',
        'ig_user_id' => '17841400000000001',
        'status' => InstagramAccount::STATUS_CONNECTED,
    ]);

    Http::fake([
        '*INSTAGRAM_GET_USER_INFO*' => Http::response([
            'successful' => true,
            'data' => ['id' => '17841400000000001', 'followers_count' => 500, 'media_count' => 12],
        ]),
        '*INSTAGRAM_GET_USER_INSIGHTS*' => Http::response([
            'successful' => true,
            'data' => ['data' => []],
        ]),
        '*INSTAGRAM_GET_IG_USER_MEDIA*' => Http::response([
            'successful' => true,
            'data' => [
                'data' => [[
                    'id' => 'media-old-1',
                    'media_type' => 'IMAGE',
                    'caption' => 'Older organic post',
                    'permalink' => 'https://www.instagram.com/p/OLD1/',
                    'timestamp' => now()->subDays(5)->utc()->toIso8601String(),
                    'like_count' => 88,
                    'comments_count' => 7,
                ]],
            ],
        ]),
        '*INSTAGRAM_GET_IG_MEDIA_INSIGHTS*' => Http::response([
            'successful' => false,
            'error' => 'Insights unavailable for older media',
        ], 200),
    ]);

    $this->actingAs($user)
        ->postJson('/api/v1/analytics/refresh', [
            'account_id' => $account->id,
            'include_instagram' => true,
        ])
        ->assertOk()
        ->assertJsonPath('data.media_synced', 1);

    $saved = InstagramAccountMedia::query()->where('external_media_id', 'media-old-1')->firstOrFail();

    expect($saved->likes)->toBe(88)
        ->and($saved->comments)->toBe(7)
        ->and($saved->views)->toBe(0);
});

test('syncing instagram insights mirrors the account profile picture locally', function () {
    Storage::fake('public');

    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create([
        'username' => 'aceh.informasi',
        'connected_account_id' => 'ca_aceh',
        'ig_user_id' => '17841400000000018',
        'status' => InstagramAccount::STATUS_CONNECTED,
        'profile_picture_url' => null,
    ]);

    Http::fake([
        '*INSTAGRAM_GET_USER_INFO*' => Http::response([
            'successful' => true,
            'data' => [
                'id' => '17841400000000018',
                'username' => 'aceh.informasi',
                'profile_picture_url' => 'https://scontent.cdninstagram.com/aceh-avatar.jpg',
                'followers_count' => 16399,
                'follows_count' => 1581,
                'media_count' => 623,
            ],
        ]),
        'https://scontent.cdninstagram.com/aceh-avatar.jpg' => Http::response(
            'fake-avatar-bytes',
            200,
            ['Content-Type' => 'image/jpeg'],
        ),
        '*INSTAGRAM_GET_USER_INSIGHTS*' => Http::response([
            'successful' => true,
            'data' => ['data' => []],
        ]),
        '*INSTAGRAM_GET_IG_USER_MEDIA*' => Http::response([
            'successful' => true,
            'data' => ['data' => []],
        ]),
    ]);

    $this->actingAs($user)
        ->postJson('/api/v1/analytics/refresh', [
            'account_id' => $account->id,
            'include_instagram' => true,
        ])
        ->assertOk()
        ->assertJsonPath('data.accounts_synced', 1);

    $account->refresh();
    expect($account->profile_picture_url)->toStartWith('/storage/avatars/')
        ->and($account->publicProfilePictureUrl())->toBe($account->profile_picture_url);
    Storage::disk('public')->assertExists(ltrim(str_replace('/storage/', '', (string) $account->profile_picture_url), '/'));
});

test('all-time analytics chart plots historical posts and external media modal scrolls smoothly', function () {
    $analyticsLib = file_get_contents(resource_path('js/lib/analytics.ts'));
    $accountDetail = file_get_contents(resource_path('js/pages/account-detail.tsx'));
    $analyticsPage = file_get_contents(resource_path('js/pages/analytics.tsx'));
    $externalSection = file_get_contents(resource_path('js/components/simedia/analytics/ExternalMediaSection.tsx'));

    expect($analyticsLib)->toContain('export const allTimeSeries')
        ->and($accountDetail)->toContain('allTimeSeries(')
        ->and($analyticsPage)->toContain('allTimeSeries(')
        ->and($externalSection)->toContain('flex! h-[min(46rem,88svh)] max-h-[88svh] flex-col');
});
