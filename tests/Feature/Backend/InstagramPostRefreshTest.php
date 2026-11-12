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
        // No `force` in the request means the refresher is allowed to answer from fresh rows.
        $mock->shouldReceive('refresh')->once()->with('Aceh', false)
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

test('a forced refresh spends the Apify call even when the rows are fresh', function () {
    $user = User::factory()->create();
    InstagramAccount::factory()->for($user)->create(['location' => 'Aceh']);

    $this->mock(PostRefresher::class, function ($mock) {
        $mock->shouldReceive('refresh')->once()->with('Aceh', true)
            ->andReturn(['stored' => 10, 'warning' => null]);
    });

    $this->actingAs($user)->postJson('/api/v1/instagram-posts/refresh', ['force' => true])
        ->assertCreated()
        ->assertJsonPath('data.stored', 10);
});

test('a refresh can be narrowed to the picked province', function () {
    $user = User::factory()->create();
    InstagramAccount::factory()->for($user)->create(['location' => 'Aceh']);
    InstagramAccount::factory()->for($user)->create(['location' => 'Bali']);

    $this->mock(PostRefresher::class, function ($mock) {
        $mock->shouldReceive('refresh')->once()->with('Bali', true)
            ->andReturn(['stored' => 10, 'warning' => null]);
    });

    $this->actingAs($user)->postJson('/api/v1/instagram-posts/refresh', [
        'force' => true,
        'location' => 'Bali',
    ])
        ->assertCreated()
        ->assertJsonPath('data.stored', 10)
        ->assertJsonPath('data.provinces', ['Bali']);
});

test('a province outside the caller accounts is refused', function () {
    $user = User::factory()->create();
    InstagramAccount::factory()->for($user)->create(['location' => 'Aceh']);

    $this->mock(PostRefresher::class, fn ($mock) => $mock->shouldNotReceive('refresh'));

    $this->actingAs($user)->postJson('/api/v1/instagram-posts/refresh', ['location' => 'Bali'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('location');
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
        // Without `--force` the refresher may answer from rows that are still fresh.
        $mock->shouldReceive('refresh')->once()->with('Aceh', false)->andReturn(['stored' => 1, 'warning' => null]);
        $mock->shouldReceive('refresh')->once()->with('Bali', false)->andReturn(['stored' => 1, 'warning' => null]);
    });

    $this->artisan('instagram-posts:refresh')->assertSuccessful();
});

test('the command passes --force through to the refresher', function () {
    InstagramAccount::factory()->create(['location' => 'Aceh']);

    $this->mock(PostRefresher::class, function ($mock) {
        $mock->shouldReceive('refresh')->once()->with('Aceh', true)->andReturn(['stored' => 1, 'warning' => null]);
    });

    $this->artisan('instagram-posts:refresh', ['--force' => true])->assertSuccessful();
});
