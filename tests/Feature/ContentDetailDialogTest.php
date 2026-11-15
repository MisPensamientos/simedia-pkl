<?php

test('the detail route and page are gone', function () {
    $routes = file_get_contents(base_path('routes/web.php'));

    expect($routes)->not->toContain("'/content/{id}'")
        ->and(resource_path('js/pages/content-detail.tsx'))->not->toBeFile();
});

test('the detail is a flip card inside the dialog shell', function () {
    $file = file_get_contents(resource_path('js/components/simedia/content/ContentDetailDialog.tsx'));

    // The post on the front, its writing on the back: one surface turned over, not a facts panel
    // beside the picture. The dialog shell stays because it already owns Escape, focus and the
    // returning focus to the card that opened it.
    expect($file)->toContain('CardFlip')
        ->and($file)->toContain('<Dialog open')
        ->and($file)->toContain('front={front}')
        ->and($file)->toContain('back={back}')
        ->and($file)->toContain('onFlippedChange')
        ->and($file)->not->toContain('24rem')
        ->and($file)->not->toContain("role='tab'")
        ->and($file)->not->toContain('<details')
        ->and($file)->not->toContain('<textarea')
        ->and($file)->not->toContain('Prompt');
});

test('the card turns horizontally, stays still, and a press turns it', function () {
    $page = file_get_contents(resource_path('js/components/simedia/content/ContentDetailDialog.tsx'));
    $card = file_get_contents(resource_path('js/components/kokonutui/card-flip.tsx'));

    // A coin turn (axis y) is what "horizontal flip" means here. There is no turn button: both faces
    // are the control, and a press on the card turns it over. Buttons keep their own click because
    // the card ignores presses that start on them.
    expect($page)->toContain("axis='y'")
        ->and($page)->toContain('Flip for details')
        ->and($page)->not->toContain('Turn back')
        ->and($page)->not->toContain('onClick={() => setFlipped')
        ->and($card)->toContain('closest(INTERACTIVE)')
        ->and($card)->toContain('prefers-reduced-motion')
        // The card only turns: one CSS transition between the two faces, no cursor tilt, no drag and
        // no spring, so it never follows the pointer or overshoots when it lands. It is also one
        // flat surface: no stacked slices behind it and no shadow under it.
        ->and($card)->toContain('(180deg)')
        ->and($card)->toContain('transition-transform')
        ->and($card)->not->toContain('DEG_PER_PX')
        ->and($card)->not->toContain('TILT')
        ->and($card)->not->toContain('LIFT')
        ->and($card)->not->toContain('SLICE_DEPTHS')
        ->and($card)->not->toContain('translateZ')
        ->and($card)->not->toContain('shadow-');
});

test('the dialog panel is invisible so only the card shows', function () {
    $file = file_get_contents(resource_path('js/components/simedia/content/ContentDetailDialog.tsx'));

    // The card turns inside the dialog, and a turn narrows it by projection: any background or ring
    // on the panel shows through as a grey frame behind the card. The panel stays for position,
    // focus and Escape, but it paints nothing.
    expect($file)->toContain('bg-transparent')
        ->and($file)->toContain('ring-0')
        // The close button keeps its own surface, so it never depends on the panel behind it.
        ->and($file)->toContain('bg-background/90');
});

test('the front face carries the post and its carousel', function () {
    $file = file_get_contents(resource_path('js/components/simedia/content/ContentDetailDialog.tsx'));

    expect($file)->toContain('slides.length > 1')
        ->and($file)->toContain('{many && (')
        ->and($file)->toContain('aria-live')
        ->and($file)->toContain('CarouselArrow')
        ->and($file)->toContain('SlideTrack')
        ->and($file)->toContain('ContentPreview')
        ->and($file)->toContain('SlideDots')
        // A card with no media says so instead of counting a blank slide.
        ->and($file)->toContain('No media')
        ->and($file)->not->toContain('{index + 1} / {slides.length}');
});

