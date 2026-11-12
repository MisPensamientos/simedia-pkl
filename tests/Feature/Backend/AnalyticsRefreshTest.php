<?php

use App\Enums\PublicationState;
use App\Models\Content;
use App\Models\InstagramAccount;
use App\Models\PostMetric;
use App\Models\PublicationAttempt;
use App\Models\Schedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'services.composio.api_key' => 'test-key',
        'services.composio.base_url' => 'https://composio.test',
    ]);
});

/**
 * @return array{user: User, account: InstagramAccount, content: Content, schedule: Schedule}
 */
function analyticsRefreshFixture(?string $mediaId = 'media-1'): array
{
    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create([
        'connected_account_id' => 'ca_test',
        'status' => 'connected',
        'external_status' => 'active',
    ]);
    $content = Content::factory()->for($user)->create([
        'draft_ready_at' => now(),
    ]);
    $schedule = Schedule::factory()->for($user)->create([
        'content_id' => $content->id,
        'instagram_account_id' => $account->id,
        'state' => PublicationState::Published,
        'published_at' => now(),
    ]);

    PublicationAttempt::query()->create([
        'schedule_id' => $schedule->id,
        'attempt_number' => 1,
        'state' => PublicationState::Published,
        'attempted_at' => now(),
        'external_post_id' => $mediaId,
    ]);

    return compact('user', 'account', 'content', 'schedule');
}

/** @return array<string, mixed> */
function analyticsInsightsResponse(int $views, int $likes, int $comments): array
{
    return [
        'successful' => true,
        'data' => [
            'data' => [
                ['name' => 'views', 'values' => [['value' => $views]]],
                ['name' => 'likes', 'values' => [['value' => $likes]]],
                ['name' => 'comments', 'values' => [['value' => $comments]]],
            ],
        ],
        'log_id' => 'test-log',
    ];
}

test('the manual refresh stores the provider insights for the caller', function () {
    ['user' => $user, 'content' => $content] = analyticsRefreshFixture();

    Http::fake([
        '*INSTAGRAM_GET_IG_MEDIA_INSIGHTS*' => Http::response(analyticsInsightsResponse(10, 2, 1), 200),
    ]);

    $this->actingAs($user)
        ->postJson('/api/v1/analytics/refresh')
        ->assertOk()
        ->assertJsonPath('data.refreshed', 1)
        ->assertJsonPath('data.skipped', 0);

    $metric = PostMetric::query()->where('content_id', $content->id)->firstOrFail();

    expect($metric->views)->toBe(10)
        ->and($metric->likes)->toBe(2)
        ->and($metric->comments)->toBe(1)
        ->and($metric->date->toDateString())->toBe(now('Asia/Makassar')->toDateString());

    Http::assertSent(fn ($request): bool => str_contains($request->url(), 'INSTAGRAM_GET_IG_MEDIA_INSIGHTS')
        && $request['arguments']['ig_media_id'] === 'media-1'
        && $request['arguments']['metric'] === ['views', 'likes', 'comments']
        && $request['arguments']['period'] === 'lifetime');
});

test('a later refresh writes only the lifetime delta', function () {
    ['user' => $user, 'content' => $content, 'schedule' => $schedule] = analyticsRefreshFixture();
    $calls = 0;

    Http::fake(function () use (&$calls) {
        $calls++;

        return Http::response($calls === 1
            ? analyticsInsightsResponse(10, 2, 1)
            : analyticsInsightsResponse(15, 4, 3), 200);
    });

    $this->actingAs($user)->postJson('/api/v1/analytics/refresh')->assertOk();
    Cache::forget('instagram-insights:'.$schedule->id);
    $this->actingAs($user)->postJson('/api/v1/analytics/refresh')->assertOk();

    $metric = PostMetric::query()->where('content_id', $content->id)->firstOrFail();

    expect($metric->views)->toBe(15)
        ->and($metric->likes)->toBe(4)
        ->and($metric->comments)->toBe(3);
});

test('the refresh skips a publication without a provider media id', function () {
    ['user' => $user] = analyticsRefreshFixture(null);

    Http::fake();

    $this->actingAs($user)
        ->postJson('/api/v1/analytics/refresh')
        ->assertOk()
        ->assertJsonPath('data.refreshed', 0)
        ->assertJsonPath('data.skipped', 1);

    Http::assertNothingSent();
});

test('the refresh never reads another users publications', function () {
    analyticsRefreshFixture();
    $other = User::factory()->create();

    Http::fake();

    $this->actingAs($other)
        ->postJson('/api/v1/analytics/refresh')
        ->assertOk()
        ->assertJsonPath('data.refreshed', 0)
        ->assertJsonPath('data.skipped', 0);

    Http::assertNothingSent();
});

test('an empty insights response is reported as unavailable and writes nothing', function () {
    ['user' => $user, 'content' => $content] = analyticsRefreshFixture();

    Http::fake([
        '*INSTAGRAM_GET_IG_MEDIA_INSIGHTS*' => Http::response([
            'successful' => true,
            'data' => ['data' => []],
            'log_id' => 'test-log',
        ], 200),
    ]);

    $this->actingAs($user)
        ->postJson('/api/v1/analytics/refresh')
        ->assertOk()
        ->assertJsonPath('data.refreshed', 0)
        ->assertJsonPath('data.warnings.0', "Insights unavailable for content {$content->id}.");

    expect(PostMetric::query()->where('content_id', $content->id)->exists())->toBeFalse();
});

test('a second press inside the cooldown is reported separately', function () {
    ['user' => $user] = analyticsRefreshFixture();

    Http::fake([
        '*INSTAGRAM_GET_IG_MEDIA_INSIGHTS*' => Http::response(analyticsInsightsResponse(10, 2, 1), 200),
    ]);

    $this->actingAs($user)->postJson('/api/v1/analytics/refresh')->assertOk();
    $this->actingAs($user)
        ->postJson('/api/v1/analytics/refresh')
        ->assertOk()
        ->assertJsonPath('data.refreshed', 0)
        ->assertJsonPath('data.cooldown', 1);
});
