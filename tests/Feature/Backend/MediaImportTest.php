<?php

use App\Models\User;
use App\Services\Media\UrlSafetyGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

function importGuard(): void
{
    app()->instance(UrlSafetyGuard::class, new UrlSafetyGuard(fn (string $host): array => ['93.184.216.34']));
}

function tinyPng(): string
{
    return (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
}

function tinyMp4(): string
{
    return "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom".str_repeat("\0", 128);
}

function importRequest(string $url, string $kind = 'image', string $mode = 'http'): array
{
    return [
        'url' => $url,
        'source_url' => $url,
        'kind' => $kind,
        'import_mode' => $mode,
    ];
}

test('a valid HTTP image is stored locally', function () {
    importGuard();
    Storage::fake('public');
    Http::fake([
        'https://example.com/photo.png' => Http::response(tinyPng(), 200, ['Content-Type' => 'image/png']),
    ]);

    $response = $this->actingAs(User::factory()->create())
        ->postJson('/api/v1/media/import', importRequest('https://example.com/photo.png'))
        ->assertCreated()
        ->assertJsonPath('data.kind', 'image')
        ->assertJsonPath('data.mime', 'image/png');

    $path = $response->json('data.path');
    expect($path)->toMatch('/^media\/[A-Z0-9]+\.png$/')
        ->and(Storage::disk('public')->exists($path))->toBeTrue()
        ->and($response->json('data.url'))->toBe('/storage/'.$path)
        ->and($response->json('data.public_url'))->toContain($path);
});

test('fake image bytes are rejected and no file is left behind', function () {
    importGuard();
    Storage::fake('public');
    Http::fake([
        'https://example.com/not-image.jpg' => Http::response('<svg></svg>', 200, ['Content-Type' => 'image/jpeg']),
    ]);

    $this->actingAs(User::factory()->create())
        ->postJson('/api/v1/media/import', importRequest('https://example.com/not-image.jpg'))
        ->assertStatus(422);

    expect(Storage::disk('public')->allFiles())->toBe([]);
});

test('an oversized image is rejected', function () {
    importGuard();
    Storage::fake('public');
    Http::fake([
        'https://example.com/huge.png' => Http::response(str_repeat('x', 10 * 1024 * 1024 + 1), 200, ['Content-Type' => 'image/png']),
    ]);

    $this->actingAs(User::factory()->create())
        ->postJson('/api/v1/media/import', importRequest('https://example.com/huge.png'))
        ->assertStatus(422);

    expect(Storage::disk('public')->allFiles())->toBe([]);
});

test('a social video is downloaded through yt-dlp and stored as MP4', function () {
    importGuard();
    Storage::fake('public');

    Process::fake(function ($process) {
        $command = $process->command;

        if (is_array($command) && str_contains((string) ($command[0] ?? ''), 'ffprobe')) {
            return Process::result("45\n");
        }

        $args = is_array($command) ? $command : [];
        $outputIndex = array_search('-o', $args, true);
        $output = $outputIndex === false ? null : ($args[$outputIndex + 1] ?? null);

        if (is_string($output)) {
            file_put_contents($output, tinyMp4());
        }

        return Process::result();
    });

    $response = $this->actingAs(User::factory()->create())
        ->postJson('/api/v1/media/import', importRequest('https://www.youtube.com/watch?v=abc', 'video', 'yt-dlp'))
        ->assertCreated()
        ->assertJsonPath('data.kind', 'video')
        ->assertJsonPath('data.mime', 'video/mp4');

    expect($response->json('data.path'))->toMatch('/^media\/[A-Z0-9]+\.mp4$/')
        ->and(Storage::disk('public')->exists($response->json('data.path')))->toBeTrue();
});

test('a failed yt-dlp download and a private URL are rejected', function () {
    importGuard();
    Storage::fake('public');
    Process::fake(['*' => Process::result('', 'ERROR: private post', 1)]);

    $this->actingAs(User::factory()->create())
        ->postJson('/api/v1/media/import', importRequest('https://www.instagram.com/reel/abc/', 'video', 'yt-dlp'))
        ->assertStatus(422);

    $this->actingAs(User::factory()->create())
        ->postJson('/api/v1/media/import', importRequest('http://127.0.0.1/secret', 'image', 'http'))
        ->assertStatus(422);
});

test('a downloaded video longer than 20 minutes is rejected', function () {
    importGuard();
    Storage::fake('public');

    Process::fake(function ($process) {
        $command = is_array($process->command) ? $process->command : [];

        if (str_contains((string) ($command[0] ?? ''), 'ffprobe')) {
            return Process::result("1500\n");
        }

        $outputIndex = array_search('-o', $command, true);

        if ($outputIndex !== false && isset($command[$outputIndex + 1])) {
            file_put_contents($command[$outputIndex + 1], tinyMp4());
        }

        return Process::result();
    });

    $this->actingAs(User::factory()->create())
        ->postJson('/api/v1/media/import', importRequest('https://www.youtube.com/watch?v=long', 'video', 'yt-dlp'))
        ->assertStatus(422);

    expect(Storage::disk('public')->allFiles())->toBe([]);
});
