<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('content detail route renders and keeps the create path reachable', function () {
    $this->actingAs(User::factory()->create())
        ->get('/simedia/content/1')
        ->assertOk()
        ->assertSee('data-page', false);

    $routes = file_get_contents(base_path('routes/web.php'));

    expect($routes)->toContain("->whereNumber('id')")
        ->and(strpos($routes, "'/content/create'"))->toBeLessThan(strpos($routes, "'/content/{id}'"));
});

test('content detail shows a not found state for an unknown id', function () {
    $page = file_get_contents(resource_path('js/pages/content-detail.tsx'));

    expect($page)->toContain('findPublicationRow')
        ->and($page)->toContain('SimediaEmptyState')
        ->and($page)->toContain('Content not found')
        ->and($page)->toContain('AppLayout')
        ->and($page)->toContain('usePage');
});

test('content detail pairs a media column with a 384px panel and no prompt', function () {
    $file = file_get_contents(resource_path('js/components/simedia/publication/ContentDetail.tsx'));

    expect($file)->toContain('lg:grid-cols-[minmax(0,1fr)_24rem]')
        ->and($file)->toContain('<details')
        ->and($file)->toContain('<summary')
        ->and($file)->not->toContain('<textarea')
        ->and($file)->not->toContain('Prompt')
        ->and($file)->toContain('aria-live')
        ->and($file)->toContain('role=')
        ->and($file)->toContain('ArrowLeftIcon')
        ->and($file)->toContain('ArrowRightIcon')
        ->and($file)->toContain('ImageSquareIcon');
});

test('content detail hides carousel controls for a single image', function () {
    $file = file_get_contents(resource_path('js/components/simedia/publication/ContentDetail.tsx'));

    expect($file)->toContain('slides.length > 1')
        ->and($file)->toContain('aria-live');
});

test('content detail caps the media width so the panel stays in view', function () {
    $file = file_get_contents(resource_path('js/components/simedia/publication/ContentDetail.tsx'));

    expect($file)->toContain('mediaWidthCap')
        ->and($file)->toContain('100dvh - 12rem')
        ->and($file)->toContain("aspect === '1/1'");
});

test('content detail names each slide tab and keeps one of them in the tab order', function () {
    $file = file_get_contents(resource_path('js/components/simedia/publication/ContentDetail.tsx'));

    expect($file)->toContain('aria-label={`Slide ${index + 1}`}')
        ->and($file)->toContain('tabIndex={index === activeIndex ? 0 : -1}');
});

test('content detail renders anchors without button semantics', function () {
    $component = file_get_contents(resource_path('js/components/simedia/publication/ContentDetail.tsx'));
    $page = file_get_contents(resource_path('js/pages/content-detail.tsx'));

    expect($component)->toContain('nativeButton={false}')
        ->and($page)->toContain('nativeButton={false}');
});
