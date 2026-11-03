<?php

test('a tile is an edge to edge 4:5 picture with no card footer', function () {
    $file = file_get_contents(resource_path('js/components/simedia/content/MediaTile.tsx'));

    expect($file)->toContain('aspect-[4/5]')
        ->and(substr_count($file, 'aspect-[4/5]'))->toBe(1)
        ->and($file)->toContain('object-cover')
        ->and($file)->toContain("aria-haspopup='dialog'")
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

test('the grid is uniform and has no bento spans', function () {
    $file = file_get_contents(resource_path('js/components/simedia/content/ContentGrid.tsx'));

    expect($file)->toContain('export const ContentGrid')
        ->and($file)->toContain('MediaTile')
        ->and($file)->toContain('grid-cols-2')
        ->and($file)->toContain('md:grid-cols-4')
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

test('the draft strip shows that it continues past its right edge', function () {
    $file = file_get_contents(resource_path('js/components/simedia/content/DraftStrip.tsx'));
    $css = file_get_contents(resource_path('css/app.css'));

    // The scrollbar is deliberately hidden, so without an edge cue the strip looks complete at
    // the first card and the rest is never discovered. The mask follows the scroll position so
    // the fade disappears once the last card is reached.
    expect($css)->toContain('@utility edge-fade')
        ->and($file)->toContain('edge-fade')
        ->and($file)->toContain('onScroll')
        ->and($file)->toContain('scrollLeft')
        ->and($file)->toContain('scrollWidth');
});
