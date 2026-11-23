<?php

/**
 * A saved content shows the design it was written for, not the photo it was written from.
 *
 * The grid and the detail dialog used the source picture directly, so the reader could never see the
 * template, the copy, or the account's frame — the parts that make it a post. These assertions are
 * on the component sources because the preview is browser code.
 */
test('the preview draws the template canvas with the content copy', function () {
    $preview = file_get_contents(resource_path('js/components/simedia/content/ContentPreview.tsx'));

    expect($preview)->toContain('TemplateSlide')
        ->and($preview)->toContain('content.targets?.[0]?.template_id')
        ->and($preview)->toContain('slide_headlines')
        ->and($preview)->toContain('slide_bodies')
        ->and($preview)->toContain('selected_version_id')
        // A content with no template falls back to its photo rather than pretending it has one.
        ->and($preview)->toContain('template === null')
        ->and($preview)->toContain('slide_covers')
        ->and($preview)->toContain('rawCover')
        ->and($preview)->toContain('displayMediaUrl')
        ->and($preview)->not->toContain('rendered_media_urls?.[0]')
        ->and($preview)->toContain('aspect={content.aspect')
        ->and($preview)->toContain('normalizeTextStyle(content.text_style)')
        ->and($preview)->toContain('role={role}')
        ->and($preview)->toContain("isCta ? 'cta'")
        ->and($preview)->toContain("handle={displayAccountHandle(handle ?? version?.cover_handle ?? '')}");
});

test('both the draft strip and the detail dialog render the preview', function () {
    $strip = file_get_contents(resource_path('js/components/simedia/content/DraftStrip.tsx'));
    $dialog = file_get_contents(resource_path('js/components/simedia/content/ContentDetailDialog.tsx'));

    $page = file_get_contents(resource_path('js/pages/content.tsx'));

    expect($strip)->toContain('ContentPreview')
        ->and($dialog)->toContain('ContentPreview')
        ->and($dialog)->toContain('handle={account?.handle ?? null}')
        ->and($strip)->toContain('accounts: InstagramAccount[]')
        ->and($strip)->toContain('handle={handle}')
        ->and($page)->toContain('accounts={accounts}')
        // The raw photo is the source material, not the post.
        ->and($dialog)->not->toContain("className='h-full w-full object-cover'");
});

test('the template overlay is exported transparently for video rendering', function () {
    $lib = file_get_contents(resource_path('js/lib/slide-snapshot.ts'));
    $slide = file_get_contents(resource_path('js/components/simedia/wizard/TemplateSlide.tsx'));
    $create = file_get_contents(resource_path('js/components/simedia/create/CreateFlow.tsx'));
    $export = file_get_contents(resource_path('js/lib/draft-export.ts'));

    expect($lib)->toContain('snapshotTemplateOverlay')
        ->and($lib)->toContain('backgroundColor: \'transparent\'')
        ->and($lib)->toContain('transparent: true')
        ->and($slide)->toContain('transparent?: boolean')
        ->and($slide)->toContain('transparent ? null : videoUrl')
        ->and($slide)->toContain('PHOTO_SCRIM')
        ->and($slide)->toContain('inset-[1px] overflow-hidden')
        ->and($slide)->toContain('REELS_BOTTOM_SAFE')
        ->and($slide)->toContain('${REELS_BOTTOM_SAFE}')
        ->and($slide)->toContain("transparent && aspect === '9/16'")
        ->and($create)->toContain('uploadVideoCovers')
        ->and($create)->toContain('slide_covers: covers')
        ->and($export)->toContain('aspect: draft.aspect');
});

test('video previews can be played and paused in every surface', function () {
    $detail = file_get_contents(resource_path('js/components/simedia/wizard/DetailStep.tsx'));
    $publication = file_get_contents(resource_path('js/components/simedia/wizard/PublicationStep.tsx'));
    $crop = file_get_contents(resource_path('js/components/simedia/wizard/MediaCropScreen.tsx'));
    $preview = file_get_contents(resource_path('js/components/simedia/content/ContentPreview.tsx'));
    $toggle = file_get_contents(resource_path('js/components/simedia/VideoPlayToggle.tsx'));

    expect($detail)->toContain('VideoPlayToggle')
        ->and($publication)->toContain('VideoPlayToggle')
        ->and($preview)->toContain('playable?: boolean')
        ->and($preview)->toContain('slide_media_types')
        ->and($crop)->toContain('VideoPlayToggle')
        ->and($toggle)->toContain('size-16 -translate-x-1/2 -translate-y-1/2')
        ->and($toggle)->not->toContain('inset-0')
        ->and($toggle)->toContain("playing ? 'Pause video' : 'Play video'")
        // The crop canvas has no separate play button; a click toggles unless it was a drag.
        ->and($crop)->toContain('dragMoved')
        ->and($crop)->not->toContain("aria-label='Play video'")
        ->and($crop)->toContain('videoRef.current?.paused');
});

test('the selected cover is used in detail, publication, and the detail card', function () {
    $media = file_get_contents(resource_path('js/components/simedia/wizard/MediaCropScreen.tsx'));
    $detail = file_get_contents(resource_path('js/components/simedia/wizard/DetailStep.tsx'));
    $publication = file_get_contents(resource_path('js/components/simedia/wizard/PublicationStep.tsx'));
    $preview = file_get_contents(resource_path('js/components/simedia/content/ContentPreview.tsx'));

    expect($media)->not->toContain('poster={active.coverUrl')
        ->and($detail)->toContain('videoPoster={media.coverUrl ?? null}')
        ->and($publication)->toContain("videoPoster={media?.kind === 'video' ? (media.coverUrl ?? null) : null}")
        ->and($preview)->toContain('videoPoster={videoUrl ? (rawCover ?? imageUrl) : undefined}')
        ->and($preview)->toContain('const videoUrl = isVideoSlide && playable ? videoSource : null')
        ->and($preview)->toContain('isVideoSlide && !playable ? rawCover : null');
});

test('stored media is served from the app origin', function () {
    $helper = file_get_contents(resource_path('js/lib/media-preview.ts'));
    $tile = file_get_contents(resource_path('js/components/simedia/content/MediaTile.tsx'));

    expect($helper)->toContain("startsWith('/storage/')")
        ->and($helper)->toContain('parsed.pathname')
        ->and($tile)->toContain('displayMediaUrl(imageUrl)');
});
