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
