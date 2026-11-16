<?php

test('a tile is an edge to edge 4:5 picture with no card footer', function () {
    $file = file_get_contents(resource_path('js/components/simedia/content/MediaTile.tsx'));

    expect($file)->toContain('aspect-[4/5]')
        ->and(substr_count($file, 'aspect-[4/5]'))->toBe(1)
        ->and($file)->toContain('object-cover')
        ->and($file)->toContain("aria-haspopup={selectable ? undefined : 'dialog'}")
        ->and($file)->toContain('onOpen')
        ->and($file)->toContain('ImageSquareIcon')
        // The name still carries the four base facts; they are conditional now because a tile with
        // counts drops the content chrome and names its performance instead.
        ->and($file)->toContain('title,')
        ->and($file)->toContain('stateLabel,')
        ->and($file)->toContain('time,')
        ->and($file)->toContain('meta,')
        ->and($file)->not->toContain('border-t');
});

test('the grid is a gapless masonry that keeps each post ratio', function () {
    $file = file_get_contents(resource_path('js/components/simedia/content/ContentGrid.tsx'));

    expect($file)->toContain('export const ContentGrid')
        ->and($file)->toContain('MediaTile')
        ->and($file)->toContain('visible.length <= 2')
        ->and($file)->toContain('md:columns-3')
        ->and($file)->toContain('xl:columns-4')
        ->and($file)->toContain('gap-0')
        ->and($file)->toContain('aspect-[1/1]')
        ->and($file)->toContain('aspect-[9/16]')
        ->and($file)->toContain('slice(0, visibleCount)')
        ->and($file)->toContain('GridRow')
        ->and($file)->not->toContain('row-span')
        ->and($file)->not->toContain('col-span')
        ->and($file)->not->toContain('overflow-y-auto');
});

test('an analytics tile centres the counts and drops the content chrome', function () {
    $file = file_get_contents(resource_path('js/components/simedia/content/MediaTile.tsx'));
    $grid = file_get_contents(resource_path('js/components/simedia/content/ContentGrid.tsx'));
    $model = file_get_contents(resource_path('js/lib/content-grid.ts'));

    expect($file)->toContain('stats')
        // Centred over the picture, not parked in a corner band.
        ->and($file)->toContain('absolute inset-0')
        ->and($file)->toContain('items-center justify-center')
        ->and($file)->toContain('group-hover:opacity-100')
        ->and($file)->toContain('formatCount')
        ->and($file)->toContain('HeartIcon')
        ->and($file)->toContain('ChatCircleIcon')
        ->and($file)->toContain('EyeIcon')
        ->and($file)->toContain('stats.views')
        // The status pill, the time pill and the handle belong to the Content card; none of them
        // may render on a card that carries counts.
        ->and($file)->toContain('!stats &&')
        ->and($file)->toContain('stats &&')
        // A zero count must still print, so no truthiness guard on the number.
        ->and($file)->not->toContain('stats.likes &&')
        ->and($file)->not->toContain('stats.comments &&')
        ->and($grid)->toContain('row.stats')
        ->and($model)->toContain('stats?:');
});

test('a content tile darkens on hover and centres the platform and account', function () {
    $file = file_get_contents(resource_path('js/components/simedia/content/MediaTile.tsx'));
    $model = file_get_contents(resource_path('js/lib/content-grid.ts'));
    $grid = file_get_contents(resource_path('js/components/simedia/content/ContentGrid.tsx'));

    // The picture darkens under a token scrim (raw colours are forbidden), and the one fact the
    // Content tile still needs — which account this went to — sits in the middle of it. The time
    // badge is gone: it repeated what the detail dialog already says.
    expect($file)->toContain('bg-scrim')
        ->and(substr_count($file, 'bg-scrim'))->toBe(1)
        ->and($file)->toContain('group-hover:opacity-100')
        ->and($file)->toContain('group-focus-visible:opacity-100')
        // Never permanent on a touch device, where there is no hover to leave.
        ->and($file)->not->toContain('pointer-coarse:opacity-100 bg-scrim')
        ->and($file)->toContain('platforms')
        ->and($file)->toContain('PlatformIcon')
        ->and($file)->toContain('truncate')
        // The time pill must not come back through some other branch.
        ->and($file)->not->toContain('{time}</span>')
        ->and($model)->toContain("platform?: Platform['value']")
        ->and($grid)->toContain('row.platform');
});

