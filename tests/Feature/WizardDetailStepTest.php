<?php

test('detail step splits canvas and a scrolling editor column', function () {
    $file = file_get_contents(resource_path('js/components/simedia/wizard/DetailStep.tsx'));

    expect($file)->toContain('md:w-[19.5rem] lg:w-[24rem]')
        ->and($file)->not->toContain('The copy may be longer than its space')
        ->and($file)->toContain('overflow-y-auto')
        ->and($file)->toContain('TemplateSlide')
        ->and($file)->toContain('TextField');
});

test('AI Reels and mixed carousel video slides load cover frames and trim duration', function () {
    $detail = file_get_contents(resource_path('js/components/simedia/wizard/DetailStep.tsx'));
    $frames = file_get_contents(resource_path('js/hooks/use-video-frames.ts'));

    expect($detail)->toContain('videoFrames.duration')
        ->and($detail)->toContain('Using the preview frame as the cover.')
        ->and($detail)->toContain('clipStart: activeMedia.clipStart ?? 0')
        ->and($frames)->toContain('duration: number | null')
        ->and($frames)->toContain('media.coverUrl ? [{ url: media.coverUrl, time: 0 }]');
});

test('detail step respects template slot toggles instead of locking editorial card fields', function () {
    $detail = file_get_contents(resource_path('js/components/simedia/wizard/DetailStep.tsx'));
    $field = file_get_contents(resource_path('js/components/simedia/wizard/TextField.tsx'));
    $wizard = file_get_contents(resource_path('js/lib/wizard.ts'));
    $createWizard = file_get_contents(resource_path('js/components/simedia/wizard/CreateWizard.tsx'));

    expect($detail)->toContain('lockStaticFields')
        ->and($detail)->toContain('readOnly={lockStaticFields}')
        ->and($detail)->toContain("lockStaticFields ? {} : rewriteActions('opening'")
        ->and($field)->toContain('readOnly?: boolean')
        ->and($wizard)->toContain('STATIC_FIELDS_LOCKED_TEMPLATE_IDS = new Set<string>()')
        ->and($createWizard)->toContain('locksStaticFields(draft.templateId)');
});

test('the closing slide requires a conclusion title as well as closing text', function () {
    $wizard = file_get_contents(resource_path('js/lib/wizard.ts'));
    $createWizard = file_get_contents(resource_path('js/components/simedia/wizard/CreateWizard.tsx'));
    $notice = file_get_contents(resource_path('js/components/simedia/wizard/WizardValidationNotice.tsx'));

    expect($wizard)->toContain('Boolean(ctaSlide?.headline.trim())')
        ->and($wizard)->toContain('Boolean(ctaSlide?.body.trim())')
        ->and($notice)->toContain("label: 'Conclusion title'")
        ->and($notice)->toContain('text-field-slide_title-${position}');
});

