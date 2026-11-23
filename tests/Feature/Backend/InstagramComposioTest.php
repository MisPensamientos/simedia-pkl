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

    // 409, not 422: the link is valid, the provider is not finished, and the page retries it.
    $this->actingAs($user)->postJson('/api/v1/instagram-accounts/complete', [
        'connected_account_id' => 'ca_123',
    ])->assertStatus(409);

    expect(InstagramAccount::query()->count())->toBe(0);
});

test('a session survives a provider that is not ACTIVE yet, so the operator can retry', function () {
    $user = User::factory()->create();

    Http::fake([
        'composio.test/api/v3.1/connected_accounts/link' => Http::response(composioLinkSession()),
        'composio.test/api/v3.1/connected_accounts/ca_123' => Http::sequence()
            ->push(composioConnectedAccount('INITIATED'))
            ->push(composioConnectedAccount()),
        'composio.test/api/v3.1/tools/execute/INSTAGRAM_GET_USER_INFO' => Http::response(composioIdentity()),
    ]);

    $this->actingAs($user)->postJson('/api/v1/instagram-accounts', [])->assertCreated();

    // The browser came back before the provider finished; the first answer says so.
    $this->actingAs($user)->postJson('/api/v1/instagram-accounts/complete', [
        'connected_account_id' => 'ca_123',
    ])->assertStatus(409);

    expect(InstagramAccount::query()->count())->toBe(0);

    // The same reference works a moment later: the session was not spent by the failed attempt.
    $this->actingAs($user)->postJson('/api/v1/instagram-accounts/complete', [
        'connected_account_id' => 'ca_123',
    ])->assertOk();

    expect(InstagramAccount::query()->count())->toBe(1);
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

test('reconnecting an existing account asks for its setup again', function () {
    Http::fake([
        'composio.test/api/v3.1/connected_accounts/link' => Http::response(composioLinkSession()),
        'composio.test/api/v3.1/connected_accounts/ca_123' => Http::response(composioConnectedAccount()),
        'composio.test/api/v3.1/tools/execute/INSTAGRAM_GET_USER_INFO' => Http::response(composioIdentity()),
    ]);

    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create([
        'connected_account_id' => 'ca_123',
        'ig_user_id' => '17841400000',
        'location' => 'Kalimantan Selatan',
        'template_id' => 'simedia-single-mono',
        'status' => InstagramAccount::STATUS_DISCONNECTED,
    ]);

    // Reconnecting is the moment the operator reauthorises the account, so the province and the
    // template are asked again: those answers belong to the session that just ended.
    $this->actingAs($user)->postJson('/api/v1/instagram-accounts', [])->assertCreated();
    $this->actingAs($user)->postJson('/api/v1/instagram-accounts/complete', [
        'connected_account_id' => 'ca_123',
    ])->assertOk();

    $account->refresh();

    expect(InstagramAccount::query()->count())->toBe(1)
        ->and($account->status)->toBe(InstagramAccount::STATUS_CONNECTED)
        ->and($account->location)->toBeNull()
        ->and($account->template_id)->toBeNull();
});

test('a completed session accepts the reference the provider actually issued', function () {
    // Composio shows one `ca_` id in the link response and creates a different one when the page is
    // opened, so the browser comes back with an id the server never cached. Trusting the cache key
    // alone rejected every real connection with "invalid or expired" while the provider had in fact
    // authorised the account. The session is what is trusted; the reference is checked with the
    // provider instead.
    Http::fake([
        'composio.test/api/v3.1/connected_accounts/link' => Http::response(composioLinkSession()),
        'composio.test/api/v3.1/connected_accounts/ca_issued_later' => Http::response([
            'data' => ['id' => 'ca_issued_later', 'status' => 'ACTIVE', 'user_id' => ''],
        ]),
        'composio.test/api/v3.1/tools/execute/INSTAGRAM_GET_USER_INFO' => Http::response(composioIdentity()),
    ]);

    $user = User::factory()->create();

    $this->actingAs($user)->postJson('/api/v1/instagram-accounts', [])->assertCreated();

    $this->actingAs($user)->postJson('/api/v1/instagram-accounts/complete', [
        'connected_account_id' => 'ca_issued_later',
    ])->assertOk()
        ->assertJsonPath('data.connected', true);

    expect(InstagramAccount::query()->where('connected_account_id', 'ca_issued_later')->count())->toBe(1);
});

test('a session cannot be completed with a reference the provider does not know', function () {
    Http::fake([
        'composio.test/api/v3.1/connected_accounts/link' => Http::response(composioLinkSession()),
        'composio.test/api/v3.1/connected_accounts/ca_never_issued' => Http::response(['error' => 'not found'], 404),
    ]);

    $user = User::factory()->create();

    $this->actingAs($user)->postJson('/api/v1/instagram-accounts', [])->assertCreated();

    // The session exists, but the id does not resolve at the provider, so nothing is stored.
    $this->actingAs($user)->postJson('/api/v1/instagram-accounts/complete', [
        'connected_account_id' => 'ca_never_issued',
    ])->assertStatus(422);

    expect(InstagramAccount::query()->count())->toBe(0);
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

test('disconnecting still works when the provider cannot revoke the token', function () {
    // Composio answers this for Instagram: the toolkit has no programmatic revoke. Refusing to
    // disconnect locally because of it would leave the operator stuck with an account they cannot
    // remove, so the local state is the thing that must change.
    Http::fake([
        'composio.test/api/v3.1/connected_accounts/ca_123/revoke' => Http::response([
            'message' => 'Toolkit "instagram" does not support programmatic revocation',
        ], 400),
    ]);

    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create([
        'connected_account_id' => 'ca_123',
        'status' => 'connected',
    ]);

    $this->actingAs($user)->deleteJson("/api/v1/instagram-accounts/{$account->id}?revoke=1")
        ->assertOk()
        ->assertJsonPath('data.status', 'disconnected');

    $account->refresh();

    expect($account->status)->toBe('disconnected')
        // The token was not revoked, so the row must not claim it was.
        ->and($account->external_status)->not->toBe('REVOKED');
});

test('verifying a rate limited account returns 429 and does not change its status', function () {
    Http::fake([
        'composio.test/api/v3.1/connected_accounts/ca_123' => Http::response(['message' => 'Too many requests'], 429),
    ]);

    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create([
        'connected_account_id' => 'ca_123',
        'status' => InstagramAccount::STATUS_CONNECTED,
        'last_error' => null,
    ]);

    $this->actingAs($user)
        ->postJson("/api/v1/instagram-accounts/{$account->id}/verify")
        ->assertStatus(429);

    $account->refresh();

    expect($account->status)->toBe(InstagramAccount::STATUS_CONNECTED)
        ->and($account->last_error)->toBeNull();
});