test('a carousel card is marked even before it is hovered', function () {
    $file = file_get_contents(resource_path('js/components/simedia/content/MediaTile.tsx'));
    $model = file_get_contents(resource_path('js/lib/content-grid.ts'));
    $page = file_get_contents(resource_path('js/pages/content.tsx'));

    // A badge, not the hover chip: how many slides a post has is a fact about the post, and a
    // reader should not have to hover every card to find it.
    expect($file)->toContain('CardsIcon')
        ->and($file)->toContain('isCarousel')
        ->and($file)->toContain('slideCount')
        ->and($file)->toContain('absolute top-2 right-2 z-20')
        // No `opacity-0` on this badge: unlike the hover chip, it is visible at rest.
        ->and($file)->toContain(
            'bg-background/90 text-foreground absolute top-2 right-2 z-20 flex size-6 items-center justify-center rounded-md shadow-sm'
        )
        ->and($model)->toContain('slideCount?:')
        // One definition feeds both the badge and the dialog, so they cannot disagree.
        ->and($model)->toContain('export const slideUrls')
        ->and($page)->toContain('slideUrls');
});

test('one flick moves one slide and the next flick is accepted at once', function () {
    $swipe = file_get_contents(resource_path('js/hooks/use-slide-swipe.ts'));

    // A flick is one step; the inertia that follows it is not a second one. What separates the two
    // is the shape of the wheel stream — a pause, or a push out of a decayed tail — rather than a
    // timer that swallows the next flick. No timer, no sweep, no cooldown to wait out.
    expect($swipe)->toContain('STREAM_GAP_MS')
        ->and($swipe)->toContain('PUSH_MIN')
        ->and($swipe)->toContain('TAIL_MAX')
        ->and($swipe)->toContain('lastMagnitude')
        ->and($swipe)->not->toContain('STEP_PAUSE_MS')
        ->and($swipe)->not->toContain('setTimeout')
        ->and($swipe)->not->toContain('clearTimeout')
        ->and($swipe)->not->toContain('WHEEL_GESTURE_GAP_MS')
        // Touch moves one slide per swipe, not a sweep.
        ->and($swipe)->toContain('onChange(Math.min(count - 1');
});

test('slide position is drawn as dots and can be swiped', function () {
    $file = file_get_contents(resource_path('js/components/simedia/content/ContentDetailDialog.tsx'));
    $dots = file_get_contents(resource_path('js/components/simedia/SlideDots.tsx'));
    $swipe = file_get_contents(resource_path('js/hooks/use-slide-swipe.ts'));

    // The counter said "1 / 6"; the dots say where in the row the reader is at a glance.
    expect($file)->toContain('SlideDots')
        ->and($file)->not->toContain('{index + 1} / {slides.length}')
        ->and($file)->toContain('sr-only')
        ->and($file)->toContain('aria-live')
        ->and($swipe)->toContain('useSlideSwipe')
        // The wheel listener is native: React's is passive, so preventDefault there cannot stop
        // the page scrolling sideways under the canvas.
        ->and($swipe)->toContain('addEventListener')
        ->and($swipe)->toContain('passive: false')
        ->and($swipe)->toContain('event.preventDefault()')
        ->and($swipe)->toContain('viewportRef')
        ->and($swipe)->toContain('onTouchStart')
        ->and($swipe)->toContain('onTouchEnd')
        ->and($file)->toContain('swipe.viewportRef')
        ->and($dots)->toContain('aria-hidden');
});

test('a slide arrives from the edge on a moving track', function () {
    $track = file_get_contents(resource_path('js/components/simedia/SlideTrack.tsx'));
    $file = file_get_contents(resource_path('js/components/simedia/content/ContentDetailDialog.tsx'));

    // Replacing one image with another in place reads as a jump cut; a track that moves says
    // which way the reader went.
    expect($track)->toContain('translateX(-${index * 100}%)')
        ->and($track)->toContain('transition-transform')
        ->and($track)->toContain('duration-300')
        ->and($track)->toContain('shrink-0')
        ->and($file)->toContain('SlideTrack')
        ->and($file)->not->toContain('src={current}');
});

