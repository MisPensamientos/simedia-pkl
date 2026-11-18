<?php

use App\Contracts\ImageGeneration\ImageGenerationInput;
use App\Enums\ContentAspect;
use App\Enums\ImageStyle;
use App\Services\ImageGeneration\CloudflareImageGenerator;
use Illuminate\Support\Facades\Http;

function generatorPngBytes(): string
{
    $image = imagecreatetruecolor(8, 8);
    imagefilledrectangle($image, 0, 0, 7, 7, imagecolorallocate($image, 20, 120, 200));

    ob_start();
    imagepng($image);
    $bytes = (string) ob_get_clean();
    imagedestroy($image);

    return $bytes;
}

test('schnell receives one json request', function () {
    config([
        'services.image_generation.cloudflare.account_id' => 'test-account',
        'services.image_generation.cloudflare.api_token' => 'test-token',
        'services.image_generation.cloudflare.model' => '@cf/black-forest-labs/flux-1-schnell',
    ]);

    Http::fake([
        'https://api.cloudflare.com/*' => Http::response([
            'result' => ['image' => base64_encode(generatorPngBytes())],
        ], 200),
    ]);

    $image = app(CloudflareImageGenerator::class)->generate(new ImageGenerationInput(
        prompt: '[SCENE] A harbour at dawn',
        aspect: ContentAspect::Portrait,
        style: ImageStyle::Photo,
    ));

    expect($image->contents)->not->toBeEmpty();

    Http::assertSent(function ($request) {
        return str_contains($request->url(), 'flux-1-schnell')
            && str_contains((string) $request->header('Content-Type')[0], 'application/json')
            && str_contains($request->data()['prompt'], '[SCENE] A harbour at dawn')
            && isset($request->data()['steps']);
    });
});

test('the generator refuses to run without credentials', function () {
    config([
        'services.image_generation.cloudflare.account_id' => '',
        'services.image_generation.cloudflare.api_token' => '',
    ]);

    app(CloudflareImageGenerator::class)->generate(new ImageGenerationInput(
        prompt: 'A harbour',
        aspect: ContentAspect::Square,
        style: ImageStyle::Photo,
    ));
})->throws(RuntimeException::class, 'not configured');
