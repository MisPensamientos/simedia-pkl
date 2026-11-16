<?php

use App\Models\InstagramAccount;
use App\Models\InstagramPost;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('the create page ships stored posts for the caller accounts', function () {
    $user = User::factory()->create();
    InstagramAccount::factory()->for($user)->create(['location' => 'Aceh']);
    InstagramPost::factory()->create(['location' => 'Aceh']);
    InstagramPost::factory()->create(['location' => 'Bali']);

    $this->actingAs($user)->getJson('/api/v1/create-data')
        ->assertOk()
        ->assertJsonCount(1, 'data.instagramPosts')
        ->assertJsonPath('data.instagramPosts.0.location', 'Aceh');
});

test('posts are ordered by engagement', function () {
    $user = User::factory()->create();
    InstagramAccount::factory()->for($user)->create(['location' => 'Aceh']);
    InstagramPost::factory()->create(['location' => 'Aceh', 'likes' => 10, 'comments' => 1]);
    InstagramPost::factory()->create(['location' => 'Aceh', 'likes' => 900, 'comments' => 5]);

    $this->actingAs($user)->getJson('/api/v1/create-data')
        ->assertOk()
        ->assertJsonPath('data.instagramPosts.0.likes', 900);
});

test('a user with no account province receives no posts', function () {
    $user = User::factory()->create();
    InstagramPost::factory()->create(['location' => 'Aceh']);

    $this->actingAs($user)->getJson('/api/v1/create-data')
        ->assertOk()
        ->assertJsonCount(0, 'data.instagramPosts');
});

test('the picker filters posts by the account province and the static catalogue is gone', function () {
    $picker = file_get_contents(resource_path('js/components/simedia/create/CreatePickDialog.tsx'));
    $source = file_get_contents(resource_path('js/components/simedia/create/CreateSourceDialog.tsx'));

    expect($picker)->toContain('post.location === location')
        ->and($picker)->toContain('location, async: true')
        ->and($source)->toContain('From Instagram')
        ->and(file_exists(resource_path('js/configs/instagram-posts.ts')))->toBeFalse();
});

test('the picker gets a same-origin preview and the classifier verdict', function () {
    $user = User::factory()->create();
    InstagramAccount::factory()->for($user)->create(['location' => 'Aceh']);
    InstagramPost::factory()->create([
        'location' => 'Aceh',
        'image_urls' => [
            'https://simedia.narvia.web.id/storage/media/instagram/a.jpg',
            'https://cdn.example.test/remote.jpg',
        ],
        'usable' => true,
    ]);

    $this->actingAs($user)->getJson('/api/v1/create-data')
        ->assertOk()
        ->assertJsonPath('data.instagramPosts.0.image_urls.0', 'https://simedia.narvia.web.id/storage/media/instagram/a.jpg')
        ->assertJsonPath('data.instagramPosts.0.preview_urls.0', '/storage/media/instagram/a.jpg')
        ->assertJsonPath('data.instagramPosts.0.preview_urls.1', 'https://cdn.example.test/remote.jpg')
        ->assertJsonPath('data.instagramPosts.0.usable', true);
});

test('the picker uses the preview path and shows the verdict as a status line', function () {
    $picker = file_get_contents(resource_path('js/components/simedia/create/CreatePickDialog.tsx'));
    $card = file_get_contents(resource_path('js/components/simedia/reference/ReferenceCard.tsx'));

    expect($picker)->toContain('preview_urls[0] ?? post.image_urls[0]')
        ->and($card)->toContain('Good reference')
        ->and($card)->toContain('Not recommended')
        ->and($card)->toContain('CheckCircleIcon')
        ->and($card)->toContain('WarningCircleIcon')
        ->and($card)->toContain('bg-brand text-brand-foreground')
        ->and($card)->toContain('bg-destructive text-destructive-foreground')
        ->and($card)->toContain('text-white')
        ->and($card)->not->toContain('rounded-full px-2 py-1 text-xs font-medium');
});

test('a refresh warning is not painted as a request error', function () {
    $picker = file_get_contents(resource_path('js/components/simedia/create/CreatePickDialog.tsx'));

    expect($picker)->toContain('refreshNotice')
        ->and($picker)->toContain('refreshError')
        ->and($picker)->toContain('InfoIcon')
        ->and($picker)->toContain("role='status'")
        ->and($picker)->toContain('text-muted-foreground');
});

test('the post refresh uses the queued status endpoint', function () {
    $picker = file_get_contents(resource_path('js/components/simedia/create/CreatePickDialog.tsx'));

    expect($picker)->toContain('async: true')
        ->and($picker)->toContain('status_url')
        ->and($picker)->toContain('60_000')
        ->and($picker)->toContain('1_500')
        ->and($picker)->toContain("status.status === 'done'");
});

test('reference cards open the publisher in a new tab', function () {
    $picker = file_get_contents(resource_path('js/components/simedia/create/CreatePickDialog.tsx'));
    $card = file_get_contents(resource_path('js/components/simedia/reference/ReferenceCard.tsx'));

    expect($picker)->toContain('https://www.instagram.com/p/')
        ->and($card)->toContain('ArrowSquareOutIcon')
        ->and($card)->toContain("target='_blank'")
        ->and($card)->toContain("rel='noopener noreferrer'")
        ->and($card)->toContain("'Open article in a new tab'")
        ->and($card)->toContain("'Open post on Instagram'");
});