test('the wizard canvas drops the counter for dots and the same swipe', function () {
    $detail = file_get_contents(resource_path('js/components/simedia/wizard/DetailStep.tsx'));
    $publication = file_get_contents(resource_path('js/components/simedia/wizard/PublicationStep.tsx'));

    foreach ([$detail, $publication] as $file) {
        expect($file)->toContain('SlideDots')
            ->and($file)->not->toContain('{safeIndex + 1} / {total}')
            ->and($file)->toContain('useSlideSwipe')
            ->and($file)->toContain('sr-only');
    }
});

test('wizard detail tabs come from the tabs primitive, not buttons', function () {
    $file = file_get_contents(resource_path('js/components/simedia/wizard/DetailStep.tsx'));

    // Role and state used to be hand-rolled on top of Button; the primitive owns both.
    expect($file)->toContain('TabsList')
        ->and($file)->toContain('TabsTrigger')
        ->and($file)->toContain('TabsContent')
        ->and($file)->not->toContain("role='tab'")
        ->and($file)->not->toContain('role="tab"');
});

test('a draft card puts edit and delete in the centre on hover', function () {
    $tile = file_get_contents(resource_path('js/components/simedia/content/MediaTile.tsx'));
    $grid = file_get_contents(resource_path('js/components/simedia/content/ContentGrid.tsx'));
    $strip = file_get_contents(resource_path('js/components/simedia/content/DraftStrip.tsx'));
    $page = file_get_contents(resource_path('js/pages/content.tsx'));

    // The title is already the card's accessible name, so the hover reveal carries the two actions
    // a draft still needs instead of repeating it.
    expect($tile)->toContain('PencilSimpleIcon')
        ->and($tile)->toContain('TrashIcon')
        ->and($tile)->toContain('onEdit')
        ->and($tile)->toContain('onDelete')
        ->and($tile)->toContain('hasActions')
        ->and($tile)->toContain('pointer-coarse:opacity-100')
        // A button inside a button is invalid, so the actions sit outside the card button.
        ->and($tile)->toContain('</button>')
        ->and($tile)->toContain('aria-label={`Edit ${title}`}')
        ->and($tile)->toContain('aria-label={`Delete ${title}`}')
        ->and($grid)->toContain('onEdit')
        ->and($strip)->toContain('onEdit')
        ->and($page)->toContain('draftFromContent')
        ->and($page)->toContain('Delete this draft?');
});

test('editing a draft reopens the wizard with that draft already filled in', function () {
    $page = file_get_contents(resource_path('js/pages/content.tsx'));
    $create = file_get_contents(resource_path('js/components/simedia/create/CreateFlow.tsx'));
    $lib = file_get_contents(resource_path('js/lib/wizard.ts'));

    // The row the operator pressed becomes the wizard's starting state, so an edit corrects the
    // post instead of retyping it.
    expect($lib)->toContain('export const draftFromContent')
        ->and($lib)->toContain('slideUrls')
        ->and($lib)->toContain('selected_version_id')
        ->and($lib)->toContain('slide_clips')
        ->and($lib)->toContain('clipStart: reelClip.start')
        ->and($page)->toContain('openCreate(id)')
        ->and($create)->toContain('initialDraftId')
        ->and($create)->toContain("initialDraft ? 'wizard' : 'setup'");
});

test('the draft strip scrolls horizontally', function () {
    $file = file_get_contents(resource_path('js/components/simedia/content/DraftStrip.tsx'));

    expect($file)->toContain('overflow-x-auto')
        ->and($file)->toContain('snap-x')
        ->and($file)->toContain('no-scrollbar')
        ->and($file)->toContain('w-[212px]')
        ->and($file)->toContain('MediaTile')
        ->and($file)->toContain('onOpen')
        ->and($file)->not->toContain("from '@inertiajs/react'");
});

