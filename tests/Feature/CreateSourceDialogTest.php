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

test('instagram posts follow the account province and have no scope switch', function () {
    $types = file_get_contents(resource_path('js/types/narvia-types.ts'));
    $pick = file_get_contents(resource_path('js/components/simedia/create/CreatePickDialog.tsx'));
    $source = file_get_contents(resource_path('js/components/simedia/create/CreateSourceDialog.tsx'));

    // The server scrapes per province, so a post carries its location and no national/local edition.
    expect($types)->toContain('location: string')
        ->and($pick)->toContain('post.location === location')
        ->and($pick)->toContain('postItems(posts, location)')
        ->and($source)->toContain("selected === 'news' ?")
        ->and(file_exists(resource_path('js/configs/instagram-posts.ts')))->toBeFalse();
});
