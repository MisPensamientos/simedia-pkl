<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * The message a missing provider key produces reaches the operator's screen, so it names what the
 * person is trying to do rather than the environment variable an operator would have to go and set.
 */
test('an unconfigured composio key answers with a sentence the operator can act on', function () {
    config(['services.composio.api_key' => null]);

    $response = $this->actingAs(User::factory()->create())
        ->postJson('/api/v1/instagram-accounts', [])
        ->assertStatus(422);

    $message = (string) collect($response->json('errors'))->flatten()->first();

    expect($message)->toContain('not configured on this server')
        ->and($message)->not->toContain('COMPOSIO_API_KEY')
        ->and($message)->not->toContain('env');
});
