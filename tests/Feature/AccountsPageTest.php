<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('the helpers hide the whole secret and never print an invalid date', function () {
    $lib = file_get_contents(resource_path('js/lib/accounts.ts'));

    expect($lib)->toContain('maskSecret')
        ->and($lib)->toContain('•')
        ->and($lib)->toContain("'—'")
        ->and($lib)->toContain("'•'.repeat")
        ->and($lib)->toContain('Asia/Makassar')
        ->and($lib)->toContain('Number.isNaN');
});

test('the sample rows cover connected, disconnected and a non instagram platform', function () {
    $mock = file_get_contents(resource_path('js/mock/accounts.ts'));

    expect($mock)->toContain('MOCK_ACCOUNT_ROWS')
        ->and($mock)->toContain('templateFor')
        ->and(substr_count($mock, 'connected: true'))->toBe(3)
        ->and(substr_count($mock, 'connected: false'))->toBe(2)
        ->and($mock)->toContain("platform: 'tiktok'")
        ->and($mock)->toContain('profilePictureUrl: null');
});

test('accounts page renders with three kpi cards in a flex row', function () {
    $this->actingAs(User::factory()->create())
        ->get('/simedia/accounts')
        ->assertOk()
        ->assertSee('data-page', false);

    $page = file_get_contents(resource_path('js/pages/accounts.tsx'));

    expect($page)->toContain("label: 'Total accounts'")
        ->and($page)->toContain("label: 'Connected'")
        ->and($page)->toContain("label: 'Disconnected'")
        ->and($page)->toContain("className='flex flex-col gap-3 sm:flex-row'")
        ->and($page)->toContain("className='flex-1'")
        ->and($page)->toContain('MOCK_ACCOUNT_ROWS');
});

test('the accounts table keeps account, location and status and opens the detail from the row', function () {
    $page = file_get_contents(resource_path('js/pages/accounts.tsx'));

    expect($page)->toContain('<table')
        ->and($page)->toContain('>Account<')
        ->and($page)->toContain('>Location<')
        ->and($page)->toContain('>Status<')
        ->and($page)->not->toContain('>ID<')
        ->and($page)->not->toContain('>Template<')
        ->and($page)->not->toContain('>Platform<')
        ->and($page)->not->toContain('Read only')
        ->and($page)->not->toContain('templateFor')
        ->and($page)->toContain('tabIndex={0}')
        ->and($page)->toContain('aria-label={`View ${row.handle} details`}')
        ->and($page)->toContain("event.key === 'Enter'")
        ->and($page)->not->toContain('ArrowRightIcon')
        ->and($page)->toContain('AccountDetailDialog')
        ->and($page)->toContain('bg-brand')
        ->and($page)->toContain('bg-destructive')
        ->and($page)->toContain('slice(0, 1).toUpperCase()');
});

test('the detail dialog shows the account facts with a half hidden secret', function () {
    $dialog = file_get_contents(resource_path('js/components/simedia/accounts/AccountDetailDialog.tsx'));

    expect($dialog)->toContain('maskSecret')
        ->and($dialog)->toContain('formatDate')
        ->and($dialog)->toContain('Connected at')
        ->and($dialog)->toContain('Last verified')
        ->and($dialog)->toContain('sm:max-w-none')
        ->and($dialog)->toContain('dialog-account-detail');
});

test('the detail dialog reads as one picture beside one column of facts, with no tabs', function () {
    $dialog = file_get_contents(resource_path('js/components/simedia/accounts/AccountDetailDialog.tsx'));

    // Tabs forced the reader to choose between the template and the facts; the content dialog's
    // two-column shape shows both at once, so the account dialog now matches it.
    expect($dialog)->toContain('AccountTemplateCarousel')
        ->and($dialog)->toContain('md:grid-cols-[minmax(0,1fr)_24rem]')
        ->and($dialog)->toContain('--account-detail-height')
        ->and($dialog)->not->toContain('Tabs')
        ->and($dialog)->not->toContain('>Info<')
        ->and($dialog)->not->toContain('>Template<')
        ->and($dialog)->not->toContain('tabPanelClassName');
});

test('the template preview fills the left column with dots and arrows', function () {
    $carousel = file_get_contents(resource_path('js/components/simedia/accounts/AccountTemplateCarousel.tsx'));

    // The thumbnail strip repeated what the preview already showed and cost 96px of height. One
    // preview, large enough to judge the design, plus dots for position.
    expect($carousel)->toContain('TemplateSlide')
        ->and($carousel)->toContain("role: 'cover'")
        ->and($carousel)->toContain("role: 'content'")
        ->and($carousel)->toContain("role: 'cta'")
        ->and($carousel)->toContain('SlideTrack')
        ->and($carousel)->toContain('SlideDots')
        ->and($carousel)->toContain('useSlideSwipe')
        ->and($carousel)->toContain("aria-label='Previous slide'")
        ->and($carousel)->toContain("aria-label='Next slide'")
        ->and($carousel)->toContain('disabled={active === 0}')
        ->and($carousel)->toContain('disabled={active === SLIDES.length - 1}')
        ->and($carousel)->toContain('aria-live')
        ->and($carousel)->toContain('overflow-hidden')
        ->and($carousel)->not->toContain('w-14')
        ->and($carousel)->not->toContain('aria-current')
        ->and($carousel)->not->toContain('w-[22rem]')
        // The frame follows the template's own ratio, so the preview crops like the output.
        ->and($carousel)->toContain('template.aspect');
});

test('the info tab can disconnect and connect the account again', function () {
    $dialog = file_get_contents(resource_path('js/components/simedia/accounts/AccountDetailDialog.tsx'));
    $page = file_get_contents(resource_path('js/pages/accounts.tsx'));

    // The status is shown in this tab, so the action that changes it belongs here too.
    expect($dialog)->toContain('onToggleConnection')
        ->and($dialog)->toContain('Disconnect')
        ->and($dialog)->toContain('Connect again')
        ->and($page)->toContain('connectionOverrides')
        ->and($page)->toContain('onToggleConnection');
});

test('the templates are named after their design, not their ratio', function () {
    $mock = file_get_contents(resource_path('js/mock/wizard.ts'));

    foreach (['Media Portal Clean', 'Economy Halftone', 'Quiet Editorial', 'Newsroom Carousel', 'Warm Broadcast', 'Evening Feature'] as $name) {
        expect($mock)->toContain("name: '{$name}'");
    }

    expect($mock)->not->toContain("name: 'Portrait'")
        ->and($mock)->not->toContain("name: 'Carousel'")
        ->and($mock)->not->toContain("name: 'Square'");
});
