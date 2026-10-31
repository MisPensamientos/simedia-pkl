<?php

test('css app contains the design tokens', function () {
    $css = file_get_contents(resource_path('css/app.css'));

    expect($css)->toContain('--brand:')
        ->and($css)->toContain('--background:')
        ->and($css)->toContain('.dark')
        ->and($css)->toContain('--radius:')
        ->and($css)->toContain('--chart-5:');
});

test('app entry imports the four font families', function () {
    $entry = strtolower(file_get_contents(resource_path('js/app.tsx')));

    foreach (['newsreader', 'inter', 'jetbrains-mono', 'archivo'] as $family) {
        expect($entry)->toContain($family);
    }
});
