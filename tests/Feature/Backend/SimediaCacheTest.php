<?php

use App\Models\Template;
use App\Models\User;
use App\Services\Analytics\PublicationInsightRefresher;
use App\Services\Cache\SimediaCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;

uses(RefreshDatabase::class);

beforeEach(fn () => Cache::flush());

function cacheTemplateConfig(): array
{
    return [
        'frames' => ['cover' => null, 'content' => null, 'cta' => null],
        'colors' => ['accent' => '#22aa88'],
        'layout' => ['verticalAlign' => 'bottom', 'textAlign' => 'left', 'paddingX' => 8, 'paddingY' => 12],
        'slots' => ['category' => true, 'headline' => true, 'opening' => true, 'handle' => true, 'source' => false],
    ];
}

test('sync version increments from zero', function () {
    $user = User::factory()->create();
    $cache = app(SimediaCache::class);

    expect($cache->syncVersion($user->id))->toBe(0)
        ->and($cache->bumpSyncVersion($user->id))->toBe(1)
        ->and($cache->bumpSyncVersion($user->id))->toBe(2)
        ->and($cache->syncVersion($user->id))->toBe(2);
});

test('the template list cache is invalidated by create, update, and delete', function () {
    $user = User::factory()->create();
    $cache = app(SimediaCache::class);

    $cache->templates($user->id);
    expect(Cache::has($cache->templatesKey($user->id)))->toBeTrue();

    $created = $this->actingAs($user)->postJson('/api/v1/templates', [
        'name' => 'Cached template',
        'config' => cacheTemplateConfig(),
    ])->assertCreated()->json('data');

    expect(Cache::has($cache->templatesKey($user->id)))->toBeFalse();

    $cache->templates($user->id);
    $this->actingAs($user)->patchJson('/api/v1/templates/'.$created['id'], [
        'name' => 'Renamed template',
        'config' => cacheTemplateConfig(),
    ])->assertOk();
    expect(Cache::has($cache->templatesKey($user->id)))->toBeFalse();

    $cache->templates($user->id);
    $this->actingAs($user)->deleteJson('/api/v1/templates/'.$created['id'])->assertOk();
    expect(Cache::has($cache->templatesKey($user->id)))->toBeFalse()
        ->and(Template::query()->count())->toBe(0);
});

test('analytics aggregations are cached and refresh clears them', function () {
    $user = User::factory()->create();
    $cache = app(SimediaCache::class);

    $this->actingAs($user)->get('/simedia/analytics')->assertOk();
    $key = $cache->analyticsKey($user->id, now('Asia/Makassar')->toDateString());

    expect(Cache::has($key))->toBeTrue();

    $refresher = Mockery::mock(PublicationInsightRefresher::class);
    $refresher->shouldReceive('refresh')->once()->andReturn([]);
    $this->app->instance(PublicationInsightRefresher::class, $refresher);

    $this->actingAs($user)->postJson('/api/v1/analytics/refresh')->assertOk();

    expect(Cache::has($key))->toBeFalse();
});

test('the sync version endpoint answers the caller version without a page load', function () {
    $user = User::factory()->create();
    $cache = app(SimediaCache::class);
    $cache->bumpSyncVersion($user->id);
    $cache->bumpSyncVersion($user->id);

    $this->actingAs($user)->getJson('/api/v1/sync-version')
        ->assertOk()
        ->assertJsonPath('data.version', 2);
});