test('the back face carries the caption, hashtags and the three facts', function () {
    $file = file_get_contents(resource_path('js/components/simedia/content/ContentDetailDialog.tsx'));

    expect($file)->toContain('whitespace-pre-line')
        ->and($file)->toContain('hashtags')
        ->and($file)->toContain('Ratio')
        ->and($file)->toContain('Updated')
        // The card detail counts slides, not stored versions: slides is what the carousel shows.
        ->and($file)->toContain('Slides')
        ->and($file)->not->toContain('Versions')
        ->and($file)->toContain('relativeTime')
        // The writing scrolls inside the back face; a long caption must not grow the card.
        ->and($file)->toContain('overflow-y-auto');
});

test('the header names the account location rather than the content type and mode', function () {
    $file = file_get_contents(resource_path('js/components/simedia/content/ContentDetailDialog.tsx'));

    // "Single Image · Manual" restated the wizard's choices; the location is the fact a reader
    // needs to know which outlet this post belongs to.
    expect($file)->toContain('account?.location')
        // The content type is read only for the Reels play mark, never printed as the header.
        ->and($file)->not->toContain('{content.content_type}')
        ->and($file)->not->toContain('publication?.mode');
});

test('the analytics detail drops the published badge', function () {
    $file = file_get_contents(resource_path('js/components/simedia/content/ContentDetailDialog.tsx'));

    // Analytics lists published posts only, so the badge would say "Published" on every card.
    expect($file)->toContain('{!stats && (')
        ->and($file)->toContain('stateLabel');
});

test('the detail card keeps its aspect instead of stretching to a fixed box', function () {
    $file = file_get_contents(resource_path('js/components/simedia/content/ContentDetailDialog.tsx'));
    $size = file_get_contents(resource_path('js/lib/detail-card.ts'));

    expect($file)->toContain('detailCardSize(content.aspect)')
        ->and($size)->toContain('export const detailCardSize')
        ->and($size)->toContain('CARD_MAX_HEIGHT')
        ->and($size)->toContain('CARD_FOOTER')
        ->and($size)->toContain("aspect === '1/1'")
        ->and($size)->toContain("aspect === '9/16'")
        ->and($size)->toContain('const height = `calc(${width}')
        ->and($file)->not->toContain('[--flip-height:min(640px')
        ->and($file)->not->toContain('const dialogWidth =');
});

test('a failed publication can be retried from the detail card', function () {
    $file = file_get_contents(resource_path('js/components/simedia/content/ContentDetailDialog.tsx'));

    expect($file)->toContain("publication?.state === 'FAILED'")
        ->and($file)->toContain("content.status === 'Draft'")
        ->and($file)->toContain('Retry publication')
        ->and($file)->toContain("fetch('/api/v1/contents/publish'")
        ->and($file)->toContain('router.reload()')
        ->and($file)->toContain('ArrowsClockwiseIcon');
});

test('every carousel uses the shared inverse-circle arrow', function () {
    $arrow = file_get_contents(resource_path('js/components/simedia/CarouselArrow.tsx'));

    expect($arrow)->toContain('bg-foreground text-background')
        ->and($arrow)->toContain('z-[5]')
        ->and($arrow)->toContain('CaretLeftIcon')
        ->and($arrow)->toContain('CaretRightIcon')
        ->and($arrow)->toContain("variant === 'compact'");

    foreach ([
        'js/components/simedia/accounts/AccountTemplateCarousel.tsx',
        'js/components/simedia/content/ContentDetailDialog.tsx',
        'js/components/simedia/content/DraftStrip.tsx',
        'js/components/simedia/create/CreatePickDialog.tsx',
        'js/components/simedia/wizard/DetailStep.tsx',
        'js/components/simedia/wizard/PublicationStep.tsx',
    ] as $file) {
        expect(file_get_contents(resource_path($file)))
            ->toContain('CarouselArrow')
            ->not->toContain('CaretLeftIcon')
            ->not->toContain('CaretRightIcon');
    }
});
