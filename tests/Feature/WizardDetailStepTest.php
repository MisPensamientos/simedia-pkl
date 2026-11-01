<?php

test('detail step splits canvas and a scrolling editor column', function () {
    $file = file_get_contents(resource_path('js/components/simedia/wizard/DetailStep.tsx'));

    expect($file)->toContain('w-[274px]')
        ->and($file)->toContain('overflow-y-auto')
        ->and($file)->toContain('TemplateSlide')
        ->and($file)->toContain('TextField');
});

test('detail step places the size slider inside every copy field', function () {
    $file = file_get_contents(resource_path('js/components/simedia/wizard/DetailStep.tsx'));

    // Every call passes its own percent value, so sizing lives with the copy it controls.
    expect(substr_count($file, 'onPercentChange'))->toBeGreaterThanOrEqual(5)
        ->and($file)->not->toContain('TextSizeStepper')
        ->and($file)->not->toContain('pxToTextStylePercent');
});

test('detail step copy is english', function () {
    $file = file_get_contents(resource_path('js/components/simedia/wizard/DetailStep.tsx'));

    foreach (['Teks', 'Sampul', 'Penutup', 'Judul', 'Simpan', 'Kembali'] as $indonesian) {
        expect($file)->not->toContain("'{$indonesian}'");
    }
});

test('template canvas uses template tokens and english defaults', function () {
    $file = file_get_contents(resource_path('js/components/simedia/wizard/TemplateSlide.tsx'));

    // The badge and footer are outlined in white ink; the accent token now lives in app.css and is
    // no longer referenced by the canvas component itself.
    expect($file)->toContain('var(--template-ink)')
        ->and($file)->toContain('var(--template-canvas)')
        ->and($file)->toContain("'NEWS'")
        ->and($file)->not->toContain('BERITA')
        ->and($file)->not->toContain('Baca selengkapnya');
});
