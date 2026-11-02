<?php

test('a tile is an edge to edge 4:5 picture with no card footer', function () {
    $file = file_get_contents(resource_path('js/components/simedia/content/MediaTile.tsx'));

    expect($file)->toContain('aspect-[4/5]')
        ->and(substr_count($file, 'aspect-[4/5]'))->toBe(1)
        ->and($file)->toContain('object-cover')
        ->and($file)->toContain("aria-haspopup='dialog'")
        ->and($file)->toContain('onOpen')
        ->and($file)->toContain('ImageSquareIcon')
        ->and($file)->toContain('[title, stateLabel, time, meta]')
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
