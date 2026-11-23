<?php

use App\Enums\ImageStyle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

function slideImagePngBytes(): string
{
    $image = imagecreatetruecolor(16, 16);
    $fill = imagecolorallocate($image, 36, 82, 128);
    imagefilledrectangle($image, 0, 0, 15, 15, $fill);
    ob_start();
    imagepng($image);
    $bytes = (string) ob_get_clean();
    imagedestroy($image);

    return $bytes;
}

test('a manual slide image can be generated directly without saving a draft first', function () {
    Storage::fake('public');
    config([
        'filesystems.media_disk' => 'public',
        'services.image_generation.enabled' => true,
        'services.image_generation.cloudflare.account_id' => 'acct-test',
        'services.image_generation.cloudflare.api_token' => 'token-test',
        'services.image_generation.cloudflare.model' => '@cf/black-forest-labs/flux-1-schnell',
        'services.image_generation.cloudflare.steps' => 4,
    ]);

    $capturedPrompt = null;

    Http::fake([
        'https://api.cloudflare.com/*' => function ($request) use (&$capturedPrompt) {
            $capturedPrompt = (string) ($request->data()['prompt'] ?? '');

            return Http::response(slideImagePngBytes(), 200, ['Content-Type' => 'image/png']);
        },
    ]);

    $user = User::factory()->create();

    $response = $this->actingAs($user)->postJson('/api/v1/images/generate', [
        'prompt' => 'Rain-soaked street food market in Jakarta at dusk',
        'aspect' => '4/5',
        'style' => ImageStyle::FilmNoir->value,
        'role' => 'single',
        'slide_index' => 0,
    ])->assertOk();

    $url = (string) $response->json('data.url');

    expect($url)->toContain('media/generated/')
        ->and($capturedPrompt)->toContain('Rain-soaked street food market')
        ->and($capturedPrompt)->toContain('film noir still');
});

test('direct slide image generation requires a visual prompt or slide text', function () {
    config([
        'services.image_generation.enabled' => true,
        'services.image_generation.cloudflare.account_id' => 'acct-test',
        'services.image_generation.cloudflare.api_token' => 'token-test',
        'services.image_generation.cloudflare.model' => '@cf/black-forest-labs/flux-1-schnell',
    ]);

    $user = User::factory()->create();

    $this->actingAs($user)->postJson('/api/v1/images/generate', [
        'aspect' => '4/5',
        'style' => ImageStyle::Photo->value,
    ])->assertStatus(422)
        ->assertJsonValidationErrors(['prompt']);
});

test('direct slide image generation returns 503 when the image provider is disabled', function () {
    config(['services.image_generation.enabled' => false]);

    $user = User::factory()->create();

    $this->actingAs($user)->postJson('/api/v1/images/generate', [
        'headline' => 'Harbour market opens at dawn',
        'aspect' => '4/5',
    ])->assertStatus(503);
});
