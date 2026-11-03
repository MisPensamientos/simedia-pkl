<?php

test('create wizard changes width per step', function () {
    $file = file_get_contents(resource_path('js/components/simedia/wizard/CreateWizard.tsx'));

    expect($file)->toContain("0: 'w-[510px]!'")
        ->and($file)->toContain("1: 'w-[770px]!'")
        ->and($file)->toContain("2: 'w-[770px]!'")
        ->and($file)->toContain('h-[min(560px,calc(100dvh-2rem))]');
});

test('create wizard spells prev and next rather than using arrow labels', function () {
    $topBar = file_get_contents(resource_path('js/components/simedia/wizard/WizardTopBar.tsx'));
    $wizard = file_get_contents(resource_path('js/components/simedia/wizard/CreateWizard.tsx'));

    expect($topBar)->toContain("nextLabel = 'Next'")
        ->and($topBar)->toContain('Prev')
        ->and($wizard)->toContain("step !== 2 ? 'Next'")
        ->and($wizard)->not->toContain('Continue');
});

test('the schedule switch renames the top bar action and swaps in publish now', function () {
    $wizard = file_get_contents(resource_path('js/components/simedia/wizard/CreateWizard.tsx'));
    $publication = file_get_contents(resource_path('js/components/simedia/wizard/PublicationStep.tsx'));
    $topBar = file_get_contents(resource_path('js/components/simedia/wizard/WizardTopBar.tsx'));

    // The label is not enough: the top bar must render any named action as text, not only Save draft.
    expect($wizard)->toContain("draft.schedule.enabled ? 'Schedule' : 'Save draft'")
        ->and($wizard)->toContain("draft.schedule.enabled ? 'schedule' : 'draft'")
        ->and($topBar)->toContain("nextLabel !== 'Next'")
        ->and($topBar)->not->toContain("nextLabel === 'Save draft'")
        ->and($publication)->toContain("htmlFor='publication-schedule'")
        ->and($publication)->toContain('Schedule content')
        ->and($publication)->toContain("type='date'")
        ->and($publication)->toContain("type='time'")
        ->and($publication)->toContain('min={todayIsoDate()}');
});

test('publish now is the action for the off state, not a rival of schedule', function () {
    $publication = file_get_contents(resource_path('js/components/simedia/wizard/PublicationStep.tsx'));
    $wizard = file_get_contents(resource_path('js/components/simedia/wizard/CreateWizard.tsx'));

    // `Publish now` sits in the else branch of the schedule fields, so it can never show while
    // Schedule is the top bar action. Moving it back inside the enabled branch fails here.
    $enabled = strpos($publication, '{schedule.enabled ? (');
    $publish = strpos($publication, 'Publish now');
    $else = strpos($publication, ') : (', $enabled);

    expect($enabled)->not->toBeFalse()
        ->and($else)->not->toBeFalse()
        ->and($publish)->not->toBeFalse()
        ->and($publish)->toBeGreaterThan($else)
        ->and($wizard)->toContain('publishDisabled={saving}')
        ->and($wizard)->not->toContain('publishDisabled={!scheduleReady}');
});

test('a schedule needs a date and a time before it can be saved', function () {
    $wizard = file_get_contents(resource_path('js/components/simedia/wizard/CreateWizard.tsx'));
    $rules = file_get_contents(resource_path('js/lib/wizard.ts'));

    expect($wizard)->toContain('const scheduleReady = Boolean(draft.schedule.date && draft.schedule.time)')
        ->and($wizard)->toContain("scheduledAt: action === 'schedule'")
        ->and($wizard)->toContain('nextDisabled={saving || (step === 2 && draft.schedule.enabled && !scheduleReady)}')
        ->and($rules)->toContain('export const todayIsoDate');
});

