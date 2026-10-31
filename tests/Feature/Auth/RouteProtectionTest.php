<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('authenticated user reaches the dashboard page', function () {
    $this->actingAs(User::factory()->create())
        ->get('/simedia/home')
        ->assertOk()
        ->assertSee('data-page', false);
});

test('protected routes keep the intended destination', function () {
    $this->get('/simedia/content')->assertRedirect('/login');

    expect(session('url.intended'))->toContain('/simedia/content');
});