test('the copy fields expose Hook and Shorten rewrites', function () {
    $detail = file_get_contents(resource_path('js/components/simedia/wizard/DetailStep.tsx'));
    $field = file_get_contents(resource_path('js/components/simedia/wizard/TextField.tsx'));
    $hook = file_get_contents(resource_path('js/hooks/use-text-rewrite.ts'));

    expect($detail)->toContain("rewriteActions('cover_title'")
        ->and($detail)->toContain("rewriteActions('opening'")
        ->and($detail)->toContain("rewriteActions('slide_title'")
        ->and($detail)->toContain("rewriteActions('explanation'")
        ->and($detail)->not->toContain("rewriteActions('cta_text'")
        ->and($detail)->toContain("label={t('Conclusion title')}")
        ->and($detail)->toContain("label={t('Closing text')}")
        ->and($field)->toContain("rewriting === 'hook' ? 'Making hook…' : 'Hook'")
        ->and($field)->toContain("rewriting === 'shorten' ? 'Shortening…' : 'Shorten'")
        ->and($field)->toContain('rewriteBusy')
        ->and($hook)->toContain('/api/v1/text/rewrite')
        ->and($hook)->toContain('TEXT_REWRITE_LIMITS')
        ->and($hook)->toContain("toast.success(action === 'hook' ? 'Hook ready' : 'Shortened'")
        ->and($hook)->toContain("label: 'Undo'");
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

test('template canvas uses template tokens and indonesian content defaults', function () {
    $file = file_get_contents(resource_path('js/components/simedia/wizard/TemplateSlide.tsx'));

    // The badge and footer are outlined in white ink; the accent token now lives in app.css and is
    // no longer referenced by the canvas component itself.
    expect($file)->toContain('var(--template-ink)')
        ->and($file)->toContain('var(--template-canvas)')
        ->and($file)->toContain("'BERITA'")
        ->and($file)->toContain('Baca selengkapnya')
        ->and($file)->toContain('Geser')
        ->and($file)->not->toContain('A sample point title');
});

test('every detail field shares one grey fill', function () {
    $detail = file_get_contents(resource_path('js/components/simedia/wizard/DetailStep.tsx'));
    $field = file_get_contents(resource_path('js/components/simedia/wizard/TextField.tsx'));

    expect(substr_count($detail, 'border bg-muted px-3 text-sm'))->toBe(3)
        ->and($detail)->not->toContain('bg-transparent')
        ->and($field)->toContain('bg-muted dark:bg-muted');
});

test('detail plays the selected video inside its template', function () {
    $detail = file_get_contents(resource_path('js/components/simedia/wizard/DetailStep.tsx'));
    $template = file_get_contents(resource_path('js/components/simedia/wizard/TemplateSlide.tsx'));

    expect($detail)->toContain('relative flex size-full items-center justify-center')
        ->and($detail)->toContain('videoUrl={media.url}')
        ->and($detail)->toContain('aspect={draft.aspect}')
        ->and($detail)->toContain('framing={media.framing}')
        ->and($detail)->toContain('onVideoTimeUpdate={activeForSlide ? setPlayhead : undefined}')
        ->and($template)->toContain('const VideoLayer')
        ->and($template)->toContain('playsInline')
        ->and($template)->toContain('muted={muted}')
        ->and($template)->toContain('clipStart')
        ->and($template)->toContain('clipEnd')
        ->and($template)->toContain('poster && !playing');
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

    expect($cover)->toContain('no-scrollbar')
        ->and($cover)->toContain("role='slider'")
        ->and($cover)->toContain('onPointerMove')
        ->and($cover)->toContain('frames.map')
        ->and($cover)->toContain('coverFrameTime')
        ->and($cover)->toContain('media.coverSelected')
        ->and($cover)->toContain('hover:border-foreground/60')
        ->and($cover)->toContain('Custom cover')
        ->and($cover)->not->toContain('custom ? (')
        ->and($cover)->not->toContain('onChange(frames[index]')
        ->and($cover)->toContain('onPreview')
        ->and($videoFrames)->toContain('coverFrames')
        ->and($videoFrames)->toContain('media?.clipStart')
        ->and($videoFrames)->toContain('media?.clipEnd')
        ->and($timeline)->toContain("aria-label={t('Move clip')}")
        ->and($timeline)->toContain('originStart')
        ->and($timeline)->toContain('scaleX(')
        ->and($timeline)->toContain('playhead');
});

test('the source video is limited to twenty minutes', function () {
    $limits = file_get_contents(resource_path('js/lib/video-limits.ts'));
    $media = file_get_contents(resource_path('js/components/simedia/wizard/MediaCropScreen.tsx'));

    expect($limits)->toContain('VIDEO_INPUT_MAX_SECONDS = 20 * 60')
        ->and($media)->toContain('VIDEO_INPUT_MAX_SECONDS')
        ->and($media)->toContain('20 minutes or shorter');
});

test('the slide track clips each slide to one frame', function () {
    $track = file_get_contents(resource_path('js/components/simedia/SlideTrack.tsx'));

    expect($track)->toContain('min-w-full')
        ->and($track)->toContain('basis-full')
        ->and($track)->toContain('overflow-hidden');
});

test('the selected poster stays visible until playback starts', function () {
    $template = file_get_contents(resource_path('js/components/simedia/wizard/TemplateSlide.tsx'));

    expect($template)->toContain('Keep the chosen poster visible until the operator presses play')
        ->and($template)->toContain('if (clipStart !== undefined && event.currentTarget.currentTime < clipStart)')
        ->and($template)->not->toContain("setNaturalAspect(element.videoWidth / element.videoHeight)\n            element.currentTime = clipStart");
});

test('a chosen cover is recaptured at full resolution for the selected ratio', function () {
    $detail = file_get_contents(resource_path('js/components/simedia/wizard/DetailStep.tsx'));
    $video = file_get_contents(resource_path('js/lib/video.ts'));

    expect($detail)->toContain('captureVideoFrame(activeMedia.url, coverFrameTime, draft.aspect)')
        ->and($detail)->toContain('onMediaChange(activeMedia.id, { coverUrl, coverFrameTime, coverSelected: true })')
        ->and($detail)->toContain('coverRequest.current === request')
        ->and($video)->toContain('captureVideoFrame')
        ->and($video)->toContain('targetWidth = Math.min(1080, sourceWidth)')
        ->and($video)->toContain('context.drawImage(video, sx, sy, sw, sh, 0, 0, targetWidth, targetHeight)');
});

test('detail exposes a media URL tab and the wizard connects imported media to the active slide', function () {
    $detail = file_get_contents(resource_path('js/components/simedia/wizard/DetailStep.tsx'));
    $wizard = file_get_contents(resource_path('js/components/simedia/wizard/CreateWizard.tsx'));
    $notice = file_get_contents(resource_path('js/components/simedia/wizard/WizardValidationNotice.tsx'));

    expect($detail)->toContain("label: 'Media'")
        ->and($detail)->toContain('DetailMediaTab')
        ->and($detail)->toContain('onReplaceSlideMedia')
        ->and($detail)->toContain('safeIndex')
        ->and($wizard)->toContain('replaceSlideMediaFromUrl')
        ->and($wizard)->toContain('captureVideoCover')
        ->and($wizard)->toContain('defaultAspectForMedia')
        ->and($wizard)->toContain("toast.success(t('Slide media updated.'))")
        ->and($notice)->toContain("DetailTabKey = 'text' | 'caption' | 'media' | 'crop'");
});

test('detail exposes a per-slide template toggle and order controls', function () {
    $detail = file_get_contents(resource_path('js/components/simedia/wizard/DetailStep.tsx'));
    $wizard = file_get_contents(resource_path('js/components/simedia/wizard/CreateWizard.tsx'));

    expect($detail)->toContain('Use template')
        ->and($detail)->toContain('onToggleSlideTemplate')
        ->and($detail)->toContain('onReorderSlide')
        ->and($detail)->toContain('Move left')
        ->and($detail)->toContain('Move right')
        ->and($detail)->toContain('Template overlay is off for this slide. Raw media will be published.')
        ->and($detail)->toContain('templateEnabled={enabledForSlide}')
        ->and($wizard)->toContain('reorderDraftSlides')
        ->and($wizard)->toContain('toggleSlideTemplate')
        ->and($wizard)->toContain('onReorderSlide={reorderMedia}');
});

test('renderers and validation honor disabled slide templates', function () {
    $template = file_get_contents(resource_path('js/components/simedia/wizard/TemplateSlide.tsx'));
    $snapshot = file_get_contents(resource_path('js/lib/slide-snapshot.ts'));
    $export = file_get_contents(resource_path('js/lib/draft-export.ts'));
    $publication = file_get_contents(resource_path('js/components/simedia/wizard/PublicationStep.tsx'));
    $preview = file_get_contents(resource_path('js/components/simedia/content/ContentPreview.tsx'));
    $notice = file_get_contents(resource_path('js/components/simedia/wizard/WizardValidationNotice.tsx'));
    $lib = file_get_contents(resource_path('js/lib/wizard.ts'));

    expect($template)->toContain('templateEnabled?: boolean')
        ->and($template)->toContain('showTemplate')
        ->and($snapshot)->toContain('templateEnabled')
        ->and($export)->toContain('isSlideTemplateEnabled(draft.slides[index])')
        ->and($export)->toContain('templateEnabled: isSlideTemplateEnabled(row)')
        ->and($publication)->toContain('templateEnabled={isSlideTemplateEnabled(row)}')
        ->and($preview)->toContain('slide_template_enabled')
        ->and($notice)->toContain('isSlideTemplateEnabled')
        ->and($lib)->toContain('reorderDraftSlides')
        ->and($lib)->toContain('templateEnabled: isSlideTemplateEnabled(slide)')
        ->and($lib)->toContain('slide_template_enabled: slides.map');
});

test('draw this slide receives selectedVersionId from edited and AI-generated drafts', function () {
    $wizardLib = file_get_contents(resource_path('js/lib/wizard.ts'));
    $generation = file_get_contents(resource_path('js/lib/content-generation.ts'));
    $flow = file_get_contents(resource_path('js/components/simedia/create/CreateFlow.tsx'));
    $mediaTab = file_get_contents(resource_path('js/components/simedia/wizard/DetailMediaTab.tsx'));
    $detail = file_get_contents(resource_path('js/components/simedia/wizard/DetailStep.tsx'));

    expect($wizardLib)->toContain('selectedVersionId:')
        ->and($generation)->toContain('versionId: aiVersionId')
        ->and($generation)->toContain("'/api/v1/images/generate'")
        ->and($flow)->toContain('selectedVersionId: ai.versionId !== undefined ? String(ai.versionId) : null')
        ->and($detail)->toContain('manualMode={')
        ->and($mediaTab)->toContain('Visual prompt')
        ->and($mediaTab)->toContain('generateSlideImage')
        ->and($mediaTab)->not->toContain('Save the draft first, then this slide can be drawn.');
});

test('the caption field is taller without widening the editor column', function () {
    $detail = file_get_contents(resource_path('js/components/simedia/wizard/DetailStep.tsx'));
    $field = file_get_contents(resource_path('js/components/simedia/wizard/TextField.tsx'));

    expect($detail)->toContain('md:w-[19.5rem] lg:w-[24rem]')
        ->and($detail)->not->toContain('md:w-[28rem]')
        ->and($detail)->toContain("className='flex h-full min-h-0 flex-col gap-4'")
        ->and($detail)->toContain("scrollAreaClassName='h-auto min-h-[16rem] flex-1'")
        ->and($field)->toContain('scrollAreaClassName')
        ->and($field)->toContain('h-[10rem]');
});
