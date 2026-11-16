<?php

test('the merged reference step owns the source tabs and slide count', function () {
    $pick = file_get_contents(resource_path('js/components/simedia/create/CreatePickDialog.tsx'));
    $setup = file_get_contents(resource_path('js/components/simedia/create/CreateSetupDialog.tsx'));

    expect($pick)->toContain("<TabsTrigger value='news'")
        ->and($pick)->toContain("<TabsTrigger value='instagram'")
        ->and($pick)->toContain('slideCount')
        ->and($pick)->toContain('reference-slides')
        ->and($pick)->not->toContain('segmented-control')
        ->and($setup)->not->toContain('CreateSourceDialog')
        ->and(file_exists(resource_path('js/components/simedia/create/CreateSourceDialog.tsx')))->toBeFalse();
});

test('instagram posts follow the account province and have no scope radio', function () {
    $types = file_get_contents(resource_path('js/types/narvia-types.ts'));
    $pick = file_get_contents(resource_path('js/components/simedia/create/CreatePickDialog.tsx'));

    expect($types)->toContain('location: string')
        ->and($pick)->toContain('post.location === location')
        ->and($pick)->toContain('postItems(posts, location)')
        ->and($pick)->toContain("activeKind === 'news'")
        ->and($pick)->toContain("activeKind === 'instagram'")
        ->and(file_exists(resource_path('js/configs/instagram-posts.ts')))->toBeFalse();
});

test('the reference list is a grid and no longer a horizontal strip', function () {
    $pick = file_get_contents(resource_path('js/components/simedia/create/CreatePickDialog.tsx'));
    $card = file_get_contents(resource_path('js/components/simedia/reference/ReferenceCard.tsx'));

    expect($pick)->toContain('grid-cols-2')
        ->and($pick)->toContain('md:grid-cols-4')
        ->and($pick)->toContain('overflow-y-auto')
        ->and($pick)->not->toContain('overflow-x-auto')
        ->and($pick)->not->toContain('CarouselArrow')
        ->and($pick)->not->toContain('edgeMask')
        ->and($card)->toContain('ring-primary ring-2 ring-inset')
        ->and($card)->not->toContain('ring-primary ring-2 ring-offset-2');
});
