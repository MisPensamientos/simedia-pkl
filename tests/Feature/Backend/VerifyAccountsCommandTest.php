<?php

use App\Models\InstagramAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'services.composio.api_key' => 'test-key',
        'services.composio.base_url' => 'https://composio.test',
        'services.composio.auth_config_id' => 'auth-config-1',
        'services.composio.tool_version' => '20260915_00',
    ]);
});

test('an active provider response keeps the account connected and updates last_verified_at', function () {
    Http::fake([
        'composio.test/api/v3.1/connected_accounts/ca_active' => Http::response([
            'data' => ['id' => 'ca_active', 'status' => 'ACTIVE'],
        ]),
        'composio.test/api/v3.1/tools/execute/INSTAGRAM_GET_USER_INFO' => Http::response([
            'successful' => true,
            'data' => ['id' => '17841400001', 'username' => 'active.newsroom', 'profile_picture_url' => 'https://cdn.test/a.jpg'],
        ]),
    ]);

    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create([
        'connected_account_id' => 'ca_active',
        'ig_user_id' => '17841400001',
        'username' => 'active.newsroom',
        'status' => InstagramAccount::STATUS_CONNECTED,
        'last_verified_at' => now()->subDays(2),
    ]);
    $before = $account->last_verified_at;

    $this->artisan('accounts:verify', ['--sleep' => 0])->assertExitCode(0);

    $account->refresh();

    expect($account->status)->toBe(InstagramAccount::STATUS_CONNECTED)
        ->and($account->external_status)->toBe('ACTIVE')
        ->and($account->last_verified_at?->greaterThan($before))->toBeTrue();
});

test('a non-ACTIVE provider status marks the account disconnected and stores external_status', function () {
    Http::fake([
        'composio.test/api/v3.1/connected_accounts/ca_expired' => Http::response([
            'data' => ['id' => 'ca_expired', 'status' => 'EXPIRED'],
        ]),
    ]);

    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create([
        'connected_account_id' => 'ca_expired',
        'status' => InstagramAccount::STATUS_CONNECTED,
    ]);

    $this->artisan('accounts:verify', ['--sleep' => 0])->assertExitCode(0);

    $account->refresh();

    expect($account->status)->toBe(InstagramAccount::STATUS_DISCONNECTED)
        ->and($account->external_status)->toBe('EXPIRED');
});

test('a provider 5xx error marks the account as error and records last_error', function () {
    Http::fake([
        'composio.test/api/v3.1/connected_accounts/ca_broken' => Http::response(['message' => 'Upstream failure'], 500),
    ]);

    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create([
        'connected_account_id' => 'ca_broken',
        'status' => InstagramAccount::STATUS_CONNECTED,
    ]);

    $this->artisan('accounts:verify', ['--sleep' => 0])->assertExitCode(0);

    $account->refresh();

    expect($account->status)->toBe(InstagramAccount::STATUS_ERROR)
        ->and($account->last_error)->not->toBeNull();
});

test('superseded accounts are skipped without outbound provider requests', function () {
    Http::fake();

    $user = User::factory()->create();
    InstagramAccount::factory()->for($user)->create([
        'connected_account_id' => 'ca_old',
        'status' => InstagramAccount::STATUS_CONNECTED,
        'superseded_at' => now()->subDay(),
    ]);

    $this->artisan('accounts:verify', ['--sleep' => 0])->assertExitCode(0);

    Http::assertNothingSent();
});

