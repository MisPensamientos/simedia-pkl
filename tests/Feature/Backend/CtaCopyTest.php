<?php

use App\Enums\Stance;
use App\Services\Content\ContentCopyPrompt;
use App\Services\Content\CtaCopy;
use App\Services\Sentiment\StancePrompt;

test('the closing copy accepts a factual conclusion without an engagement ask', function (string $body) {
    expect(fn () => CtaCopy::validate($body))->not->toThrow(RuntimeException::class);
})->with([
    'Keputusan ini menutup polemik yang panjang.',
    'Program ini menjadi titik balik bagi desa.',
    'Warga kini memiliki akses air bersih sepanjang tahun.',
]);

test('the closing copy rejects links, sources, and engagement asks', function (string $body) {
    expect(fn () => CtaCopy::validate($body))->toThrow(RuntimeException::class);
})->with([
    'Simak terus kabar terbaru Timnas Futsal Indonesia.',
    'Simak informasi selengkapnya di artikel Kompas.',
    'Baca artikel Kompas untuk informasi lengkap.',
    'Kunjungi artikel aslinya.',
    'Ikuti akun ini untuk update berikutnya.',
    'Bagikan postingan ini ke temanmu.',
    'Sukai dan komentari postingan ini.',
    'Kunjungi tautan di bio.',
    'Sukai postingan di https://example.test.',
    'Ikuti @akunlain.',
    '   ',
]);

test('the closing copy rejects a hanging clause and a subjectless opening', function (string $body) {
    expect(fn () => CtaCopy::validate($body))->toThrow(RuntimeException::class);
})->with([
    'Pemerintah menegaskan dukungan terhadap rencana yang',
    'Kesepakatan itu baru akan dibahas dalam',
    'Ini menutup polemik yang panjang.',
    'Hal tersebut menjadi titik balik bagi desa.',
]);

test('the closing contract teaches the model how to end the story', function () {
    expect(CtaCopy::PROMPT_RULES)
        ->toContain('Never end the closing text on a hanging clause')
        ->toContain('Correct closing text')
        ->toContain('Wrong closing text');
});

test('the closing copy rejects the source publication passed by the content', function () {
    expect(fn () => CtaCopy::validate('Warga menantikan keputusan lanjutan dari Kompas.', 'Kompas'))
        ->toThrow(RuntimeException::class);
});

test('the closing copy does not false-positive on common Indonesian words that share a publisher name', function () {
    expect(fn () => CtaCopy::validate('Kerja sama antara kedua pihak mulai berlaku tahun depan.', 'Antara'))
        ->not->toThrow(RuntimeException::class);
    expect(fn () => CtaCopy::validate('Suara warga pesisir menjadi penentu arah kebijakan baru.', 'Suara'))
        ->not->toThrow(RuntimeException::class);
    expect(fn () => CtaCopy::validate('Laporan Antara News menegaskan target baru pemerintah.', 'Antara'))
        ->toThrow(RuntimeException::class);
});

test('every content prompt carries the closing-slide contract', function () {
    $default = ContentCopyPrompt::system();
    $stance = StancePrompt::system(Stance::Pro);

    foreach ([$default, $stance] as $copy) {
        expect($copy)->toContain('non-empty conclusion title')
            ->and($copy)->toContain('non-empty closing text')
            ->and($copy)->toContain('Simpan & Bagikan')
            ->and($copy)->toContain('Never point to another account')
            ->and($copy)->toContain('Never name the source publication');
    }
});
