<?php

test('the source dialog selects first and advances with next', function () {
    $file = file_get_contents(resource_path('js/components/simedia/create/CreateSourceDialog.tsx'));

    expect($file)->toContain('Switch')
        ->and($file)->toContain('aria-expanded')
        ->and($file)->toContain('aria-controls')
        ->and($file)->toContain('canNext')
        ->and($file)->toContain('disabled={!canNext}')
        ->and($file)->toContain("'Nasional'")
        ->and($file)->toContain("'Lokal'")
        ->and($file)->toContain('flex-wrap')
        ->and($file)->not->toContain("source.value === 'news' &&")
        ->and($file)->not->toContain("selected === 'instagram' ? 'national'")
        ->and($file)->not->toContain('onClick={() => onSelect(source.value');
});

test('instagram posts carry a scope and are filtered like articles', function () {
    $types = file_get_contents(resource_path('js/types/narvia-types.ts'));
    $pick = file_get_contents(resource_path('js/components/simedia/create/CreatePickDialog.tsx'));
    $posts = file_get_contents(resource_path('js/configs/instagram-posts.ts'));

    // The client catalogue keeps both editions; news is a server list now and is filtered the same way.
    expect($types)->toContain("scope: 'national' | 'local'")
        ->and($pick)->toContain('posts.filter((item) => item.scope === scope)')
        ->and($pick)->not->toContain('Instagram posts are never filtered')
        ->and(substr_count($posts, "scope: 'national'"))->toBe(2)
        ->and(substr_count($posts, "scope: 'local'"))->toBe(3);
});
