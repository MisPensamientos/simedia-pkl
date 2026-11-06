<?php

use App\Models\InstagramPost;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('a post is identified by its location and short code', function () {
    $post = InstagramPost::factory()->create(['location' => 'Aceh', 'short_code' => 'ABC123']);

    expect($post->fresh()->hashtags)->toBeArray()
        ->and(fn () => InstagramPost::factory()->create(['location' => 'Aceh', 'short_code' => 'ABC123']))
        ->toThrow(UniqueConstraintViolationException::class);
});

test('the same short code may exist in two provinces', function () {
    InstagramPost::factory()->create(['location' => 'Aceh', 'short_code' => 'ABC123']);
    InstagramPost::factory()->create(['location' => 'Bali', 'short_code' => 'ABC123']);

    expect(InstagramPost::count())->toBe(2);
});
