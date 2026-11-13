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
    $preview = file_get_contents(resource_path('js/components/simedia/wizard/VideoPreview.tsx'));

    expect($detail)->toContain('VideoPreview')
        ->and($preview)->toContain('<video')
        ->and($preview)->toContain('playsInline')
        ->and($preview)->toContain('muted={media.keepAudio === false}')
        ->and($preview)->toContain('clipStart')
        ->and($preview)->toContain('clipEnd')
        ->and($preview)->toContain('poster={media.coverUrl');
});

test('video detail has a crop tab with cover, trim, and original audio', function () {
    $detail = file_get_contents(resource_path('js/components/simedia/wizard/DetailStep.tsx'));
    $cover = file_get_contents(resource_path('js/components/simedia/wizard/VideoCoverPicker.tsx'));

    expect($detail)->toContain("label: 'Crop'")
        ->and($detail)->toContain("[{ id: 'crop' as const, label: 'Crop' }, ...DETAIL_TABS]")
        ->and($detail)->toContain('VideoCoverPicker')
        ->and($detail)->toContain('VideoTimeline')
        ->and($detail)->toContain('Original audio')
        ->and($detail)->toContain('keepAudio')
        ->and($detail)->toContain('videoMaxSeconds(draft.format)')
        ->and($cover)->toContain('Choose from computer')
        ->and($detail)->toContain('useVideoFrames')
        ->and($detail)->toContain('frames={videoFrames.frames}');
});

test('cover picker is a draggable strip and trim can move as a whole', function () {
    $cover = file_get_contents(resource_path('js/components/simedia/wizard/VideoCoverPicker.tsx'));
    $timeline = file_get_contents(resource_path('js/components/simedia/wizard/VideoTimeline.tsx'));
    $videoFrames = file_get_contents(resource_path('js/hooks/use-video-frames.ts'));
    $coverFrames = file_get_contents(resource_path('js/hooks/use-cover-frames.ts'));

    expect($cover)->toContain('no-scrollbar')
        ->and($cover)->toContain("role='slider'")
        ->and($cover)->toContain('onPointerMove')
        ->and($cover)->toContain('frames.map')
        ->and($cover)->toContain('coverFrameTime')
        ->and($cover)->toContain('onPreview')
        ->and($coverFrames)->toContain('media?.clipStart')
        ->and($coverFrames)->toContain('media?.clipEnd')
        ->and($timeline)->toContain("aria-label='Move clip'")
        ->and($timeline)->toContain('originStart')
        ->and($timeline)->toContain('scaleX(')
        ->and($timeline)->toContain('playhead')
        ->and($videoFrames)->not->toContain('media?.clipStart')
        ->and($videoFrames)->not->toContain('media?.clipEnd');
});

test('the source video is limited to twenty minutes', function () {
    $limits = file_get_contents(resource_path('js/lib/video-limits.ts'));
    $media = file_get_contents(resource_path('js/components/simedia/wizard/MediaCropScreen.tsx'));

    expect($limits)->toContain('VIDEO_INPUT_MAX_SECONDS = 20 * 60')
        ->and($media)->toContain('VIDEO_INPUT_MAX_SECONDS')
        ->and($media)->toContain('20 minutes or shorter');
});
