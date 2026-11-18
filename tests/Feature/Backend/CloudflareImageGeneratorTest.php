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

test('a reference image is sent to flux 2 as multipart', function () {
    config([
        'services.image_generation.cloudflare.account_id' => 'test-account',
        'services.image_generation.cloudflare.api_token' => 'test-token',
        'services.image_generation.cloudflare.model' => '@cf/black-forest-labs/flux-2-dev',
    ]);

    Http::fake([
        'https://8.8.8.8/cover.jpg' => Http::response(generatorPngBytes(), 200, ['Content-Type' => 'image/png']),
        'https://api.cloudflare.com/*' => Http::response([
            'result' => ['image' => base64_encode(generatorPngBytes())],
        ], 200),
    ]);

    $image = app(CloudflareImageGenerator::class)->generate(new ImageGenerationInput(
        prompt: '[SCENE] A harbour at dawn',
        aspect: ContentAspect::Portrait,
        style: ImageStyle::Photo,
        referenceImageUrl: 'https://8.8.8.8/cover.jpg',
    ));

    expect($image->contents)->not->toBeEmpty();

    Http::assertSent(function ($request) {
        return str_contains($request->url(), 'flux-2-dev')
            && str_contains((string) $request->header('Content-Type')[0], 'multipart/form-data')
            && str_contains($request->body(), 'input_image_0');
    });
});

test('a text-only prompt still uses multipart and keeps the subject block', function () {
    config([
        'services.image_generation.cloudflare.account_id' => 'test-account',
        'services.image_generation.cloudflare.api_token' => 'test-token',
        'services.image_generation.cloudflare.model' => '@cf/black-forest-labs/flux-2-dev',
    ]);

    Http::fake([
        'https://api.cloudflare.com/*' => Http::response([
            'result' => ['image' => base64_encode(generatorPngBytes())],
        ], 200),
    ]);

    app(CloudflareImageGenerator::class)->generate(new ImageGenerationInput(
        prompt: "[SCENE] A harbour at dawn\n[SUBJECT]\nSUBJECT-MARKER never a front-facing face",
        aspect: ContentAspect::Portrait,
        style: ImageStyle::Photo,
    ));

    Http::assertSent(function ($request) {
        return str_contains((string) $request->header('Content-Type')[0], 'multipart/form-data')
            && str_contains($request->body(), 'SUBJECT-MARKER');
    });
});

test('a missing reference falls back to a text-only multipart request', function () {
    config([
        'services.image_generation.cloudflare.account_id' => 'test-account',
        'services.image_generation.cloudflare.api_token' => 'test-token',
        'services.image_generation.cloudflare.model' => '@cf/black-forest-labs/flux-2-dev',
    ]);

    Http::fake([
        'https://8.8.8.8/gone.jpg' => Http::response('', 404),
        'https://api.cloudflare.com/*' => Http::response([
            'result' => ['image' => base64_encode(generatorPngBytes())],
        ], 200),
    ]);

    app(CloudflareImageGenerator::class)->generate(new ImageGenerationInput(
        prompt: '[SCENE] A harbour at dawn',
        aspect: ContentAspect::Portrait,
        style: ImageStyle::Photo,
        referenceImageUrl: 'https://8.8.8.8/gone.jpg',
    ));

    Http::assertSent(fn ($request) => str_contains($request->url(), 'flux-2-dev')
        && ! str_contains($request->body(), 'input_image_0'));
});
