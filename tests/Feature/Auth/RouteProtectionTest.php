<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('authenticated user reaches the dashboard page', function () {
    $this->actingAs(User::factory()->create())
        ->get('/narvia/home')
        ->assertOk()
        ->assertSee('data-page', false);
});

test('protected routes keep the intended destination', function () {
    $this->get('/narvia/content')->assertRedirect('/login');

    expect(session('url.intended'))->toContain('/narvia/content');
});
