<?php

use App\Enums\Stance;
use App\Services\Content\TextUniqueness;
use App\Services\Sentiment\StancePrompt;

test('each stance argues its own thesis', function () {
    $pro = StancePrompt::system(Stance::Pro);
    $contra = StancePrompt::system(Stance::Contra);

    expect($pro)->toContain('Thesis you defend')
        ->and($pro)->toContain('Argue, never celebrate')
        ->and($pro)->not->toContain('Thesis you reject')
        ->and($contra)->toContain('Thesis you reject')
        ->and($contra)->toContain('Attack the claim, never the person')
        ->and($contra)->not->toContain('Thesis you defend');
});

test('the two stances do not share their argument moves', function () {
    $pro = StancePrompt::system(Stance::Pro);
    $contra = StancePrompt::system(Stance::Contra);

    expect($pro)->toContain('Who gains from it')
        ->and($contra)->toContain('who carries the cost')
        ->and($pro)->not->toContain('who carries the cost')
        ->and($contra)->not->toContain('Who gains from it');
});

test('both stances carry the same evidence contract', function () {
    foreach ([Stance::Pro, Stance::Contra] as $stance) {
        expect(StancePrompt::system($stance))
            ->toContain('You may not invent a fact, number, quote, event, or source')
            ->toContain('Separate judgement from fact.')
            ->toContain('name at least one entity the source names')
            ->toContain('Stay on the claim in `story.claim`')
            ->toContain('berbagai aspirasi')
            ->toContain('seluruh tuntutan');
    }
});

test('the drift guard only fires when most slides name nobody from the source', function () {
    $guard = new TextUniqueness;
    $source = 'Ketua DPRD Kalimantan Selatan, Supian HK, menemui massa aksi. Anggaran Rp180 miliar dibahas.';

    expect($guard->driftViolations(['Supian HK menampung aspirasi.', 'Anggaran Rp180 miliar dibahas.'], $source))->toBe([])
        ->and($guard->driftViolations(['Warga menuntut janji itu dibayar.', 'Semua pihak harus terbuka.'], $source))->toHaveCount(1)
        ->and($guard->driftViolations(['Warga menuntut janji itu dibayar.', 'Supian HK hadir.'], $source))->toBe([])
        ->and($guard->driftViolations(['Warga menuntut janji itu dibayar.'], $source))->toBe([]);
});
