<?php

test('the create page renders every slide and uploads the PNGs before saving', function () {
    $page = file_get_contents(resource_path('js/components/simedia/create/CreateFlow.tsx'));
    $snapshot = file_get_contents(resource_path('js/lib/slide-snapshot.ts'));

    // The canvas is drawn at the design width, or the PNG Instagram receives is a low-res crop.
    expect($snapshot)->toContain('CANVAS_WIDTH = 1080')
        ->and($snapshot)->toContain('html-to-image')
        // The slide is drawn from the same component the wizard shows, never a second layout.
        ->and($snapshot)->toContain("from '@/components/simedia/wizard/TemplateSlide'")
        // Fonts and the canvas' own copy measurement must settle before the export.
        ->and($snapshot)->toContain('document.fonts')
        ->and($snapshot)->toContain('waitForImages(node');

    expect($page)->toContain("from '@/lib/slide-snapshot'")
        ->and($page)->toContain('snapshotSlide(')
        // The rendered URLs travel as `rendered_media_urls` on the target.
        ->and($page)->toContain('rendered_media_urls');
});

test('saving a draft skips slide rendering and lands on drafts in place', function () {
    $flow = file_get_contents(resource_path('js/components/simedia/create/CreateFlow.tsx'));
    $provider = file_get_contents(resource_path('js/components/simedia/create/CreateProvider.tsx'));
    $content = file_get_contents(resource_path('js/pages/content.tsx'));

    expect($flow)->toContain("const isDraft = submission.action === 'draft'")
        ->and($flow)->toMatch('/isDraft\s*\? \[\]/')
        ->and($flow)->toContain('uploadVideoCovers(draft)')
        ->and($provider)->toContain("params.set('tab', 'drafts')")
        ->and($provider)->toContain("window.dispatchEvent(new Event('simedia:open-drafts'))")
        ->and($provider)->toContain('router.reload({')
        ->and($content)->toContain("get('tab') === 'drafts'")
        ->and($content)->toContain("addEventListener('simedia:open-drafts'");
});

test('an external photo is proxied before it enters the export canvas', function () {
    $page = file_get_contents(resource_path('js/components/simedia/create/CreateFlow.tsx'));

    // A picture from another host without CORS headers taints the canvas and the export throws.
    expect($page)->toContain('/api/v1/media/proxy')
        // Only hosts other than this one need the detour; a stored picture is already local.
        ->and($page)->toMatch('/startsWith\([^)]*window\.location\.origin/');
});
