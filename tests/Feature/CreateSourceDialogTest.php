<?php

test('the source step is two rows and owns no field of its own', function () {
    $file = file_get_contents(resource_path('js/components/simedia/create/CreateSourceDialog.tsx'));

    // The slide count moved to the mode step and the scope radio to the reference step, so this
    // screen only chooses between an article and a post.
    expect($file)->toContain('From an article')
        ->and($file)->toContain('From Instagram')
        ->and($file)->toContain('onChange')
        ->and($file)->not->toContain('Switch')
        ->and($file)->not->toContain('source-slide-count')
        ->and($file)->not->toContain('Nasional')
        ->and($file)->not->toContain('Lokal');
});

test('instagram posts follow the account province and have no scope radio', function () {
    $types = file_get_contents(resource_path('js/types/narvia-types.ts'));
    $pick = file_get_contents(resource_path('js/components/simedia/create/CreatePickDialog.tsx'));
    $source = file_get_contents(resource_path('js/components/simedia/create/CreateSourceDialog.tsx'));

    // The server scrapes per province, so a post carries its location and no national/local edition.
    expect($types)->toContain('location: string')
        ->and($pick)->toContain('post.location === location')
        ->and($pick)->toContain('postItems(posts, location)')
        ->and($pick)->toContain("kind === 'news'")
        ->and($source)->toContain('From Instagram')
        ->and(file_exists(resource_path('js/configs/instagram-posts.ts')))->toBeFalse();
});

test('the reference list is a two-column grid on a phone and a strip on desktop', function () {
    $pick = file_get_contents(resource_path('js/components/simedia/create/CreatePickDialog.tsx'));
    $setup = file_get_contents(resource_path('js/components/simedia/create/CreateSetupDialog.tsx'));

    // The step body scrolls on a phone; without `min-w-0` a 1348px strip grew the flex column
    // instead of being clipped by it.
    expect($setup)->toContain('min-h-0 min-w-0 flex-1 flex-col')
        // A phone gets a grid that flows down the sheet; the strip needed a sideways gesture the
        // screen had no reason to ask for, and left most of the viewport blank.
        ->and($pick)->toContain('grid-cols-2')
        ->and($pick)->toContain('md:flex')
        ->and($pick)->toContain('md:overflow-x-auto')
        // Desktop keeps the strip's own scrolling: snap points land a card at a time and the
        // browser owns the gesture. A hand-written wheel handler fought the snap points, so there
        // must not be one.
        ->and($pick)->toContain('md:snap-x md:snap-mandatory')
        ->and($pick)->toContain('md:touch-pan-x')
        ->and($pick)->not->toContain("addEventListener('wheel'")
        // The chevrons belong to the strip only; a grid has no sideways edge.
        ->and($pick)->toContain('CaretLeftIcon')
        ->and($pick)->toContain('CaretRightIcon')
        ->and($pick)->toContain('disabled={atStart}')
        ->and($pick)->toContain('disabled={atEnd}')
        ->and($pick)->toContain('hidden size-8 -translate-y-1/2 items-center justify-center rounded-full transition-opacity disabled:pointer-events-none disabled:opacity-0 md:flex')
        // A hidden scrollbar needs an edge cue, as a mask on the element that owns the clip (`ul`),
        // not overlay spans above it: a span is a second composited layer, and at a fractional DPR
        // its edge drifted from the clipped card edge, leaving a sliver of card as a hard line.
        // It is desktop-only now, so it hangs off an `md:` arbitrary property.
        ->and($pick)->toContain("'--strip-mask': edgeMask(atStart, atEnd)")
        ->and($pick)->toContain('md:[mask-image:var(--strip-mask)]')
        ->and($pick)->toContain('const edgeMask')
        ->and($pick)->not->toContain('from-popover')
        ->and($pick)->not->toContain('edge-fade')
        // The selection ring is inset, so a selected card clipped at the edge cannot show its ring
        // as a line outside the card. The focus ring is a separate concern and may stay outset.
        ->and($pick)->toContain('ring-primary ring-2 ring-inset')
        ->and($pick)->not->toContain('ring-primary ring-2 ring-offset-2')
        // The chevron ink is the surface's opposite, so it stays visible on top of the fade.
        ->and($pick)->toContain('text-foreground absolute top-1/2 left-1')
        ->and($pick)->toContain('text-foreground absolute top-1/2 right-1');
});
