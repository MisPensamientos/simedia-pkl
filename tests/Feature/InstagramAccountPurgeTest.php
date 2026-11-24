<?php

use App\Models\InstagramAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

test('purging a disconnected account deletes its composio session, local avatar, and database row', function () {
    Storage::fake('public');
    Storage::disk('public')->put('avatars/test-purge.jpg', 'jpeg-bytes');

    config()->set('services.composio.api_key', 'test-composio-key');
    config()->set('services.composio.base_url', 'https://backend.composio.dev');

    Http::fake([
        'https://backend.composio.dev/api/v3.1/connected_accounts/ca_purge_1' => Http::response(['deleted' => true], 200),
    ]);

    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create([
        'connected_account_id' => 'ca_purge_1',
        'status' => InstagramAccount::STATUS_DISCONNECTED,
        'profile_picture_url' => '/storage/avatars/test-purge.jpg',
    ]);

    $this->actingAs($user)
        ->deleteJson("/api/v1/instagram-accounts/{$account->id}?purge=1")
        ->assertOk()
        ->assertJsonPath('data.deleted', true)
        ->assertJsonPath('data.composio_deleted', true);

    expect(InstagramAccount::find($account->id))->toBeNull();
    Storage::disk('public')->assertMissing('avatars/test-purge.jpg');
    Http::assertSent(fn ($request) => $request->method() === 'DELETE'
        && str_ends_with($request->url(), '/api/v3.1/connected_accounts/ca_purge_1'));
});

test('purging a disconnected account succeeds idempotently when composio returns 404', function () {
    config()->set('services.composio.api_key', 'test-composio-key');
    config()->set('services.composio.base_url', 'https://backend.composio.dev');

    Http::fake([
        'https://backend.composio.dev/api/v3.1/connected_accounts/ca_missing_404' => Http::response(['error' => 'Not found'], 404),
    ]);

    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create([
        'connected_account_id' => 'ca_missing_404',
        'status' => InstagramAccount::STATUS_DISCONNECTED,
    ]);

    $this->actingAs($user)
        ->deleteJson("/api/v1/instagram-accounts/{$account->id}?purge=1")
        ->assertOk()
        ->assertJsonPath('data.deleted', true)
        ->assertJsonPath('data.composio_deleted', true);

    expect(InstagramAccount::find($account->id))->toBeNull();
});

test('purging a connected account is rejected with 409 and does not call composio', function () {
    Http::fake();

    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create([
        'connected_account_id' => 'ca_live_1',
        'status' => InstagramAccount::STATUS_CONNECTED,
    ]);

    $this->actingAs($user)
        ->deleteJson("/api/v1/instagram-accounts/{$account->id}?purge=1")
        ->assertStatus(409);

    expect(InstagramAccount::find($account->id))->not->toBeNull();
    Http::assertNothingSent();
});

test('a user cannot purge another users disconnected account', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $account = InstagramAccount::factory()->for($owner)->create([
        'status' => InstagramAccount::STATUS_DISCONNECTED,
    ]);

    $this->actingAs($other)
        ->deleteJson("/api/v1/instagram-accounts/{$account->id}?purge=1")
        ->assertNotFound();

    expect(InstagramAccount::find($account->id))->not->toBeNull();
});
