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

test('the crop frame takes its ratio from the chosen aspect', function () {
    $crop = file_get_contents(resource_path('js/components/simedia/wizard/MediaCropScreen.tsx'));

    // `size-full` stretched 1:1 to the crop area and `h-full` overrode `aspect-[4/5]` on top of it,
    // so both ratios measured 0.486 on a phone: the choice changed nothing. `h-full w-auto` did not
    // help either — the crop area is 374 wide, so the derived 616 width was clamped back to 374.
    // The width now fits inside the container query box, and the height follows the ratio.
    expect($crop)->toContain('--crop-aspect')
        ->and($crop)->toContain("aspect === '1/1' ? 1")
        ->and($crop)->toContain("aspect.replace('/', ' / ')")
        ->and($crop)->toContain('aspect-[var(--crop-aspect)]')
        ->and($crop)->toContain('100cqw')
        ->and($crop)->toContain('100cqh')
        // The box the frame measures against must be a size container or cqw/cqh resolve nowhere.
        ->and($crop)->toContain('[container-type:size]')
        // The overrides that broke the ratio must not come back.
        ->and($crop)->not->toContain("square ? 'size-full'")
        ->and($crop)->not->toContain('h-full w-auto');
});

test('each aspect ratio draws its own icon instead of one shared square', function () {
    $crop = file_get_contents(resource_path('js/components/simedia/wizard/MediaCropScreen.tsx'));

    // Both rows used SquareIcon, so 4:5 and 1:1 looked identical in the menu.
    expect($crop)->not->toContain('<SquareIcon')
        ->and($crop)->toContain("item.value === '4/5'")
        ->and($crop)->toContain("item.value === '4/5'")
        ->and($crop)->toContain('h-4 w-3')
        ->and($crop)->toContain('size-4');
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


test('video media uses a draggable clip timeline', function () {
    $trim = file_get_contents(resource_path('js/components/simedia/wizard/VideoTimeline.tsx'));

    expect($trim)->toContain("role='slider'")
        ->and($trim)->toContain('onPointerDown')
        ->and($trim)->toContain('onPointerMove')
        ->and($trim)->toContain('aria-valuetext')
        ->and($trim)->toContain('VIDEO_MIN_SECONDS')
        ->and($trim)->toContain('maxSeconds')
        ->and($trim)->toContain('aria-valuetext');
});

test('the crop frame animates its ratio while the menu highlight is instant', function () {
    $crop = file_get_contents(resource_path('js/components/simedia/wizard/MediaCropScreen.tsx'));

    expect($crop)->toContain('ResizeObserver')
        ->and($crop)->toContain('frameAnimating')
        ->and($crop)->toContain('width 320ms cubic-bezier(0.22, 1, 0.36, 1)')
        ->and($crop)->toContain('prefers-reduced-motion: reduce')
        ->and($crop)->not->toContain('bandOpen')
        ->and($crop)->not->toContain('scaleY(')
        ->and($crop)->toContain("aspect === item.value ? 'bg-muted text-foreground font-medium'")
        ->and($crop)->toContain('setPanel(null)');
});

test('media controls turn white when active and fade when inactive', function () {
    $crop = file_get_contents(resource_path('js/components/simedia/wizard/MediaCropScreen.tsx'));

    expect($crop)->toContain('controlClass(panel === \'crop\')')
        ->and($crop)->toContain('controlClass(panel === \'zoom\')')
        ->and($crop)->toContain('controlClass(panel === \'photos\')')
        ->and($crop)->toContain('bottom-16 right-3 flex w-fit')
        ->and($crop)->toContain('max-w-[calc(100%_-_1.5rem)]')
        ->and($crop)->toContain('bg-background text-foreground shadow-sm')
        ->and($crop)->toContain('bg-foreground/40 text-background/70')
        ->and($crop)->toContain('panel === null');
});

test('a lone video routes through the same crop controls as a photo', function () {
    $step = file_get_contents(resource_path('js/components/simedia/wizard/MediaStep.tsx'));
    $crop = file_get_contents(resource_path('js/components/simedia/wizard/MediaCropScreen.tsx'));
    $wizard = file_get_contents(resource_path('js/lib/wizard.ts'));

    expect($step)->toContain('MediaCropScreen')
        ->and($step)->not->toContain('Reel video')
        ->and($crop)->toContain("aspect === '1/1' ? 1")
        ->and($crop)->toContain('object-cover')
        ->and($crop)->toContain("aria-label='Gallery'")
        ->and($crop)->toContain("aria-label='Zoom media'")
        ->and($crop)->toContain('ratiosFor(format)')
        ->and($wizard)->toContain('formatForMedia');
});

test('dragging media pans without changing its scale', function () {
    $crop = file_get_contents(resource_path('js/components/simedia/wizard/MediaCropScreen.tsx'));

    expect($crop)->toContain('Pan only: x/y move the media')
        ->and($crop)->toContain('start.startFrameX')
        ->and($crop)->toContain('photo.imageClass')
        ->and($crop)->not->toContain("className='absolute inset-0 size-full select-none object-cover'");
});

test('all media use one flexible ratio catalogue with square defaults', function () {
    $crop = file_get_contents(resource_path('js/components/simedia/wizard/MediaCropScreen.tsx'));
    $lib = file_get_contents(resource_path('js/lib/wizard.ts'));
    $wizard = file_get_contents(resource_path('js/components/simedia/wizard/CreateWizard.tsx'));

    expect($crop)->toContain('ratiosFor(format)')
        ->and($crop)->toContain("aspect === '16/9'")
        ->and($crop)->toContain('Reels are native 9:16')
        ->and($crop)->not->toContain('ratioLocked')
        ->and($wizard)->toContain("aspect: '1/1'")
        ->and($lib)->toContain('export const ratiosFor')
        ->and($lib)->toContain("ratio.value !== '9/16'");
});

test('media changes recompute the ratio and additions append', function () {
    $wizard = file_get_contents(resource_path('js/components/simedia/wizard/CreateWizard.tsx'));
    $lib = file_get_contents(resource_path('js/lib/wizard.ts'));

    expect($lib)->toContain('defaultAspectForMedia')
        ->and($lib)->toContain('ratiosFor(formatForMedia(media))')
        ->and($wizard)->toContain('defaultAspectForMedia(media, current.aspect)')
        ->and($wizard)->toContain('[...current.media, ...incoming]')
        ->and($wizard)->toContain('const onlyVideo')
        ->and($wizard)->not->toContain("current.media.some((item) => item.kind === 'video')\n        ? added");
});

test('the duration rejection is a canvas alert while other media errors toast', function () {
    $crop = file_get_contents(resource_path('js/components/simedia/wizard/MediaCropScreen.tsx'));
    $step = file_get_contents(resource_path('js/components/simedia/wizard/MediaStep.tsx'));

    expect($crop)->toContain("File can't be uploaded")
        ->and($crop)->toContain('Video must be 20 minutes or shorter')
        ->and($crop)->toContain('Choose another file')
        ->and($crop)->toContain('onReplaceMedia')
        ->and($crop)->toContain('toast.error')
        ->and($step)->toContain('onReplaceMedia');
});
