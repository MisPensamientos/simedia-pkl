<?php

test('css app contains the design tokens', function () {
    $css = file_get_contents(resource_path('css/app.css'));

    expect($css)->toContain('--brand:')
        ->and($css)->toContain('--background:')
        ->and($css)->toContain('.dark')
        ->and($css)->toContain('--radius:')
        ->and($css)->toContain('--chart-5:')
        // The card's hover scrim is a token, not a raw black.
        ->and($css)->toContain('--scrim:');
});

test('app entry imports the four font families', function () {
    $entry = strtolower(file_get_contents(resource_path('js/app.tsx')));

    foreach (['newsreader', 'inter', 'jetbrains-mono', 'archivo'] as $family) {
        expect($entry)->toContain($family);
    }
});

test('the shadcn data variants map onto the attributes base ui emits', function () {
    $css = file_get_contents(resource_path('css/app.css'));

    // Without these, `data-horizontal:` fell back to a bare `[data-horizontal]` selector while Base
    // UI marks orientation with `data-orientation`, so the slider track rendered 0px tall.
    expect($css)->toContain('@custom-variant data-horizontal')
        ->and($css)->toContain('@custom-variant data-vertical')
        ->and($css)->toContain('[data-orientation=')
        ->and($css)->toContain('@custom-variant data-checked')
        ->and($css)->toContain('@custom-variant data-open')
        ->and($css)->toContain('@custom-variant data-closed');
});
