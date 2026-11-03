<?php

test('the detail route and page are gone', function () {
    $routes = file_get_contents(base_path('routes/web.php'));

    expect($routes)->not->toContain("'/content/{id}'")
        ->and(resource_path('js/pages/content-detail.tsx'))->not->toBeFile();
});

test('the detail is a dialog with a 24rem panel and no thumbnail rail', function () {
    $file = file_get_contents(resource_path('js/components/simedia/content/ContentDetailDialog.tsx'));

    expect($file)->toContain('<Dialog open')
        ->and($file)->toContain('24rem')
        ->and($file)->toContain('object-cover')
        ->and($file)->not->toContain("role='tab'")
        ->and($file)->not->toContain('<details')
        ->and($file)->not->toContain('<textarea')
        ->and($file)->not->toContain('Prompt');
});

test('carousel controls appear only with more than one slide', function () {
    $file = file_get_contents(resource_path('js/components/simedia/content/ContentDetailDialog.tsx'));

    expect($file)->toContain('slides.length > 1')
        ->and($file)->toContain('{many && (')
        ->and($file)->toContain('aria-live')
        ->and($file)->toContain('ArrowLeftIcon')
        ->and($file)->toContain('ArrowRightIcon')
        // The dots replace the "1 / 3" counter; the position is read out instead of printed.
        ->and($file)->toContain('SlideDots')
        ->and($file)->not->toContain('{index + 1} / {slides.length}');
});

test('the panel shows the caption, hashtags and the three facts', function () {
    $file = file_get_contents(resource_path('js/components/simedia/content/ContentDetailDialog.tsx'));

    expect($file)->toContain('whitespace-pre-line')
        ->and($file)->toContain('hashtags')
        ->and($file)->toContain('Ratio')
        ->and($file)->toContain('Updated')
        // The card detail counts slides, not stored versions: slides is what the carousel shows.
        ->and($file)->toContain('Slides')
        ->and($file)->not->toContain('Versions')
        ->and($file)->toContain('relativeTime');
});

test('the header names the account location rather than the content type and mode', function () {
    $file = file_get_contents(resource_path('js/components/simedia/content/ContentDetailDialog.tsx'));

    // "Single Image · Manual" restated the wizard's choices; the location is the fact a reader
    // needs to know which outlet this post belongs to.
    expect($file)->toContain('account?.location')
        ->and($file)->not->toContain('content.content_type')
        ->and($file)->not->toContain('publication?.mode');
});

test('the analytics detail drops the published badge', function () {
    $file = file_get_contents(resource_path('js/components/simedia/content/ContentDetailDialog.tsx'));

    // Analytics lists published posts only, so the badge would say "Published" on every card.
    expect($file)->toContain('{!stats && (')
        ->and($file)->toContain('stateLabel');
});
