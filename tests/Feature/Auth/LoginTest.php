<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

test('guest is redirected to login from a protected route', function () {
    $this->get('/simedia/home')->assertRedirect('/login');
});

test('login succeeds with valid credentials', function () {
    $user = User::factory()->create([
        'email' => 'demo@simedia.test',
        'password' => Hash::make('password'),
    ]);

    $this->post('/login', ['email' => 'demo@simedia.test', 'password' => 'password'])
        ->assertRedirect('/simedia/home');

    $this->assertAuthenticatedAs($user);
});

test('login fails with wrong password and keeps the email', function () {
    User::factory()->create([
        'email' => 'demo@simedia.test',
        'password' => Hash::make('password'),
    ]);

    $this->from('/login')
        ->post('/login', ['email' => 'demo@simedia.test', 'password' => 'wrong'])
        ->assertRedirect('/login')
        ->assertSessionHasErrors('email');

    $this->assertGuest();
});

test('login is rate limited after five failures', function () {
    User::factory()->create([
        'email' => 'demo@simedia.test',
        'password' => Hash::make('password'),
    ]);

    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->post('/login', ['email' => 'demo@simedia.test', 'password' => 'wrong']);
    }

    $this->post('/login', ['email' => 'demo@simedia.test', 'password' => 'password'])
        ->assertStatus(429);
});

test('logout ends the session', function () {
    $this->actingAs(User::factory()->create())->post('/logout')->assertRedirect('/login');
    $this->assertGuest();
});
