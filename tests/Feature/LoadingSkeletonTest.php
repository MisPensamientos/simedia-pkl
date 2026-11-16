<?php

test('every module renders a skeleton while Inertia replaces the page', function () {
    $app = file_get_contents(resource_path('js/app.tsx'));
    $boundary = file_get_contents(resource_path('js/components/simedia/loading/PageLoadingBoundary.tsx'));
    $skeleton = file_get_contents(resource_path('js/components/simedia/loading/PageSkeleton.tsx'));

    expect($app)->toContain('PageLoadingBoundary')
        ->and($boundary)->toContain("router.on('start'")
        ->and($boundary)->toContain("router.on('finish'")
        ->and($boundary)->toContain("router.on('error'")
        ->and($boundary)->toContain('visit.only.length > 0')
        ->and($skeleton)->toContain("module === 'dashboard'")
        ->and($skeleton)->toContain("module === 'content'")
        ->and($skeleton)->toContain("module === 'schedule'")
        ->and($skeleton)->toContain("module === 'analytics'")
        ->and($skeleton)->toContain("module === 'accounts'")
        ->and($skeleton)->toContain("module === 'sentiment'")
        ->and($skeleton)->toContain("module === 'batch'")
        ->and($boundary)->toContain("pathname.includes('/sentiment')")
        ->and($boundary)->toContain("pathname.includes('/batch')")
        ->and($skeleton)->toContain('ReferenceGrid')
        ->and($skeleton)->toContain('lg:grid-cols-7');
});

test('content images reserve their card while loading', function () {
    $tile = file_get_contents(resource_path('js/components/simedia/content/MediaTile.tsx'));

    expect($tile)->toContain('imageLoaded')
        ->and($tile)->toContain('<Skeleton')
        ->and($tile)->toContain("loading='lazy'")
        ->and($tile)->toContain("decoding='async'")
        ->and($tile)->toContain('onError={() => setImageLoaded(true)}');
});
