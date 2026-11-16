<?php

test('the login page uses the token-backed background paths as its background', function () {
    $login = file_get_contents(resource_path('js/pages/auth/login.tsx'));
    $field = file_get_contents(resource_path('js/components/kokonutui/background-paths.tsx'));

    expect($login)->toContain("from '@/components/kokonutui/background-paths'")
        ->and($login)->toContain('<BackgroundPaths')
        ->and($login)->toContain('min-h-svh')
        ->and($field)->toContain('bg-background')
        ->and($field)->toContain('text-muted-foreground')
        ->and($field)->not->toContain('bg-white')
        ->and($field)->not->toContain('bg-zinc-950')
        ->and($field)->not->toContain('text-zinc-');
});
