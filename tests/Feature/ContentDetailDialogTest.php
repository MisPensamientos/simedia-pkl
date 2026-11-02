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
        ->and($file)->toContain('ArrowRightIcon');
});

test('the panel shows the caption, hashtags and the three facts', function () {
    $file = file_get_contents(resource_path('js/components/simedia/content/ContentDetailDialog.tsx'));

    expect($file)->toContain('whitespace-pre-line')
        ->and($file)->toContain('hashtags')
        ->and($file)->toContain('Ratio')
        ->and($file)->toContain('Updated')
        ->and($file)->toContain('Versions')
        ->and($file)->toContain('relativeTime');
});
