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
        ->and($pick)->toContain("Follows account province · {location ?? 'No province set'}")
        ->and($pick)->toContain('<ScrollArea')
        ->and($pick)->not->toContain('overflow-x-auto')
        ->and($pick)->not->toContain('CarouselArrow')
        ->and($pick)->not->toContain('edgeMask')
        ->and($card)->toContain('ring-primary ring-2 ring-inset')
        ->and($card)->not->toContain('ring-primary ring-2 ring-offset-2');
});

test('the reference dialog keeps its header and footer fixed across source tabs', function () {
    $pick = file_get_contents(resource_path('js/components/simedia/create/CreatePickDialog.tsx'));
    $setup = file_get_contents(resource_path('js/components/simedia/create/CreateSetupDialog.tsx'));

    expect($pick)->toContain('h-14 shrink-0')
        ->and($pick)->toContain('h-11 shrink-0')
        ->and($pick)->toContain('min-h-0 flex-1')
        ->and($pick)->toContain("className='h-full'")
        ->and($setup)->toContain('flex shrink-0 flex-col gap-3')
        ->and($setup)->toContain('flex shrink-0 items-center justify-between border-t')
        ->and($setup)->toContain('flex! w-[64rem]! flex-col! md:h-[min(56rem,calc(100dvh-2rem))]! overflow-hidden!');
});

test('switching to instagram keeps the article scope unchanged', function () {
    $flow = file_get_contents(resource_path('js/components/simedia/create/CreateFlow.tsx'));

    expect($flow)->not->toContain("selected === 'instagram' ? 'local'")
        ->and($flow)->toContain('setScope(nextScope)');
});
