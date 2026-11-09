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
        // The three collections arrive with the page; deleting posts back.
        ->and($page)->toContain('usePage<ContentPageProps>')
        ->and($page)->toContain("'/api/v1/contents/bulk'")
        ->and($page)->not->toContain('MOCK_CONTENTS')
        ->and(strpos($page, '<DraftStrip'))->not->toBeFalse()
        ->and(strpos($page, '<ContentGrid'))->not->toBeFalse()
        ->and(strpos($page, '<DraftStrip'))->toBeLessThan(strpos($page, '<ContentGrid'));
});

test('published and drafts are one grid each, with no strip', function () {
    $page = file_get_contents(resource_path('js/pages/content.tsx'));

    // `activeTab` is the tab in front of the reader: it follows `tab` normally, and is pinned to
    // `drafts` while bulk selection is on, because only drafts can be selected.
    expect($page)->toContain("activeTab === 'all'")
        ->and($page)->toContain("selecting ? 'drafts' : tab")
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
        ->and($page)->toContain('visibleCount < visibleRows.length');
});

test('the header carries no publish action and both tab branches open the dialog', function () {
    $page = file_get_contents(resource_path('js/pages/content.tsx'));
    $header = strpos($page, 'actions={') === false ? '' : substr($page, strpos($page, 'actions={'));

    // Publishing starts from Create, reached from the sidebar; a second shortcut in this header
    // only competed with the filters and the Select control that now sit under it.
    expect($header)->not->toContain('Publish')
        ->and($page)->not->toContain('/simedia/content/create\' />}')
        ->and($page)->toContain('ContentDetailDialog')
        ->and($page)->toContain('findPublicationRow')
        // Draft editing still hands off to the wizard through its own route.
        ->and($page)->toContain('router.visit(`/simedia/content/create?draft=${id}`)')
        ->and(substr_count($page, 'onOpen={setSelectedId}'))->toBe(3);
});

