<?php

use App\Services\Content\BannedPhrases;
use App\Services\Content\ContentCopyPrompt;

test('it catches the stock phrases the prompt alone did not stop', function () {
    $violations = (new BannedPhrases)->violations([
        'headline' => 'Klaim Seluruh Tuntutan Warga',
        'caption' => 'Pertemuan itu berlangsung di tengah tekanan publik.',
        'slide' => ['Pemerintah menunjukkan komitmen baru'],
    ]);

    expect($violations)->toHaveCount(3)
        ->and($violations[0])->toContain('seluruh tuntutan');
});

test('it leaves ordinary copy alone', function () {
    expect((new BannedPhrases)->violations([
        'headline' => 'Supian HK temui massa aksi',
        'caption' => 'Pertemuan berlangsung di halaman kantor dewan.',
        'slide' => ['Warga Kalimantan Selatan menunggu jadwal pemadaman.'],
    ]))->toBe([]);
});

test('a phrase inside a longer word does not count', function () {
    expect((new BannedPhrases)->violations([
        'slide' => ['Sorotannya jatuh ke anggaran kesehatan.'],
    ]))->toBe([]);
});

test('the prompt and the check share one list', function () {
    foreach (BannedPhrases::all() as $phrase) {
        expect(ContentCopyPrompt::VOICE_RULES)->toContain('"'.$phrase.'"');
    }
});
