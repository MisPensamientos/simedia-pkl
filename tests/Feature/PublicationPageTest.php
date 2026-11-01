<?php

test('draft strip scrolls horizontally and has its own empty state', function () {
    $file = file_get_contents(resource_path('js/components/simedia/publication/DraftStrip.tsx'));

    expect($file)->toContain('export const DraftStrip')
        ->and($file)->toContain('overflow-x-auto')
        ->and($file)->toContain('snap-x')
        ->and($file)->toContain('no-scrollbar')
        ->and($file)->toContain('scroll-pl-1')
        ->and($file)->toContain('shrink-0')
        ->and($file)->toContain('snap-start')
        ->and($file)->toContain('relativeTime')
        ->and($file)->toContain('SimediaEmptyState')
        ->and($file)->toContain('aspect-[4/5]')
        ->and($file)->toContain("from '@inertiajs/react'")
        ->and($file)->toContain('/simedia/content/')
        ->and($file)->toContain('ImageSquareIcon')
        ->and($file)->toContain('No drafts yet')
        ->and($file)->toContain("aria-labelledby='drafts-heading'")
        ->and($file)->toContain('line-clamp-2');
});

test('publication bento spans only the newest tile and needs no dense flow', function () {
    $file = file_get_contents(resource_path('js/components/simedia/publication/PublicationBento.tsx'));

    expect($file)->toContain('md:grid-cols-4')
        ->and($file)->toContain('grid-cols-2')
        ->and($file)->toContain('gap-3')
        ->and($file)->toContain('md:col-span-2')
        ->and($file)->toContain('md:row-span-2')
        ->and(substr_count($file, 'row-span-2'))->toBe(1)
        ->and($file)->toContain('index === 0')
        ->and($file)->not->toContain('grid-flow-row-dense')
        ->and($file)->toContain('SimediaEmptyState')
        ->and($file)->toContain('relativeTime')
        ->and($file)->toContain('Nothing published yet')
        ->and($file)->toContain('Unassigned')
        ->and($file)->toContain('aspect-square')
        ->and($file)->toContain('aria-label')
        ->and($file)->toContain('stateLabel')
        ->and($file)->toContain('publishedAgo');
});

test('publication page shows the draft strip above the publication bento', function () {
    $page = file_get_contents(resource_path('js/pages/publication.tsx'));

    expect($page)->toContain('buildPublicationGrid(MOCK_CONTENTS, MOCK_PUBLICATIONS, MOCK_ACCOUNTS)')
        ->and($page)->toContain('SimediaPageHeader')
        ->and($page)->toContain('Drafts waiting to go out, and the posts already live.')
        ->and($page)->not->toContain('/api/v1')
        ->and(strpos($page, '<DraftStrip'))->not->toBeFalse()
        ->and(strpos($page, '<PublicationBento'))->not->toBeFalse()
        ->and(strpos($page, '<DraftStrip'))->toBeLessThan(strpos($page, '<PublicationBento'));
});
