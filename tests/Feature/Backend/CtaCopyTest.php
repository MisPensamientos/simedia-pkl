<?php

use App\Enums\Stance;
use App\Services\Ai\RiverTextGenerator;
use App\Services\Content\CtaCopy;
use App\Services\Sentiment\StancePrompt;

test('the CTA accepts engagement that points at this post or account', function (string $body) {
    expect(fn () => CtaCopy::validate($body))->not->toThrow(RuntimeException::class);
})->with([
    'Sukai postingan ini.',
    'Tinggalkan komentar.',
    'Bagikan postingan ini.',
    'Bagikan konten ini.',
    'Ikuti akun ini.',
    'Sukai, komentari, bagikan postingan ini, dan ikuti akun ini.',
]);

test('the CTA rejects invitations that point elsewhere', function (string $body) {
    expect(fn () => CtaCopy::validate($body))->toThrow(RuntimeException::class);
})->with([
    'Simak terus kabar terbaru Timnas Futsal Indonesia.',
    'Simak terus kabar dari akun ini.',
    'Simak informasi terbaru dari akun ini.',
    'Simak informasi selengkapnya di artikel Kompas.',
    'Baca artikel Kompas untuk informasi lengkap.',
    'Simak berita selengkapnya di sumber.',
    'Kunjungi artikel aslinya.',
    'Bagikan ke akun lain.',
    'Ikuti @akunlain.',
    'Kunjungi tautan di bio.',
    'Baca selengkapnya.',
    'Sukai postingan di https://example.test.',
    'Ikuti akun ini dan baca selengkapnya.',
    'Tanpa ajakan.',
]);

test('the CTA rejects the source publication passed by the content', function () {
    expect(fn () => CtaCopy::validate('Ikuti akun ini di Kompas.', 'Kompas'))
        ->toThrow(RuntimeException::class);
});

test('every content prompt carries the same CTA contract', function () {
    $prompt = new ReflectionMethod(RiverTextGenerator::class, 'systemPrompt');
    $default = $prompt->invoke(app(RiverTextGenerator::class));
    $stance = StancePrompt::system(Stance::Pro);

    foreach ([$default, $stance] as $copy) {
        expect($copy)->toContain('share this post')
            ->and($copy)->toContain('Never write "simak terus"')
            ->and($copy)->toContain('Never write "simak terus", "simak informasi", or "baca selengkapnya"')
            ->and($copy)->toContain('Never point to another account')
            ->and($copy)->toContain('Never repeat the account handle')
            ->and($copy)->toContain('Never name the source publication');

    }
});
