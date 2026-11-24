<?php

use App\Http\Resources\Api\V1\AccountRowResource;
use App\Http\Resources\Api\V1\InstagramAccountResource;
use App\Models\InstagramAccount;
use App\Models\User;
use App\Services\Composio\AccountAvatarMirror;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

test('ephemeral instagram cdn urls are withheld from serialized account resources', function () {
    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create([
        'profile_picture_url' => 'https://scontent-cgk1-1.cdninstagram.com/v/t51.2885-19/example.jpg?oe=expired',
    ]);

    expect($account->publicProfilePictureUrl())->toBeNull()
        ->and(AccountRowResource::make($account)->resolve()['profilePictureUrl'])->toBeNull()
        ->and(InstagramAccountResource::make($account)->resolve()['profile_picture_url'])->toBeNull();
});

test('local mirrored avatar paths are preserved in serialized account resources', function () {
    $user = User::factory()->create();
    $account = InstagramAccount::factory()->for($user)->create([
        'profile_picture_url' => '/storage/avatars/01jtestavatar.jpg',
    ]);

    expect($account->publicProfilePictureUrl())->toBe('/storage/avatars/01jtestavatar.jpg')
        ->and(AccountRowResource::make($account)->resolve()['profilePictureUrl'])->toBe('/storage/avatars/01jtestavatar.jpg')
        ->and(InstagramAccountResource::make($account)->resolve()['profile_picture_url'])->toBe('/storage/avatars/01jtestavatar.jpg');
});

test('avatar mirror saves valid external images locally and drops expired cdn urls', function () {
    Storage::fake('public');

    Http::fake([
        'https://scontent.cdninstagram.com/live.jpg' => Http::response('fake-jpeg-bytes', 200, ['Content-Type' => 'image/jpeg']),
        'https://scontent.cdninstagram.com/expired.jpg' => Http::response('Forbidden', 403),
    ]);

    $mirror = new AccountAvatarMirror;

    $stored = $mirror->mirror('https://scontent.cdninstagram.com/live.jpg');
    expect($stored)->toStartWith('/storage/avatars/')
        ->and($stored)->toEndWith('.jpg');
    Storage::disk('public')->assertExists(ltrim(str_replace('/storage/', '', (string) $stored), '/'));

    expect($mirror->mirror('https://scontent.cdninstagram.com/expired.jpg'))->toBeNull();
});
