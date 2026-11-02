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
    $mock = file_get_contents(resource_path('js/mock/wizard.ts'));

    // 6 national + 2 national posts; 6 local + 3 local posts.
    expect($types)->toContain("scope: 'national' | 'local'")
        ->and($pick)->toContain('posts.filter((item) => item.scope === scope)')
        ->and($pick)->not->toContain('Instagram posts are never filtered')
        ->and(substr_count($mock, "scope: 'national'"))->toBe(8)
        ->and(substr_count($mock, "scope: 'local'"))->toBe(9);
});
