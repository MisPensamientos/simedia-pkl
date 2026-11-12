<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

test('an uploaded photo is stored on the media disk and answered with its url', function () {
    Storage::fake('public');

    // A real 1x1 PNG, so the `image` rule is checked against the bytes rather than the client's word.
    $file = UploadedFile::fake()->image('cover.png', 4, 5);

    $response = $this->actingAs(User::factory()->create())
        ->postJson('/api/v1/media', ['file' => $file])
        ->assertCreated();

    $url = $response->json('data.url');
    $path = $response->json('data.path');

    expect($path)->toStartWith('media/')
        ->and($url)->toContain('/storage/'.$path);
    Storage::disk('public')->assertExists($path);
});

test('a file that is not an image is refused', function () {
    Storage::fake('public');

    $this->actingAs(User::factory()->create())
        ->postJson('/api/v1/media', [
            'file' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf'),
        ])
        ->assertStatus(422);
});

test('an svg is refused, because it runs script on this origin', function () {
    Storage::fake('public');

    $this->actingAs(User::factory()->create())
        ->postJson('/api/v1/media', [
            'file' => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>'),
        ])
        ->assertStatus(422);
});

test('a guest cannot upload', function () {
    $this->postJson('/api/v1/media', ['file' => UploadedFile::fake()->image('a.png')])
        ->assertStatus(401);
});

test('a video upload is stored and answered with its kind', function () {
    Storage::fake('public');

    $file = new UploadedFile(base_path('tests/Fixtures/reel.mp4'), 'reel.mp4', 'video/mp4', null, true);

    $response = $this->actingAs(User::factory()->create())
        ->postJson('/api/v1/media', ['file' => $file])
        ->assertCreated();

    $path = $response->json('data.path');

    expect($response->json('data.kind'))->toBe('video')
        ->and($response->json('data.mime'))->toBe('video/mp4')
        ->and($path)->toStartWith('media/');

    Storage::disk('public')->assertExists($path);
});

test('a video larger than 300 MB is refused', function () {
    Storage::fake('public');

    $file = UploadedFile::fake()->create('huge.mp4', 307201, 'video/mp4');

    $this->actingAs(User::factory()->create())
        ->postJson('/api/v1/media', ['file' => $file])
        ->assertStatus(422)
        ->assertJsonValidationErrors('file');
});
