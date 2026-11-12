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

test('every detail field shares one grey fill', function () {
    $detail = file_get_contents(resource_path('js/components/simedia/wizard/DetailStep.tsx'));
    $field = file_get_contents(resource_path('js/components/simedia/wizard/TextField.tsx'));

    expect(substr_count($detail, 'border bg-muted px-3 text-sm'))->toBe(3)
        ->and($detail)->not->toContain('bg-transparent')
        ->and($field)->toContain('bg-muted dark:bg-muted');
});


test('detail plays the selected video clip', function () {
    $detail = file_get_contents(resource_path('js/components/simedia/wizard/DetailStep.tsx'));

    expect($detail)->toContain('<video')
        ->and($detail)->toContain('controls')
        ->and($detail)->toContain('playsInline')
        ->and($detail)->toContain('clipStart')
        ->and($detail)->toContain('clipEnd')
        ->and($detail)->toContain('poster={media.coverUrl');
});
