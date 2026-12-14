<?php

use App\Models\InstagramAccount;
use App\Models\User;
use App\Support\Provinces;
use Database\Seeders\DemoAccountsSeeder;
use Database\Seeders\DemoUserSeeder;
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

test('the demo seed covers one connected account in one province', function () {
    $this->seed([DemoUserSeeder::class, DemoAccountsSeeder::class]);

    // One connected demo row keeps the account list, analytics breakdown, and Create step seeded
    // without sample rows that do not own any content.
    expect(InstagramAccount::query()->count())->toBe(1)
        ->and(InstagramAccount::query()->where('status', 'connected')->count())->toBe(1)
        ->and(InstagramAccount::query()->where('status', 'disconnected')->count())->toBe(0)
        ->and(InstagramAccount::query()->where('platform', 'tiktok')->count())->toBe(0)
        ->and(InstagramAccount::query()->distinct()->count('location'))->toBe(1)
        // Each row carries a sample avatar, so the table and the dialog draw a picture instead of
        // falling back to the initial letter.
        ->and(InstagramAccount::query()->whereNull('profile_picture_url')->count())->toBe(0)
        ->and(InstagramAccount::query()->where('profile_picture_url', 'not like', 'https://%')->count())->toBe(0);
});

test('the seeded province names are ones the region catalogue knows', function () {
    $this->seed([DemoUserSeeder::class, DemoAccountsSeeder::class]);

    // `location` is read as a province by the reference-post refresh and by the local news edition.
    // A city name there makes both find nothing, which is how the sample rows looked broken.
    foreach (InstagramAccount::query()->pluck('location') as $location) {
        expect(Provinces::isValid($location))->toBeTrue();
    }
});

test('accounts page renders with three kpi cards in a flex row', function () {
    $this->actingAs(User::factory()->create())
        ->get('/simedia/accounts')
        ->assertOk()
        ->assertSee('data-page', false);

    $page = file_get_contents(resource_path('js/pages/accounts.tsx'));

    expect($page)->toContain("t('Total accounts')")
        ->and($page)->toContain("t('Connected')")
        ->and($page)->toContain("t('Disconnected')")
        ->and($page)->toContain("className='grid grid-cols-1 gap-3 sm:grid-cols-3'")
        ->and($page)->toContain("className='flex-1'")
        // Rows arrive with the page now; the sample module no longer supplies them.
        ->and($page)->toContain('usePage<AccountsPageProps>');
});

