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

test('the crop toolbar sits below the canvas rather than over it', function () {
    $crop = file_get_contents(resource_path('js/components/simedia/wizard/MediaCropScreen.tsx'));

    // The source floated a gradient bar over the image; the rewrite stacks it in normal flow.
    expect($crop)->not->toContain('bg-gradient-to-t')
        ->and($crop)->not->toContain('absolute inset-x-0 bottom-0')
        ->and($crop)->toContain('flex h-full min-h-0 flex-col');
});
