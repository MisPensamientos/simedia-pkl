<?php

test('media step composes upload and crop screens', function () {
    $step = file_get_contents(resource_path('js/components/simedia/wizard/MediaStep.tsx'));

    expect($step)->toContain('MediaUpload')
        ->and($step)->toContain('MediaCropScreen')
        ->and($step)->toContain("mediaStage === 'upload'");
});

test('media step copy is english', function () {
    $files = [
        'js/components/simedia/wizard/MediaUpload.tsx',
        'js/components/simedia/wizard/MediaCropScreen.tsx',
        'js/components/simedia/wizard/MediaStep.tsx',
    ];

    foreach ($files as $file) {
        $source = file_get_contents(resource_path($file));

        foreach (['Seret foto', 'Pilih foto', 'Pangkas', 'Hapus foto', 'Tambah media', 'Batal', 'Buang'] as $indonesian) {
            expect($source)->not->toContain($indonesian);
        }
    }
});

test('media step uses tokens instead of raw colors', function () {
    $files = [
        'js/components/simedia/wizard/MediaUpload.tsx',
        'js/components/simedia/wizard/MediaCropScreen.tsx',
    ];

    foreach ($files as $file) {
        $source = file_get_contents(resource_path($file));

        expect($source)->not->toContain('bg-neutral-9')
            ->and($source)->not->toContain('text-white')
            ->and($source)->not->toContain('bg-black')
            ->and($source)->not->toContain('border-white');
    }
});

test('the crop band follows the theme instead of inverting it', function () {
    $crop = file_get_contents(resource_path('js/components/simedia/wizard/MediaCropScreen.tsx'));

    // The band was `bg-foreground/95`, which turned white in dark mode and black in light mode.
    expect($crop)->not->toContain('bg-foreground/95')
        ->and($crop)->toContain('bg-background');
});

test('the crop canvas shows a thirds grid and a grab cursor', function () {
    $crop = file_get_contents(resource_path('js/components/simedia/wizard/MediaCropScreen.tsx'));

    expect($crop)->toContain('data-crop-grid')
        ->and($crop)->toContain('cursor-grab')
        ->and($crop)->toContain('cursor-grabbing');
});

test('the crop grid draws two lines in each direction', function () {
    $crop = file_get_contents(resource_path('js/components/simedia/wizard/MediaCropScreen.tsx'));

    // A single gradient layer lost its first and last line to subpixel stops; four explicit lines
    // cannot.
    expect($crop)->toContain('left-1/3')
        ->and($crop)->toContain('left-2/3')
        ->and($crop)->toContain('top-1/3')
        ->and($crop)->toContain('top-2/3');
});

test('the crop grid only shows while the photo is dragged', function () {
    $crop = file_get_contents(resource_path('js/components/simedia/wizard/MediaCropScreen.tsx'));

    expect($crop)->toContain('useState(false)')
        ->and($crop)->toContain('{dragging && (')
        ->and($crop)->toContain('data-crop-grid');
});

test('panning can reach the photo edge at any zoom', function () {
    $crop = file_get_contents(resource_path('js/components/simedia/wizard/MediaCropScreen.tsx'));
    $wizard = file_get_contents(resource_path('js/lib/wizard.ts'));
    $slide = file_get_contents(resource_path('js/components/simedia/wizard/TemplateSlide.tsx'));

    // The crop screen and the canvas read the same helper, so what the operator frames is what the
    // exported slide draws.
    expect($wizard)->toContain('framingStyle')
        ->and($crop)->toContain('framingStyle')
        ->and($slide)->toContain('framingStyle');
});

test('each aspect ratio draws its own icon instead of one shared square', function () {
    $crop = file_get_contents(resource_path('js/components/simedia/wizard/MediaCropScreen.tsx'));

    // Both rows used SquareIcon, so 4:5 and 1:1 looked identical in the menu.
    expect($crop)->not->toContain('<SquareIcon')
        ->and($crop)->toContain("item.value === '4/5'")
        ->and($crop)->toContain('aspect-[4/5]')
        ->and($crop)->toContain('aspect-square');
});

test('the crop menus close when the canvas or the page outside them is pressed', function () {
    $crop = file_get_contents(resource_path('js/components/simedia/wizard/MediaCropScreen.tsx'));

    expect($crop)->toContain("document.addEventListener('pointerdown'")
        ->and($crop)->toContain('data-crop-panel')
        ->and($crop)->toContain('data-crop-trigger');
});

test('the crop toolbar sits below the canvas rather than over it', function () {
    $crop = file_get_contents(resource_path('js/components/simedia/wizard/MediaCropScreen.tsx'));

    // The source floated a gradient bar over the image; the rewrite stacks it in normal flow.
    expect($crop)->not->toContain('bg-gradient-to-t')
        ->and($crop)->not->toContain('absolute inset-x-0 bottom-0')
        ->and($crop)->toContain('flex h-full min-h-0 flex-col');
});
