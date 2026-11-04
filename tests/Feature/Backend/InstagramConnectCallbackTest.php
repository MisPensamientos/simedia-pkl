<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'services.composio.api_key' => 'test-key',
        'services.composio.base_url' => 'https://composio.test',
        'services.composio.auth_config_id' => 'auth-config-test',
    ]);
});

/**
 * Without a callback the provider ends on its own "you can close this window" screen, so the
 * browser never returns and the account is never completed. The callback has to be sent with the
 * link session, and it therefore has to be a URL the session can redirect to.
 */
test('the link session is started with the callback that returns to the accounts page', function () {
    Http::fake(['composio.test/*' => Http::response(['connected_account_id' => 'ca_1', 'redirect_url' => 'https://composio.test/link'])]);

    $this->actingAs(User::factory()->create())
        ->postJson('/api/v1/instagram-accounts', [])
        ->assertCreated();

    Http::assertSent(function ($request) {
        if (! str_contains($request->url(), '/connected_accounts/link')) {
            return false;
        }

        $callback = $request['callback_url'] ?? null;

        // Composio appends `connected_account_id` to this URL, so the page it lands on must be the
        // one that reads that parameter and completes the session.
        return is_string($callback)
            && str_ends_with(rtrim($callback, '/'), '/simedia/accounts')
            && str_starts_with($callback, 'http');
    });
});

test('a client chosen callback is rejected rather than ignored', function () {
    Http::fake();

    // The redirect target decides where the browser goes after authorising, so it is server-owned.
    $this->actingAs(User::factory()->create())
        ->postJson('/api/v1/instagram-accounts', ['callback_url' => 'https://evil.example/steal'])
        ->assertStatus(422);

    Http::assertNothingSent();
});