test('the accounts table keeps account, location and status and opens the detail from the row', function () {
    $page = file_get_contents(resource_path('js/pages/accounts.tsx'));

    expect($page)->toContain('<table')
        ->and($page)->toContain("{t('Account')}")
        ->and($page)->toContain("{t('Location')}")
        ->and($page)->toContain("{t('Status')}")
        ->and($page)->not->toContain('>ID<')
        ->and($page)->not->toContain('>Template<')
        ->and($page)->not->toContain('>Platform<')
        ->and($page)->not->toContain('Read only')
        ->and($page)->not->toContain('templateFor')
        ->and($page)->toContain('tabIndex={0}')
        ->and($page)->toContain('onClick={() => openAccountAnalytics(row.id)}')
        ->and($page)->toContain("{t('Preview template')}")
        ->and($page)->toContain('aria-label={`View ${row.handle} details`}')
        ->and($page)->toContain("event.key === 'Enter'")
        ->and($page)->not->toContain('ArrowRightIcon')
        ->and($page)->toContain('AccountDetailDialog')
        ->and($page)->toContain('bg-brand')
        ->and($page)->toContain('bg-destructive')
        ->and($page)->toContain("<AccountAvatar src={row.profilePictureUrl} className='size-8' />")
        ->and($page)->not->toContain('{row.username}');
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

test('the account detail is a flip card with the template in front and the facts behind', function () {
    $dialog = file_get_contents(resource_path('js/components/simedia/accounts/AccountDetailDialog.tsx'));

    // The account dialog now turns like the content dialog: the template is the front, the facts
    // are the back. There is no second column and no second surface behind the card.
    expect($dialog)->toContain('CardFlip')
        ->and($dialog)->toContain('front={front}')
        ->and($dialog)->toContain('back={back}')
        ->and($dialog)->toContain("axis='y'")
        ->and($dialog)->toContain('Flip for details')
        ->and($dialog)->toContain('AccountTemplateCarousel')
        ->and($dialog)->toContain('detailCardSize(\'4/5\')')
        ->and($dialog)->toContain('style={{ height: size.height }}')
        ->and($dialog)->toContain('ScrollArea')
        ->and($dialog)->toContain('truncate')
        ->and($dialog)->toContain('break-words')
        ->and($dialog)->toContain('bg-transparent')
        ->and($dialog)->toContain('ring-0')
        ->and($dialog)->toContain('setFlipped(false)')
        ->and($dialog)->not->toContain('md:grid-cols-[minmax(0,1fr)_24rem]')
        ->and($dialog)->not->toContain('--account-detail-width')
        ->and($dialog)->not->toContain('--account-detail-height')
        ->and($dialog)->not->toContain('Tabs');
});

test('the template preview fills the flip card with the content card controls', function () {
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
        ->and($carousel)->toContain("label='Previous slide'")
        ->and($carousel)->toContain("label='Next slide'")
        ->and($carousel)->toContain('disabled={active === 0}')
        ->and($carousel)->toContain('disabled={active === SLIDES.length - 1}')
        ->and($carousel)->toContain('aria-live')
        ->and($carousel)->toContain('Slide {active + 1} of {SLIDES.length}')
        ->and($carousel)->toContain('bg-muted relative h-full w-full overflow-hidden')
        ->and($carousel)->toContain("className='h-full! w-full!'")
        ->and($carousel)->not->toContain('style={{ aspectRatio')
        ->and($carousel)->not->toContain('w-14')
        ->and($carousel)->not->toContain('aria-current')
        ->and($carousel)->not->toContain('w-[22rem]')
        // Every account previews at the default 4:5; the template is a design, not a ratio, so it
        // never changes the frame.
        ->and($carousel)->toContain('PREVIEW_ASPECT')
        ->and($carousel)->toContain("const PREVIEW_ASPECT: WizardAspect = '4/5'")
        ->and($carousel)->toContain('aspect={PREVIEW_ASPECT}')
        ->and($carousel)->not->toContain('template.aspect');
});

test('templates carry no ratio, so every template renders at every ratio', function () {
    $templates = file_get_contents(resource_path('js/configs/templates.ts'));
    $types = file_get_contents(resource_path('js/types/narvia-types.ts'));
    $dialog = file_get_contents(resource_path('js/components/simedia/accounts/AccountDetailDialog.tsx'));

    // A template is a design system: the draft owns the ratio and the same template draws whatever
    // shape it is given. Baking a ratio into the template was what grouped them by shape.
    expect(substr_count($templates, 'aspect:'))->toBe(0)
        ->and($types)->not->toContain("aspect: '1/1' | '4/5'")
        ->and($dialog)->not->toContain('template.aspect')
        // The default preview ratio is the wizard's default too.
        ->and(file_get_contents(resource_path('js/components/simedia/wizard/CreateWizard.tsx')))
        ->toContain("aspect: '1/1'");
});

test('the info tab can disconnect and connect the account again', function () {
    $dialog = file_get_contents(resource_path('js/components/simedia/accounts/AccountDetailDialog.tsx'));
    $page = file_get_contents(resource_path('js/pages/accounts.tsx'));

    // The status is shown in this tab, so the action that changes it belongs here too. The page
    // posts the flip and lets the reloaded props carry the new value, so there is one stored truth.
    expect($dialog)->toContain('onToggleConnection')
        ->and($dialog)->toContain('Disconnect')
        ->and($dialog)->toContain('Connect again')
        ->and($page)->toContain('/api/v1/instagram-accounts/')
        ->and($page)->toContain('onToggleConnection');
});

test('the templates are named after their design, not their ratio', function () {
    $templates = file_get_contents(resource_path('js/configs/templates.ts'));

    foreach ([
        'Media Portal Clean',
        'Media Portal Clean — Pine',
        'Media Portal Clean — Ink',
        'Media Portal Clean — Ember',
        'Economy Halftone',
        'Quiet Editorial',
        'Newsroom Carousel',
        'Warm Broadcast',
        'Evening Feature',
    ] as $name) {
        expect($templates)->toContain("name: '{$name}'");
    }

    expect($templates)->not->toContain("name: 'Portrait'")
        ->and($templates)->not->toContain("name: 'Carousel'")
        ->and($templates)->not->toContain("name: 'Square'");
});

test('a newly connected account opens the setup wizard', function () {
    $page = file_get_contents(resource_path('js/pages/accounts.tsx'));
    $wizard = file_get_contents(resource_path('js/components/simedia/accounts/AccountSetupWizard.tsx'));

    // The wizard opens off `location`: it is the raw column, null until step one is saved, so it can
    // tell "not set up" apart from "chose the default template".
    expect($page)->toContain('AccountSetupWizard')
        ->and($page)->toContain('setupAccountId')
        ->and($page)->toContain("row.location === ''")
        ->and($page)->toContain('/setup')
        ->and($wizard)->toContain('disablePointerDismissal')
        ->and($wizard)->toContain('AccountLocationStep')
        ->and($wizard)->toContain('AccountTemplateStep');
});

test('the location step searches the whole province catalogue', function () {
    $step = file_get_contents(resource_path('js/components/simedia/accounts/AccountLocationStep.tsx'));

    // 38 entries need a search box, not a scroll; the Command primitive already provides filtering.
    // Grouping happens on the client because the provinces arrive as one flat list from the server.
    expect($step)->toContain('CommandInput')
        ->and($step)->toContain('CommandGroup')
        ->and($step)->toContain('province.island')
        ->and($step)->toContain('ScrollArea')
        ->and($step)->toContain('aria-selected');
});

test('the template step previews each template on its own backdrop', function () {
    $step = file_get_contents(resource_path('js/components/simedia/accounts/AccountTemplateStep.tsx'));
    $wizard = file_get_contents(resource_path('js/components/simedia/accounts/AccountSetupWizard.tsx'));
    $templatesPage = file_get_contents(resource_path('js/pages/templates.tsx'));

    expect($step)->toContain('TemplateSlide')
        ->and($step)->toContain('ScrollArea')
        ->and($step)->toContain('template.backdrop')
        ->and($step)->toContain('template.accent')
        ->and($step)->toContain('imageUrl={TEMPLATE_SAMPLE_PHOTO_URL}')
        ->and($step)->toContain('Create custom template')
        ->and($step)->toContain("event.key.toLowerCase() === 'n'")
        ->and($wizard)->toContain('/simedia/templates?create=manual')
        ->and($templatesPage)->toContain("mode === 'manual'");
});
