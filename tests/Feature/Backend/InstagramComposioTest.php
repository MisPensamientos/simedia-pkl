<?php

use App\Models\InstagramAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

/**
 * Account connection through Composio.
 *
 * Every outbound call is faked. What matters here is the local contract: which session is trusted,
 * which identity wins, and that a failed provider never leaves a row claiming it is connected.
 */
beforeEach(function () {
    config([
        'services.composio.api_key' => 'test-key',
        'services.composio.base_url' => 'https://composio.test',
        'services.composio.auth_config_id' => 'auth-config-1',
        'services.composio.tool_version' => '20260915_00',
    ]);
});

function composioLinkSession(string $reference = 'ca_123'): array
{
    return ['data' => ['connected_account_id' => $reference, 'redirect_url' => 'https://composio.test/link/'.$reference]];
}

function composioConnectedAccount(string $status = 'ACTIVE'): array
{
    return ['data' => ['id' => 'ca_123', 'status' => $status]];
}

function composioIdentity(string $igUserId = '17841400000', string $username = 'sample.newsroom'): array
{
    return ['successful' => true, 'data' => ['id' => $igUserId, 'username' => $username, 'profile_picture_url' => 'https://cdn.test/a.jpg']];
}

test('connecting returns a redirect url and does not create a row yet', function () {
    Http::fake([
        'composio.test/api/v3.1/connected_accounts/link' => Http::response(composioLinkSession()),
    ]);

    $user = User::factory()->create();

    $this->actingAs($user)->postJson('/api/v1/instagram-accounts', [])
        ->assertCreated()
        ->assertJsonPath('data.connected_account_id', 'ca_123')
        ->assertJsonPath('data.redirect_url', 'https://composio.test/link/ca_123');

    expect(InstagramAccount::query()->count())->toBe(0);
});

test('completing a session stores the identity the provider reports', function () {
    Http::fake([
        'composio.test/api/v3.1/connected_accounts/link' => Http::response(composioLinkSession()),
        'composio.test/api/v3.1/connected_accounts/ca_123' => Http::response(composioConnectedAccount()),
        'composio.test/api/v3.1/tools/execute/INSTAGRAM_GET_USER_INFO' => Http::response(composioIdentity()),
    ]);

    $user = User::factory()->create();

    $this->actingAs($user)->postJson('/api/v1/instagram-accounts', [])->assertCreated();

    $this->actingAs($user)->postJson('/api/v1/instagram-accounts/complete', [
        'connected_account_id' => 'ca_123',
    ])->assertOk()
        ->assertJsonPath('data.handle', 'sample.newsroom')
        ->assertJsonPath('data.connected', true)
        ->assertJsonPath('data.ig_user_id', '17841400000');

    expect(InstagramAccount::query()->count())->toBe(1);
});

test('completing an unknown or expired session is refused', function () {
    Http::fake();

    $user = User::factory()->create();

    $this->actingAs($user)->postJson('/api/v1/instagram-accounts/complete', [
        'connected_account_id' => 'ca_never_issued',
    ])->assertStatus(422);
});

test('a session that is not ACTIVE does not connect the account', function () {
    Http::fake([
        'composio.test/api/v3.1/connected_accounts/link' => Http::response(composioLinkSession()),
        'composio.test/api/v3.1/connected_accounts/ca_123' => Http::response(composioConnectedAccount('PENDING')),
    ]);

    $user = User::factory()->create();

    $this->actingAs($user)->postJson('/api/v1/instagram-accounts', [])->assertCreated();

    $this->actingAs($user)->postJson('/api/v1/instagram-accounts/complete', [
        'connected_account_id' => 'ca_123',
    ])->assertStatus(422);

    expect(InstagramAccount::query()->count())->toBe(0);
});

test('a second completion for the same identity reuses the row instead of duplicating it', function () {
    Http::fake([
        'composio.test/api/v3.1/connected_accounts/link' => Http::response(composioLinkSession()),
        'composio.test/api/v3.1/connected_accounts/ca_123' => Http::response(composioConnectedAccount()),
        'composio.test/api/v3.1/tools/execute/INSTAGRAM_GET_USER_INFO' => Http::response(composioIdentity()),
    ]);

    $user = User::factory()->create();

    foreach ([1, 2] as $round) {
        $this->actingAs($user)->postJson('/api/v1/instagram-accounts', [])->assertCreated();
        $this->actingAs($user)->postJson('/api/v1/instagram-accounts/complete', [
            'connected_account_id' => 'ca_123',
        ])->assertOk();
    }

    expect(InstagramAccount::query()->count())->toBe(1);
});

test('verify marks an account as an error when the provider refuses', function () {
    Http::fake([
        'composio.test/api/v3.1/connected_accounts/*' => Http::response(['error' => 'boom'], 500),
    ]);

    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create([
        'connected_account_id' => 'ca_123',
        'status' => 'connected',
    ]);

    $this->actingAs($user)->postJson("/api/v1/instagram-accounts/{$account->id}/verify")
        ->assertOk()
        ->assertJsonPath('data.status', 'error');

    expect($account->refresh()->status)->toBe('error')
        ->and($account->last_error)->not->toBeNull();
});

test('disconnecting clears the connection and can revoke it at the provider', function () {
    Http::fake([
        'composio.test/api/v3.1/connected_accounts/ca_123/revoke' => Http::response(['data' => ['ok' => true]]),
    ]);

    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create([
        'connected_account_id' => 'ca_123',
        'status' => 'connected',
    ]);

    $this->actingAs($user)->deleteJson("/api/v1/instagram-accounts/{$account->id}?revoke=1")
        ->assertOk();

    expect($account->refresh()->status)->toBe('disconnected');

    Http::assertSent(fn ($request): bool => str_contains($request->url(), 'ca_123/revoke'));
});

test('another user cannot touch this account', function () {
    Http::fake();

    $account = InstagramAccount::factory()->for(User::factory()->create())->create([
        'connected_account_id' => 'ca_123',
    ]);

    $this->actingAs(User::factory()->create())
        ->postJson("/api/v1/instagram-accounts/{$account->id}/verify")
        ->assertNotFound();

    $this->actingAs(User::factory()->create())
        ->deleteJson("/api/v1/instagram-accounts/{$account->id}")
        ->assertNotFound();
});

test('a missing composio key refuses the request instead of pretending', function () {
    config(['services.composio.api_key' => null]);
    Http::fake();

    $user = User::factory()->create();

    $this->actingAs($user)->postJson('/api/v1/instagram-accounts', [])
        ->assertStatus(422);

    Http::assertNothingSent();
});
