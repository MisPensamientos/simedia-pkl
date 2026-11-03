<?php

test('the brand is the wordmark SIMEDIA, not the logo images', function () {
    $sidebar = file_get_contents(resource_path('js/components/layout/Sidebar.tsx'));
    $login = file_get_contents(resource_path('js/pages/auth/login.tsx'));

    // The Product Owner replaced both logo lockups with the wordmark, set bold.
    expect($sidebar)->toContain('SIMEDIA')
        ->and($sidebar)->not->toContain('Logo 1')
        ->and($login)->toContain('SIMEDIA')
        ->and($login)->not->toContain('Logo 2')
        // Bold is the Product Owner's explicit instruction; the wordmark carries no image alt.
        ->and($sidebar)->toContain('font-bold')
        ->and($login)->toContain('font-bold')
        // The wordmark is the label alone: no glyph or colour dot beside it.
        ->and($sidebar)->not->toContain('bg-brand')
        ->and($sidebar)->toContain('<span className={cn(labelClass, \'font-heading text-xl font-bold tracking-tight\')}>');
});

test('the collapsed rail still shows the wordmark once it widens', function () {
    $sidebar = file_get_contents(resource_path('js/components/layout/Sidebar.tsx'));

    // The rail clips its label at zero width while collapsed; the wordmark must use the same
    // reveal so it is not cut off when the rail widens on hover.
    expect($sidebar)->toContain('labelClass')
        ->and($sidebar)->toContain('aria-label={`${themeConfig.appName} home`}');
});