test('platform flyout opens on click and marks five platforms read only', function () {
    $file = file_get_contents(resource_path('js/components/simedia/PlatformFlyout.tsx'));
    $platforms = file_get_contents(resource_path('js/configs/platforms.ts'));

    expect($file)->toContain('Popover')
        ->and($file)->toContain("router.visit('/simedia/content/create')")
        ->and($file)->toContain('Read only')
        ->and($file)->toContain("side = 'right'")
        ->and(substr_count($platforms, 'readOnly: true'))->toBe(5);
});

test('sidebar and bottom nav open the flyout instead of linking to create', function () {
    $sidebar = file_get_contents(resource_path('js/components/layout/Sidebar.tsx'));
    $bottomNav = file_get_contents(resource_path('js/components/layout/BottomNav.tsx'));

    expect($sidebar)->toContain('PlatformFlyout')
        ->and($sidebar)->toContain("item.href === '/simedia/content/create'")
        ->and($bottomNav)->toContain('PlatformFlyout')
        ->and($bottomNav)->toContain("side='top'");
});

test('create page exists and uses sample data', function () {
    $file = file_get_contents(resource_path('js/pages/create.tsx'));

    expect($file)->toContain('CreateWizard')
        ->and($file)->toContain('MOCK_ACCOUNTS')
        ->and($file)->toContain('buildSavePayload')
        ->and($file)->not->toContain('/api/v1');
});

test('create page runs account, mode, then the reference pickers before the wizard', function () {
    $file = file_get_contents(resource_path('js/pages/create.tsx'));
    $source = file_get_contents(resource_path('js/components/simedia/create/CreateSourceDialog.tsx'));
    $pick = file_get_contents(resource_path('js/components/simedia/create/CreatePickDialog.tsx'));
    $mock = file_get_contents(resource_path('js/mock/wizard.ts'));

    expect($file)->toContain("useState<Stage>(initialDraft ? 'wizard' : 'account')")
        ->and($file)->toContain("setStage(mode === 'ai' ? 'source' : 'wizard')")
        ->and($file)->toContain('draftSeedForReference')
        ->and($source)->toContain('w-[510px]!')
        ->and($source)->toContain('InstagramLogoIcon')
        ->and($pick)->toContain('w-[770px]!')
        ->and($pick)->toContain('overflow-x-auto')
        ->and($pick)->toContain('snap-x')
        ->and($mock)->toContain('MOCK_INSTAGRAM_POSTS');
});

test('media step blocks Next without a photo and can go back a stage', function () {
    $wizard = file_get_contents(resource_path('js/components/simedia/wizard/CreateWizard.tsx'));
    $upload = file_get_contents(resource_path('js/components/simedia/wizard/MediaUpload.tsx'));
    $page = file_get_contents(resource_path('js/pages/create.tsx'));

    expect($wizard)->not->toContain('step !== 0')
        ->and($upload)->toContain("id='media-upload'")
        ->and($wizard)->toContain('onBack')
        ->and($page)->toContain("setStage(reference ? 'pick' : 'mode')");
});

test('cover title is required in both formats and named when missing', function () {
    $notice = file_get_contents(resource_path('js/components/simedia/wizard/WizardValidationNotice.tsx'));
    $rules = file_get_contents(resource_path('js/lib/wizard.ts'));

    $coverTitle = strpos($notice, "label: 'Cover title'");
    $formatCheck = strpos($notice, "draft.format === 'Single Image'");

    expect($coverTitle)->not->toBeFalse()
        ->and($formatCheck)->not->toBeFalse()
        ->and($coverTitle)->toBeLessThan($formatCheck)
        ->and($rules)->toContain('!draft.headline.trim()')
        ->and(substr_count($notice, "label: 'Hashtags'"))->toBe(1);
});

