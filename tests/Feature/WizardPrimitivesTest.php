<?php

test('wizard primitives exist with english defaults', function () {
    $files = [
        'js/components/simedia/wizard/WizardTopBar.tsx',
        'js/components/simedia/wizard/WizardStepNav.tsx',
        'js/components/simedia/wizard/AutoGrowTextarea.tsx',
        'js/components/simedia/wizard/TextField.tsx',
    ];

    foreach ($files as $file) {
        expect(resource_path($file))->toBeFile();
    }

    $topBar = file_get_contents(resource_path('js/components/simedia/wizard/WizardTopBar.tsx'));

    expect($topBar)->toContain("nextLabel = 'Next'")
        ->and($topBar)->toContain("'Saving…'")
        ->and($topBar)->toContain('Prev')
        ->and($topBar)->not->toContain('Kembali')
        ->and($topBar)->not->toContain('Tutup');
});

test('wizard primitives use tokens rather than raw colors', function () {
    $files = glob(resource_path('js/components/simedia/wizard/*.tsx'));

    expect($files)->not->toBeEmpty();

    foreach ($files as $file) {
        // The template canvas is exempt: it renders white type over a photo, which is its own
        // fixed surface rather than app chrome.
        if (str_ends_with($file, 'TemplateSlide.tsx')) {
            continue;
        }

        $source = file_get_contents($file);

        expect($source)->not->toContain('text-white')
            ->and($source)->not->toContain('bg-black')
            ->and($source)->not->toContain('bg-neutral-9')
            ->and($source)->not->toContain('text-red-');
    }
});

test('the size control shows pt with a number input and slider', function () {
    $field = file_get_contents(resource_path('js/components/simedia/wizard/TextField.tsx'));

    expect($field)->toContain('<Slider')
        ->and($field)->toContain('min={range.min}')
        ->and($field)->toContain('max={range.max}')
        ->and($field)->toContain("type='number'")
        ->and($field)->toContain('Font size (pt)')
        ->and($field)->toContain('ptToTextStylePercent')
        ->and($field)->not->toContain('CaretUp')
        ->and($field)->not->toContain('textStylePx');
});
