<?php

use App\Models\User;
use App\Services\Composio\ComposioUserIdResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'services.composio.api_key' => 'test-key',
        'services.composio.base_url' => 'https://composio.test',
        'services.composio.auth_config_id' => 'auth-config-1',
        'services.composio.tool_version' => '20260915_00',
    ]);
});

test('a newly created user receives a UUID composio_user_id distinct from its numeric id', function () {
    $user = User::factory()->create();

    expect($user->composio_user_id)->toBeString()
        ->and(Str::isUuid((string) $user->composio_user_id))->toBeTrue()
        ->and($user->composio_user_id)->not->toBe((string) $user->id);
});

test('forUser returns the persisted composio_user_id and stays stable across reloads', function () {
    $user = User::factory()->create();
    $resolver = app(ComposioUserIdResolver::class);

    $first = $resolver->forUser($user);
    $reloaded = $resolver->forUser($user->fresh());

    expect($first)->toBe($user->composio_user_id)
        ->and($first)->not->toBe((string) $user->id)
        ->and($reloaded)->toBe($first);
});

test('two distinct users receive two distinct composio_user_id values', function () {
    $first = User::factory()->create();
    $second = User::factory()->create();
    $resolver = app(ComposioUserIdResolver::class);

    expect($resolver->forUser($first))->not->toBe($resolver->forUser($second));
});

test('a legacy user with numeric composio_user_id keeps its legacy identifier', function () {
    $user = User::factory()->create();
    $legacy = (string) $user->id;
    $user->forceFill(['composio_user_id' => $legacy])->save();

    $resolved = app(ComposioUserIdResolver::class)->forUser($user->fresh());

    expect($resolved)->toBe($legacy);
});

test('forUser generates and persists a UUID when a user has an empty composio_user_id', function () {
    $user = User::factory()->create();
    $user->forceFill(['composio_user_id' => null])->save();

    $resolved = app(ComposioUserIdResolver::class)->forUser($user->fresh());

    expect(Str::isUuid($resolved))->toBeTrue()
        ->and($user->fresh()->composio_user_id)->toBe($resolved);
});

test('outbound Composio requests carry composio_user_id rather than the numeric user id', function () {
    Http::fake([
        'composio.test/api/v3.1/connected_accounts/link' => Http::response([
            'data' => [
                'connected_account_id' => 'ca_uuid_1',
                'redirect_url' => 'https://composio.test/link/ca_uuid_1',
            ],
        ]),
    ]);

    $user = User::factory()->create();

    $this->actingAs($user)->postJson('/api/v1/instagram-accounts', [])
        ->assertCreated();

    Http::assertSent(function (Request $request) use ($user): bool {
        return str_contains($request->url(), '/api/v3.1/connected_accounts/link')
            && $request['user_id'] === $user->composio_user_id
            && $request['user_id'] !== (string) $user->id;
    });
});
