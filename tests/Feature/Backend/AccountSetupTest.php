<?php

use App\Models\InstagramAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/** A connected account that has just come back from the provider: no location and no template yet. */
function freshConnectedAccount(User $user): InstagramAccount
{
    return InstagramAccount::factory()->for($user)->create([
        'location' => null,
        'template_id' => null,
        'status' => InstagramAccount::STATUS_CONNECTED,
    ]);
}

test('saving the setup stores the province and the chosen template', function () {
    $user = User::factory()->create();
    $account = freshConnectedAccount($user);

    $this->actingAs($user)
        ->patchJson("/api/v1/instagram-accounts/{$account->id}/setup", [
            'location' => 'Jawa Barat',
            'template_id' => 'simedia-portal-pine',
        ])
        ->assertOk()
        ->assertJsonPath('data.location', 'Jawa Barat')
        ->assertJsonPath('data.templateId', 'simedia-portal-pine');

    $account->refresh();

    expect($account->location)->toBe('Jawa Barat')
        ->and($account->template_id)->toBe('simedia-portal-pine');
});

test('a province outside the catalogue is refused', function (string $location) {
    $user = User::factory()->create();
    $account = freshConnectedAccount($user);

    $this->actingAs($user)
        ->patchJson("/api/v1/instagram-accounts/{$account->id}/setup", [
            'location' => $location,
            'template_id' => 'simedia-portal-pine',
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors('location');

    expect($account->refresh()->location)->toBeNull();
})->with([
    'unknown' => 'Nowhere',
    'lowercase' => 'jawa barat',
    'empty' => '',
]);

test('a template outside the catalogue is refused', function () {
    $user = User::factory()->create();
    $account = freshConnectedAccount($user);

    $this->actingAs($user)
        ->patchJson("/api/v1/instagram-accounts/{$account->id}/setup", [
            'location' => 'Bali',
            'template_id' => 'template-yang-tidak-ada',
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors('template_id');

    expect($account->refresh()->template_id)->toBeNull();
});

test('another user cannot set up this account', function () {
    $account = freshConnectedAccount(User::factory()->create());

    $this->actingAs(User::factory()->create())
        ->patchJson("/api/v1/instagram-accounts/{$account->id}/setup", [
            'location' => 'Bali',
            'template_id' => 'simedia-portal-pine',
        ])
        ->assertNotFound();
});

test('a superseded duplicate cannot be set up again', function () {
    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create([
        'location' => null,
        'template_id' => null,
        'superseded_at' => now(),
    ]);

    // A losing duplicate is history; letting it be edited would revive a row the provider replaced.
    $this->actingAs($user)
        ->patchJson("/api/v1/instagram-accounts/{$account->id}/setup", [
            'location' => 'Bali',
            'template_id' => 'simedia-portal-pine',
        ])
        ->assertStatus(409);
});
