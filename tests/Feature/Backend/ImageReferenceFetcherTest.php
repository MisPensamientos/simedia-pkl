<?php

use App\Services\ImageGeneration\ImageReferenceFetcher;
use Illuminate\Support\Facades\Http;

test('the fetcher downscales a reference to the flux input limit', function () {
    $image = imagecreatetruecolor(1080, 1350);
    imagefilledrectangle($image, 0, 0, 1079, 1349, imagecolorallocate($image, 200, 100, 50));
    ob_start();
    imagepng($image);
    $bytes = (string) ob_get_clean();
    imagedestroy($image);

    Http::fake([
        'https://8.8.8.8/large.jpg' => Http::response($bytes, 200, ['Content-Type' => 'image/png']),
    ]);

    $reference = app(ImageReferenceFetcher::class)->bytes('https://8.8.8.8/large.jpg');
    $size = getimagesizefromstring((string) $reference);

    expect($size)->not->toBeFalse()
        ->and($size[0])->toBeLessThanOrEqual(512)
        ->and($size[1])->toBeLessThanOrEqual(512);
});

test('the fetcher refuses loopback and oversized images', function () {
    $fetcher = app(ImageReferenceFetcher::class);

    expect($fetcher->bytes('http://127.0.0.1/cover.jpg'))->toBeNull();

    Http::fake([
        'https://8.8.8.8/big.jpg' => Http::response(str_repeat('x', 11 * 1024 * 1024), 200, ['Content-Type' => 'image/jpeg']),
    ]);

    expect($fetcher->bytes('https://8.8.8.8/big.jpg'))->toBeNull();
});