test('generated draft runs a process dialog and lands on media', function () {
    $page = file_get_contents(resource_path('js/pages/create.tsx'));
    $process = file_get_contents(resource_path('js/components/simedia/create/CreateAiProcessDialog.tsx'));
    $rules = file_get_contents(resource_path('js/lib/ai-process.ts'));
    $wizard = file_get_contents(resource_path('js/components/simedia/wizard/CreateWizard.tsx'));

    expect($page)->toContain('ai-process')
        ->and($page)->toContain('aiSeedForReference')
        // A generated draft opens on Media (`0`); an edited draft opens on Detail (`1`).
        ->and($page)->toContain('startAt={generated ? (initialDraft ? 1 : 0) : undefined}')
        ->and($process)->toContain('w-[770px]!')
        ->and($process)->toContain('motion-reduce:animate-none')
        ->and($process)->not->toContain('bg-gradient')
        ->and($rules)->toContain("'Drawing the slide images'")
        ->and($wizard)->toContain('startAt');
});

test('source step caps the slide count at five', function () {
    $source = file_get_contents(resource_path('js/components/simedia/create/CreateSourceDialog.tsx'));
    $rules = file_get_contents(resource_path('js/lib/ai-process.ts'));

    expect($source)->toContain('source-slide-count')
        ->and($source)->toContain('clampSlideCount')
        ->and($source)->toContain('onSelect(selected, slideCount')
        ->and($source)->toContain('justify-between')
        ->and($source)->not->toContain('source-slide-count-hint')
        ->and($rules)->toContain('export const MAX_SLIDES = 5');
});

test('pick strip keeps its left padding when the first card takes focus', function () {
    $pick = file_get_contents(resource_path('js/components/simedia/create/CreatePickDialog.tsx'));

    expect($pick)->toContain('scroll-pl-5')
        ->and($pick)->not->toContain('slide-count');
});

test('generated draft fills a field on every slide, including the closing one', function () {
    $mock = file_get_contents(resource_path('js/mock/wizard.ts'));

    // One sample point per possible slide, so a five-slide draft never falls back to empty copy.
    expect(substr_count($mock, 'AI point'))->toBe(5)
        ->and($mock)->toContain("category: item ? 'NEWS' : 'INSTAGRAM'")
        ->and($mock)->toContain('AI_CLOSING_CALL')
        ->and($mock)->toContain('mockAiVersion(1, title, count)');
});

test('create dialogs close only from their own controls', function () {
    $dialogs = [
        'js/components/simedia/create/CreateAccountDialog.tsx',
        'js/components/simedia/create/CreateModeDialog.tsx',
        'js/components/simedia/create/CreateSourceDialog.tsx',
        'js/components/simedia/create/CreatePickDialog.tsx',
        'js/components/simedia/create/CreateAiProcessDialog.tsx',
        'js/components/simedia/wizard/CreateWizard.tsx',
    ];

    foreach ($dialogs as $path) {
        expect(file_get_contents(resource_path($path)))->toContain('disablePointerDismissal');
    }
});

test('the pick dialog filters articles by scope', function () {
    $file = file_get_contents(resource_path('js/components/simedia/create/CreatePickDialog.tsx'));

    expect($file)->toContain('scope')
        ->and($file)->toContain('SimediaEmptyState')
        ->and($file)->toContain('item.scope === scope');
});

test('the page consumes the scope the source dialog reports', function () {
    $page = file_get_contents(resource_path('js/pages/create.tsx'));

    // `setScope(nextScope)` names the third argument, so a callback that drops it fails here.
    expect($page)->toContain('onSelect={(selected, count, nextScope)')
        ->and($page)->toContain('setScope(nextScope)')
        ->and($page)->toContain('scope={scope}');
});

test('reference cards keep one image ratio and one footer baseline', function () {
    $pick = file_get_contents(resource_path('js/components/simedia/create/CreatePickDialog.tsx'));

    // Every card shares the crop and reserves three lines of headline, so the time and publisher
    // sit on the same baseline whether the headline runs to one line or three.
    expect($pick)->toContain('aspect-[4/3]')
        ->and($pick)->toContain('min-h-[3.75rem]')
        ->and($pick)->toContain('mt-auto flex flex-col gap-1.5')
        ->and($pick)->toContain('relativeTime')
        ->and($pick)->not->toContain('aspect-[16/9]')
        ->and($pick)->not->toContain('aspect-[4/5]');
});
