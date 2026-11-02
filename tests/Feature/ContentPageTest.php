<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('content page renders and the publication route is gone', function () {
    $this->actingAs(User::factory()->create())
        ->get('/simedia/content')
        ->assertOk()
        ->assertSee('data-page', false);

    $this->actingAs(User::factory()->create())
        ->get('/simedia/publication')
        ->assertNotFound();

    expect(resource_path('js/pages/publication.tsx'))->not->toBeFile()
        ->and(resource_path('js/components/simedia/publication'))->not->toBeDirectory();
});

test('the all tab shows the draft strip above the published grid', function () {
    $page = file_get_contents(resource_path('js/pages/content.tsx'));

    expect($page)->toContain('DraftStrip')
        ->and($page)->toContain('ContentGrid')
        ->and($page)->toContain('ContentTabs')
        ->and($page)->toContain('buildPublicationGrid')
        ->and($page)->toContain('MOCK_CONTENTS')
        ->and($page)->not->toContain('/api/v1')
        ->and(strpos($page, '<DraftStrip'))->not->toBeFalse()
        ->and(strpos($page, '<ContentGrid'))->not->toBeFalse()
        ->and(strpos($page, '<DraftStrip'))->toBeLessThan(strpos($page, '<ContentGrid'));
});

test('published and drafts are one grid each, with no strip', function () {
    $page = file_get_contents(resource_path('js/pages/content.tsx'));

    expect($page)->toContain("tab === 'all'")
        ->and(substr_count($page, '<ContentGrid'))->toBe(2)
        ->and(substr_count($page, '<DraftStrip'))->toBe(1);
});

test('pagination appends within a tab and resets when the tab changes', function () {
    $page = file_get_contents(resource_path('js/pages/content.tsx'));

    expect($page)->toContain('PAGE_SIZE')
        ->and($page)->toContain('setVisibleCount((count) => count + PAGE_SIZE)')
        ->and($page)->toContain('setVisibleCount(PAGE_SIZE)')
        ->and($page)->toContain('setTab')
        ->and($page)->toContain('Load more')
        ->and($page)->toContain('visibleCount < rows.length');
});

test('the header action publishes and both tab branches open the dialog', function () {
    $page = file_get_contents(resource_path('js/pages/content.tsx'));
    $headerAction = strpos($page, 'actions={') === false ? '' : substr($page, strpos($page, 'actions={'));

    expect($page)->toContain('Publish')
        ->and($headerAction)->toContain('Publish')
        ->and($headerAction)->toContain("href='/simedia/content/create'")
        ->and($page)->not->toContain('Create content')
        ->and($page)->toContain('ContentDetailDialog')
        ->and($page)->toContain('findPublicationRow')
        ->and(substr_count($page, 'onOpen={setSelectedId}'))->toBe(3);
});

test('the bottom nav shows four primary destinations and holds the fifth in More', function () {
    $file = file_get_contents(resource_path('js/components/layout/BottomNav.tsx'));

    expect($file)->toContain('navItems.slice(0, 4)')
        ->and($file)->toContain('navItems.slice(4)');
});

test('the tabs carry the counts', function () {
    $file = file_get_contents(resource_path('js/components/simedia/content/ContentTabs.tsx'));

    expect($file)->toContain('TabsList')
        ->and($file)->toContain("'All'")
        ->and($file)->toContain("'Published'")
        ->and($file)->toContain("'Drafts'")
        ->and($file)->toContain('counts.published')
        ->and($file)->toContain('counts.drafts')
        ->and($file)->not->toContain('Select');
});
