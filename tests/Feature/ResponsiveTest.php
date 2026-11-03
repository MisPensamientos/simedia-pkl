<?php

test('the viewport opts into the safe area the layout already respects', function () {
    $blade = file_get_contents(resource_path('views/app.blade.php'));

    // The bottom nav and footer already pad by `env(safe-area-inset-bottom)`, but that env is
    // zero unless the viewport sets `viewport-fit=cover` — so on a notched iPhone the padding did
    // nothing and the bar sat under the home indicator.
    expect($blade)->toContain('viewport-fit=cover')
        ->and($blade)->toContain('width=device-width');
});

test('the metric chip fits inside a narrow phone tile', function () {
    $tile = file_get_contents(resource_path('js/components/simedia/content/MediaTile.tsx'));

    // At 320px a grid column is 138px, narrower than three counts in one row.
    expect($tile)->toContain('flex-wrap')
        ->and($tile)->toContain('max-w-full')
        ->and($tile)->toContain('sm:gap-x-3');
});
