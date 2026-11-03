<?php

use App\Models\InstagramAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

test('the accounts page receives rows shaped like AccountRow', function () {
    $user = User::factory()->create();
    InstagramAccount::factory()->for($user)->create([
        'username' => 'sample.newsroom',
        'location' => 'Jakarta',
        'template_id' => 'simedia-carousel-newsroom',
        'platform' => 'instagram',
    ]);

    $this->actingAs($user)->get('/simedia/accounts')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('accounts')
            ->has('accounts', 1)
            ->has('accounts.0', fn (Assert $row) => $row
                ->has('id')
                ->has('handle')
                ->has('username')
                ->has('location')
                ->has('templateId')
                ->has('platform')
                ->has('profilePictureUrl')
                ->has('connected')
                ->has('mockSecret')
                ->has('connectedAt')
                ->has('lastVerifiedAt')
                // The table renders the handle verbatim and the sample rows carry no `@`.
                ->where('handle', 'sample.newsroom')
                ->where('location', 'Jakarta')
                ->where('templateId', 'simedia-carousel-newsroom')
            )
        );
});

test('the accounts page only shows the signed-in owners rows', function () {
    $mine = User::factory()->create();
    InstagramAccount::factory()->for($mine)->create(['username' => 'mine']);

    $theirs = User::factory()->create();
    InstagramAccount::factory()->for($theirs)->create(['username' => 'theirs']);

    $this->actingAs($mine)->get('/simedia/accounts')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('accounts', 1)
            ->where('accounts.0.username', 'mine')
        );
});

test('flipping a connection is owner scoped and changes only that account', function () {
    $owner = User::factory()->create();
    $account = InstagramAccount::factory()->for($owner)->create(['status' => 'connected']);
    $other = InstagramAccount::factory()->for($owner)->create(['status' => 'connected']);

    $this->actingAs($owner)
        ->postJson("/api/v1/instagram-accounts/{$account->id}/connection")
        ->assertOk()
        ->assertJsonPath('data.connected', false);

    expect($account->fresh()->status)->toBe('disconnected')
        ->and($other->fresh()->status)->toBe('connected');
});

test('a user cannot flip another users account', function () {
    $account = InstagramAccount::factory()->for(User::factory()->create())->create();

    $this->actingAs(User::factory()->create())
        ->postJson("/api/v1/instagram-accounts/{$account->id}/connection")
        ->assertNotFound();
});
