<?php

use App\Models\Content;
use App\Models\InstagramAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

test('the schedule page receives drafts, publications and accounts', function () {
    $user = User::factory()->create();
    InstagramAccount::factory()->for($user)->create();
    Content::factory()->for($user)->create();

    $this->actingAs($user)->get('/simedia/schedule')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('schedule')
            ->has('contents', 1)
            ->has('publications', 0)
            ->has('accounts', 1)
            ->has('lastDay')
        );
});

test('another user never sees this schedule', function () {
    $owner = User::factory()->create();
    Content::factory()->for($owner)->create();

    $this->actingAs(User::factory()->create())
        ->get('/simedia/schedule')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('contents', 0));
});

test('a guest is sent to the login page', function () {
    $this->get('/simedia/schedule')->assertRedirect('/login');
});
