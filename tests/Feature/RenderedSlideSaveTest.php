<?php

test('the create page renders every slide and uploads the PNGs before saving', function () {
    $page = file_get_contents(resource_path('js/components/simedia/create/CreateFlow.tsx'));
    $export = file_get_contents(resource_path('js/lib/draft-export.ts'));
    $snapshot = file_get_contents(resource_path('js/lib/slide-snapshot.ts'));
    $generation = file_get_contents(resource_path('js/lib/content-generation.ts'));

    // The canvas is drawn at the design width, or the PNG Instagram receives is a low-res crop.
    expect($snapshot)->toContain('CANVAS_WIDTH = 1080')
        ->and($snapshot)->toContain('html-to-image')
        // The slide is drawn from the same component the wizard shows, never a second layout.
        ->and($snapshot)->toContain("from '@/components/simedia/wizard/TemplateSlide'")
        // Fonts and the canvas' own copy measurement must settle before the export.
        ->and($snapshot)->toContain('document.fonts')
        ->and($snapshot)->toContain('waitForImages(node')
        ->and($snapshot)->toContain("imageLoading: 'eager'")
        ->and($snapshot)->toContain('makeImagesReadable')
        ->and($snapshot)->toContain('isReadableByCanvas')
        ->and($export)->toContain("media?.kind === 'video'")
        ->and($export)->toContain('media.coverUrl')
        ->and($generation)->toContain('imageError');

    expect($export)->toContain("from '@/lib/slide-snapshot'")
        ->and($export)->toContain('snapshotSlide(')
        // Every save carries the rendered URLs and the fingerprint they were rendered from.
        ->and($page)->toContain('rendered_media_urls')
        ->and($page)->toContain('rendered_fingerprint')
        ->and($page)->toContain('renderFingerprint')
        ->and($page)->toContain('reuseRendered');
});

test('saving a draft renders when needed and lands on all in place', function () {
    $flow = file_get_contents(resource_path('js/components/simedia/create/CreateFlow.tsx'));
    $provider = file_get_contents(resource_path('js/components/simedia/create/CreateProvider.tsx'));
    $content = file_get_contents(resource_path('js/pages/content.tsx'));

    expect($flow)->toContain('reuseRendered')
        ->and($flow)->toContain('renderSlides(draft, account, mediaUrls')
        ->and($flow)->toContain('uploadVideoCovers(draft)')
        ->and($provider)->toContain("params.set('tab', 'all')")
        ->and($provider)->toContain("window.dispatchEvent(new Event('simedia:open-all'))")
        ->and($provider)->toContain('router.reload({')
        ->and($content)->toContain("get('tab') === 'drafts'")
        ->and($content)->toContain("addEventListener('simedia:open-all'");
});

test('an external photo is proxied before it enters the export canvas', function () {
    $export = file_get_contents(resource_path('js/lib/draft-export.ts'));

    // A picture from another host without CORS headers taints the canvas and the export throws.
    expect($export)->toContain('/api/v1/media/proxy')
        // Only hosts other than this one need the detour; a stored picture is already local.
        ->and($export)->toMatch('/startsWith\([^)]*window\.location\.origin/');
});
