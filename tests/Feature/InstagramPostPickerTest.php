<?php

use App\Models\InstagramAccount;
use App\Models\InstagramPost;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

test('the create page ships stored posts for the caller accounts', function () {
    $user = User::factory()->create();
    InstagramAccount::factory()->for($user)->create(['location' => 'Aceh']);
    InstagramPost::factory()->create(['location' => 'Aceh']);
    InstagramPost::factory()->create(['location' => 'Bali']);

    $this->actingAs($user)->get('/simedia/content/create')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('instagramPosts', 1)
            ->where('instagramPosts.0.location', 'Aceh'));
});

test('posts are ordered by engagement', function () {
    $user = User::factory()->create();
    InstagramAccount::factory()->for($user)->create(['location' => 'Aceh']);
    InstagramPost::factory()->create(['location' => 'Aceh', 'likes' => 10, 'comments' => 1]);
    InstagramPost::factory()->create(['location' => 'Aceh', 'likes' => 900, 'comments' => 5]);

    $this->actingAs($user)->get('/simedia/content/create')
        ->assertInertia(fn (Assert $page) => $page->where('instagramPosts.0.likes', 900));
});

test('a user with no account province receives no posts', function () {
    $user = User::factory()->create();
    InstagramPost::factory()->create(['location' => 'Aceh']);

    $this->actingAs($user)->get('/simedia/content/create')
        ->assertInertia(fn (Assert $page) => $page->has('instagramPosts', 0));
});

test('the picker filters posts by the account province and the static catalogue is gone', function () {
    $picker = file_get_contents(resource_path('js/components/simedia/create/CreatePickDialog.tsx'));
    $source = file_get_contents(resource_path('js/components/simedia/create/CreateSourceDialog.tsx'));

    expect($picker)->toContain('post.location === location')
        ->and($source)->toContain("selected === 'news' ?")
        ->and(file_exists(resource_path('js/configs/instagram-posts.ts')))->toBeFalse();
});
