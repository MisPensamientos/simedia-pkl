<?php

test('ui primitives are present', function () {
    $files = glob(resource_path('js/components/ui/*.tsx'));

    expect(count($files))->toBeGreaterThanOrEqual(19);
});

test('simedia compositions export the five components', function () {
    $file = file_get_contents(resource_path('js/components/simedia/SimediaUi.tsx'));

    foreach (['SimediaPageHeader', 'SimediaSection', 'SimediaErrorBanner', 'SimediaEmptyState', 'SimediaBadgeRow'] as $name) {
        expect($file)->toContain("export const {$name}");
    }
});

test('compositions carry no indonesian copy', function () {
    $file = file_get_contents(resource_path('js/components/simedia/SimediaUi.tsx'));

    expect($file)->not->toContain('Terjadi kesalahan')
        ->and($file)->not->toContain('Modul belum tersedia');
});