test('one failing account does not stop verification of subsequent accounts', function () {
    Http::fake([
        'composio.test/api/v3.1/connected_accounts/ca_fail' => Http::response(['message' => 'Bad gateway'], 502),
        'composio.test/api/v3.1/connected_accounts/ca_ok' => Http::response([
            'data' => ['id' => 'ca_ok', 'status' => 'ACTIVE'],
        ]),
        'composio.test/api/v3.1/tools/execute/INSTAGRAM_GET_USER_INFO' => Http::response([
            'successful' => true,
            'data' => ['id' => '17841400002', 'username' => 'second.newsroom', 'profile_picture_url' => null],
        ]),
    ]);

    $user = User::factory()->create();
    $first = InstagramAccount::factory()->for($user)->create([
        'connected_account_id' => 'ca_fail',
        'status' => InstagramAccount::STATUS_CONNECTED,
        'last_verified_at' => now()->subDays(3),
    ]);
    $second = InstagramAccount::factory()->for($user)->create([
        'connected_account_id' => 'ca_ok',
        'ig_user_id' => '17841400002',
        'username' => 'second.newsroom',
        'status' => InstagramAccount::STATUS_CONNECTED,
        'last_verified_at' => now()->subDays(2),
    ]);

    $this->artisan('accounts:verify', ['--sleep' => 0])->assertExitCode(0);

    expect($first->refresh()->status)->toBe(InstagramAccount::STATUS_ERROR)
        ->and($second->refresh()->status)->toBe(InstagramAccount::STATUS_CONNECTED);

    Http::assertSent(fn ($request) => str_contains($request->url(), '/connected_accounts/ca_fail'));
    Http::assertSent(fn ($request) => str_contains($request->url(), '/connected_accounts/ca_ok'));
});

test('account and limit options narrow which accounts are verified', function () {
    Http::fake([
        'composio.test/api/v3.1/connected_accounts/*' => Http::response([
            'data' => ['id' => 'ca_any', 'status' => 'EXPIRED'],
        ]),
    ]);

    $user = User::factory()->create();
    $oldest = InstagramAccount::factory()->for($user)->create([
        'connected_account_id' => 'ca_oldest',
        'status' => InstagramAccount::STATUS_CONNECTED,
        'last_verified_at' => now()->subDays(5),
    ]);
    $newer = InstagramAccount::factory()->for($user)->create([
        'connected_account_id' => 'ca_newer',
        'status' => InstagramAccount::STATUS_CONNECTED,
        'last_verified_at' => now()->subDay(),
    ]);

    $this->artisan('accounts:verify', ['--account' => [$newer->id], '--sleep' => 0])->assertExitCode(0);

    expect($newer->refresh()->status)->toBe(InstagramAccount::STATUS_DISCONNECTED)
        ->and($oldest->refresh()->status)->toBe(InstagramAccount::STATUS_CONNECTED);

    $third = InstagramAccount::factory()->for($user)->create([
        'connected_account_id' => 'ca_never',
        'status' => InstagramAccount::STATUS_CONNECTED,
        'last_verified_at' => null,
    ]);

    $this->artisan('accounts:verify', ['--limit' => 1, '--sleep' => 0])->assertExitCode(0);

    expect($third->refresh()->status)->toBe(InstagramAccount::STATUS_DISCONNECTED)
        ->and($oldest->refresh()->status)->toBe(InstagramAccount::STATUS_CONNECTED);
});

test('a 429 stops the run and leaves both accounts untouched', function () {
    Http::fake([
        'composio.test/api/v3.1/connected_accounts/ca_first' => Http::response(['message' => 'Too many requests'], 429),
        'composio.test/api/v3.1/connected_accounts/ca_second' => Http::response([
            'data' => ['id' => 'ca_second', 'status' => 'ACTIVE'],
        ]),
    ]);

    $user = User::factory()->create();
    $first = InstagramAccount::factory()->for($user)->create([
        'connected_account_id' => 'ca_first',
        'status' => InstagramAccount::STATUS_CONNECTED,
        'last_verified_at' => now()->subDays(3),
        'last_error' => null,
    ]);
    $second = InstagramAccount::factory()->for($user)->create([
        'connected_account_id' => 'ca_second',
        'status' => InstagramAccount::STATUS_CONNECTED,
        'last_verified_at' => now()->subDays(2),
        'last_error' => null,
    ]);

    $this->artisan('accounts:verify', ['--sleep' => 0])
        ->expectsOutputToContain('Rate limited')
        ->assertExitCode(1);

    expect($first->refresh()->status)->toBe(InstagramAccount::STATUS_CONNECTED)
        ->and($first->last_error)->toBeNull()
        ->and($second->refresh()->status)->toBe(InstagramAccount::STATUS_CONNECTED)
        ->and($second->last_error)->toBeNull();

    Http::assertSent(fn ($request) => str_contains($request->url(), '/connected_accounts/ca_first'));
    Http::assertNotSent(fn ($request) => str_contains($request->url(), '/connected_accounts/ca_second'));
});