test('the draft strip shows arrows and fades at the scrolling edges', function () {
    $file = file_get_contents(resource_path('js/components/simedia/content/DraftStrip.tsx'));

    // The scrollbar is deliberately hidden, so the strip carries the reference's two cues: a mask
    // that fades only the side with more cards, and chevrons that disappear at the ends.
    expect($file)->toContain('edgeMask(atStart, atEnd)')
        ->and($file)->toContain('CarouselArrow')
        ->and($file)->toContain('atStart')
        ->and($file)->toContain('atEnd')
        ->and($file)->toContain('onScroll')
        ->and($file)->toContain('scrollLeft')
        ->and($file)->toContain('scrollWidth');
});

test('slide urls fall back to the version a draft was written with', function () {
    $model = file_get_contents(resource_path('js/lib/content-grid.ts'));
    $preview = file_get_contents(resource_path('js/components/simedia/content/ContentPreview.tsx'));
    $wizard = file_get_contents(resource_path('js/lib/wizard.ts'));

    // A draft saved by the wizard has no frozen target media yet; its slides live on the version.
    expect($model)->toContain('slide_media_urls')
        ->and($model)->toContain('selected_version_id')
        // Padded slots at the end are not slides, so the badge states the real count.
        ->and($model)->toContain('untilLastFilled')
        // The whole precedence block, not two offsets: the early return of the target's list must
        // sit before the version is even read, or a target with frozen media would lose to it.
        // Compared with whitespace collapsed, because the file's line endings are not the subject.
        ->and(preg_replace('/\s+/', ' ', $model))->toContain(
            'const targetSlides = untilLastFilled(content.targets?.[0]?.media_urls ?? []) if (targetSlides.length > 0) { return targetSlides }'
        )
        // The preview inside each slide reads the same ordered list, or slide 2 shows slide 1 again.
        ->and($preview)->toContain('slideUrls')
        ->and($preview)->not->toContain('contentTargetImage')
        // Editing drops empty slots, so the wizard never gets a media entry with no picture.
        ->and($wizard)->toContain('flatMap');
});

test('a content with no media yields no slides at all', function () {
    $model = file_get_contents(resource_path('js/lib/content-grid.ts'));

    // `[null]` would make the dialog draw one blank slide and count "Slides: 1"; a content with no
    // picture anywhere has no slides, which is what its "No media" state says.
    expect($model)->toContain('versionSlides.length > 0 ? versionSlides : content.media_url ? [content.media_url] : []');
});

test('the card preview draws the cover, not the second slide', function () {
    $preview = file_get_contents(resource_path('js/components/simedia/content/ContentPreview.tsx'));

    // `DraftStrip` renders the preview without a slide index; defaulting to 1 made every card show
    // slide two while the dialog opened on slide one.
    expect($preview)->toContain('slideIndex = 0');
});

test('every grid card draws the post through its template', function () {
    $grid = file_get_contents(resource_path('js/components/simedia/content/ContentGrid.tsx'));
    $content = file_get_contents(resource_path('js/pages/content.tsx'));
    $analytics = file_get_contents(resource_path('js/pages/analytics.tsx'));

    // The source photo alone would put the template on the detail dialog only; the card has to show
    // the same post, so the row carries its content and the tile renders `ContentPreview`.
    expect($grid)->toContain('ContentPreview')
        ->and($grid)->toContain('preview={row.content')
        ->and($content)->toContain('content: row.content')
        ->and($content)->toContain('content,')
        ->and($analytics)->toContain('content: row.content');
});

test('one rule decides when a post was published', function () {
    $model = file_get_contents(resource_path('js/lib/content-grid.ts'));
    $dashboard = file_get_contents(resource_path('js/lib/dashboard.ts'));
    $recent = file_get_contents(resource_path('js/components/simedia/dashboard/RecentPublications.tsx'));
    $page = file_get_contents(resource_path('js/pages/analytics.tsx'));

    // Every surface that says "when" reads the same helper: the activity bars, the recent list, and
    // the Analytics window. Reading `updated_at` directly is how they drifted apart before.
    expect($model)->toContain('export const publishedAt')
        ->and($model)->toContain('publication.published_at ??')
        ->and($dashboard)->toContain('publishedAt(')
        ->and($dashboard)->not->toContain('latest_attempt?.at')
        ->and($recent)->toContain('publishedAt(')
        ->and($recent)->not->toContain('publication.updated_at')
        ->and($page)->toContain('publishedAt(')
        ->and($page)->not->toContain('row.publication.updated_at');
});