test('the bottom nav carries every destination and no overflow menu', function () {
    $file = file_get_contents(resource_path('js/components/layout/BottomNav.tsx'));

    // All four fit on a phone, so the More menu only added a second tap to Analytics.
    expect($file)->toContain('bottomNavItems.map')
        ->and($file)->not->toContain('slice(')
        ->and($file)->not->toContain('DropdownMenu')
        ->and($file)->not->toContain("'More'");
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

test('the section headings carry no counts', function () {
    $strip = file_get_contents(resource_path('js/components/simedia/content/DraftStrip.tsx'));
    $grid = file_get_contents(resource_path('js/components/simedia/content/ContentGrid.tsx'));

    // The tab already says how many rows there are; repeating the number beside the heading made
    // two counts that could disagree once a filter is on.
    expect($strip)->not->toContain('{contents.length}</span>')
        ->and($grid)->not->toContain('{rows.length}</span>');
});

test('content can be selected in bulk across every tab', function () {
    $page = file_get_contents(resource_path('js/pages/content.tsx'));
    $tile = file_get_contents(resource_path('js/components/simedia/content/MediaTile.tsx'));
    $grid = file_get_contents(resource_path('js/components/simedia/content/ContentGrid.tsx'));
    $strip = file_get_contents(resource_path('js/components/simedia/content/DraftStrip.tsx'));

    expect($page)->toContain('selecting')
        ->and($page)->toContain('selectedIds')
        ->and($page)->toContain('Select all')
        ->and($page)->toContain('Delete selected drafts')
        // Bulk actions only ever touch drafts: a published post cannot be deleted from here.
        ->and($page)->toContain('selectedDrafts')
        ->and($tile)->toContain('selectable')
        ->and($tile)->toContain('onSelect')
        ->and($tile)->toContain('aria-pressed')
        ->and($tile)->toContain('CheckIcon')
        ->and($tile)->toContain('SquareIcon')
        ->and($grid)->toContain('onSelect')
        ->and($strip)->toContain('onSelect');
});

test('while selecting, the whole card selects instead of opening the detail', function () {
    $tile = file_get_contents(resource_path('js/components/simedia/content/MediaTile.tsx'));

    // The card is one big hit area, so a reader does not have to find the checkbox.
    expect($tile)->toContain('onClick={selectable ? onSelect : onOpen}')
        ->and($tile)->toContain("aria-haspopup={selectable ? undefined : 'dialog'}")
        ->and($tile)->toContain('aria-pressed={selectable ? selected : undefined}');
});

test('selecting offers only the drafts tab', function () {
    $page = file_get_contents(resource_path('js/pages/content.tsx'));
    $tabs = file_get_contents(resource_path('js/components/simedia/content/ContentTabs.tsx'));

    // A published post can never be deleted or published again, so offering those two tabs while
    // selecting would only invite a choice that cannot be acted on.
    expect($tabs)->toContain('draftsOnly')
        ->and($tabs)->toContain("tab.value === 'drafts'")
        ->and($page)->toContain('draftsOnly={selecting}')
        ->and($page)->toContain("selecting ? 'drafts' : tab");
});

test('the account filter matches on the handle both collections share', function () {
    $page = file_get_contents(resource_path('js/pages/content.tsx'));
    $filters = file_get_contents(resource_path('js/components/simedia/content/ContentFilters.tsx'));

    // Contents and accounts now come from one source, so the handle is the single value both the
    // grid and the filter compare — there is no second id space left to disagree with.
    expect($page)->toContain('entry.handle === accountHandle')
        ->and($page)->toContain('handle: account.handle')
        ->and($filters)->toContain('account.handle === handle')
        // The panel marks the chosen account by its handle, the one value both lists share.
        ->and($filters)->toContain('value.accountId === account.handle');
});

test('the filters are one control that opens three axes', function () {
    $filters = file_get_contents(resource_path('js/components/simedia/content/ContentFilters.tsx'));
    $page = file_get_contents(resource_path('js/pages/content.tsx'));

    // One button in the toolbar; the three axes live inside the panel it opens, so the row above
    // the list stays a single control instead of three stacked selects.
    expect($filters)->toContain('Popover')
        ->and($filters)->toContain('PopoverTrigger')
        ->and($filters)->toContain('PopoverContent')
        ->and($filters)->toContain('FunnelIcon')
        ->and($filters)->toContain('All accounts')
        ->and($filters)->toContain('All platforms')
        ->and($filters)->toContain('All time')
        ->and($filters)->toContain('Clear all')
        // Three axes stacked made a ~530px panel that filled a short screen; one tab per axis
        // keeps it about one axis tall, and the cap keeps it inside a phone.
        ->and($filters)->toContain('TabsContent')
        ->and($filters)->toContain('maxHeight')
        ->and($filters)->not->toContain('SelectTrigger')
        ->and($filters)->not->toContain('flex flex-wrap items-center gap-2">\n      <Select')
        ->and($page)->toContain('ContentFilters')
        // The same helper Analytics uses, so "7 days" means the same window on both pages.
        ->and($page)->toContain('activityWindow')
        ->and($page)->toContain('witaDate');
});

test('bulk selection keeps delete but has no publish action', function () {
    $page = file_get_contents(resource_path('js/pages/content.tsx'));

    // Publishing a draft is Create's job; a second bulk path in the selection bar only invited an
    // accidental push to Instagram. The delete path stays, and it still reloads from the server.
    expect($page)->not->toContain('/api/v1/contents/publish')
        ->and($page)->not->toContain('publishDrafts')
        ->and($page)->not->toContain('Publish ${selectedDrafts.length} draft')
        ->and($page)->toContain("fetch('/api/v1/contents/bulk'")
        ->and($page)->toContain('router.reload()')
        ->and($page)->not->toContain('router.post(');
});
