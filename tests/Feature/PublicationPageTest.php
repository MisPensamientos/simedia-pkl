<?php

test('draft strip scrolls horizontally and has its own empty state', function () {
    $file = file_get_contents(resource_path('js/components/simedia/content/DraftStrip.tsx'));

    expect($file)->toContain('export const DraftStrip')
        ->and($file)->toContain('overflow-x-auto')
        ->and($file)->toContain('snap-x')
        ->and($file)->toContain('no-scrollbar')
        ->and($file)->toContain('scroll-pl-1')
        ->and($file)->toContain('shrink-0')
        ->and($file)->toContain('snap-start')
        ->and($file)->toContain('relativeTime')
        ->and($file)->toContain('SimediaEmptyState')
        ->and($file)->toContain('w-[212px]')
        ->and($file)->toContain('MediaTile')
        ->and($file)->toContain('onOpen')
        ->and($file)->toContain('No drafts yet')
        ->and($file)->toContain("aria-labelledby='drafts-heading'")
        ->and($file)->not->toContain("from '@inertiajs/react'");
});

test('the published grid is uniform and needs no dense flow', function () {
    $file = file_get_contents(resource_path('js/components/simedia/content/ContentGrid.tsx'));

    expect($file)->toContain('md:grid-cols-4')
        ->and($file)->toContain('grid-cols-2')
        ->and($file)->toContain('gap-3')
        ->and($file)->toContain('MediaTile')
        ->and($file)->toContain('GridRow')
        ->and($file)->toContain('rows.slice(0, visibleCount)')
        ->and($file)->toContain('visibleCount')
        ->and($file)->not->toContain('row-span')
        ->and($file)->not->toContain('col-span')
        ->and($file)->toContain('SimediaEmptyState')
        ->and($file)->toContain('Nothing published yet')
        ->and($file)->toContain("aria-labelledby='published-heading'");
});

test('publication page shows the draft strip above the publication grid', function () {
    $page = file_get_contents(resource_path('js/pages/publication.tsx'));

    expect($page)->toContain('buildPublicationGrid(MOCK_CONTENTS, MOCK_PUBLICATIONS, MOCK_ACCOUNTS)')
        ->and($page)->toContain('SimediaPageHeader')
        ->and($page)->toContain('Drafts waiting to go out, and the posts already live.')
        ->and($page)->not->toContain('/api/v1')
        ->and(strpos($page, '<DraftStrip'))->not->toBeFalse()
        ->and(strpos($page, '<ContentGrid'))->not->toBeFalse()
        ->and(strpos($page, '<DraftStrip'))->toBeLessThan(strpos($page, '<ContentGrid'));
});
