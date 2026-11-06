<?php

use App\Models\InstagramAccount;
use App\Models\User;
use App\Services\Instagram\PostRefresher;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('refresh covers the provinces the caller publishes from', function () {
    $user = User::factory()->create();
    InstagramAccount::factory()->for($user)->create(['location' => 'Aceh']);
    InstagramAccount::factory()->for(User::factory()->create())->create(['location' => 'Bali']);

    $this->mock(PostRefresher::class, function ($mock) {
        $mock->shouldReceive('refresh')->once()->with('Aceh')
            ->andReturn(['stored' => 10, 'warning' => null]);
    });

    $this->actingAs($user)->postJson('/api/v1/instagram-posts/refresh')
        ->assertCreated()
        ->assertJsonPath('data.stored', 10)
        ->assertJsonPath('data.provinces', ['Aceh']);
});

test('a warning from the refresher reaches the answer', function () {
    $user = User::factory()->create();
    InstagramAccount::factory()->for($user)->create(['location' => 'Aceh']);

    $this->mock(PostRefresher::class, fn ($mock) => $mock->shouldReceive('refresh')
        ->andReturn(['stored' => 0, 'warning' => 'Aceh: no post names a place in the province, previous rows kept.']));

    $this->actingAs($user)->postJson('/api/v1/instagram-posts/refresh')
        ->assertCreated()
        ->assertJsonPath('data.warnings.0', 'Aceh: no post names a place in the province, previous rows kept.');
});

test('an account with no province is reported, not silently skipped', function () {
    $user = User::factory()->create();
    InstagramAccount::factory()->for($user)->create(['location' => null]);

    $this->actingAs($user)->postJson('/api/v1/instagram-posts/refresh')
        ->assertStatus(422)
        ->assertJsonValidationErrors('location');
});

test('a guest cannot refresh', function () {
    $this->postJson('/api/v1/instagram-posts/refresh')->assertStatus(401);
});

test('the command refreshes every province with an account', function () {
    InstagramAccount::factory()->create(['location' => 'Aceh']);
    InstagramAccount::factory()->create(['location' => 'Bali']);

    $this->mock(PostRefresher::class, function ($mock) {
        $mock->shouldReceive('refresh')->once()->with('Aceh')->andReturn(['stored' => 1, 'warning' => null]);
        $mock->shouldReceive('refresh')->once()->with('Bali')->andReturn(['stored' => 1, 'warning' => null]);
    });

    $this->artisan('instagram-posts:refresh')->assertSuccessful();
});
