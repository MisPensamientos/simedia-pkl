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

test('platform flyout opens on click and marks four platforms read only', function () {
    $file = file_get_contents(resource_path('js/components/simedia/PlatformFlyout.tsx'));
    $platforms = file_get_contents(resource_path('js/configs/platforms.ts'));

    expect($file)->toContain('PopoverPrimitive')
        ->and($file)->toContain("router.visit('/simedia/content/create')")
        ->and($file)->toContain('Read only')
        ->and($file)->toContain("side = 'bottom'")
        // YouTube was dropped, so four read-only platforms remain beside Instagram.
        ->and(substr_count($platforms, 'readOnly: true'))->toBe(4);
});

test('the sidebar and the header open the platform flyout', function () {
    $sidebar = file_get_contents(resource_path('js/components/layout/Sidebar.tsx'));
    $header = file_get_contents(resource_path('js/components/layout/Header.tsx'));
    $bottomNav = file_get_contents(resource_path('js/components/layout/BottomNav.tsx'));

    expect($sidebar)->toContain('PlatformFlyout')
        ->and($sidebar)->toContain("item.href === '/simedia/content/create'")
        ->and($header)->toContain('PlatformFlyout')
        // The phone reaches Create from the header now, so the bottom bar is only destinations.
        ->and($bottomNav)->not->toContain('PlatformFlyout');
});

test('the create flyout sits inside the rail instead of floating over the page', function () {
    $flyout = file_get_contents(resource_path('js/components/simedia/PlatformFlyout.tsx'));
    $sidebar = file_get_contents(resource_path('js/components/layout/Sidebar.tsx'));

    // Base UI requires a Portal, so the panel stays in the sidebar by portalling *into the rail*
    // rather than into `document.body`.
    expect($flyout)->toContain('PopoverPrimitive.Portal')
        ->and($flyout)->toContain('PopoverPrimitive.Positioner')
        ->and($flyout)->toContain('PopoverPrimitive.Popup')
        ->and($flyout)->toContain("side = 'bottom'")
        ->and($flyout)->toContain('container')
        // The rail hands itself to the popover, so the panel mounts inside the sidebar.
        ->and($sidebar)->toContain('container={rail}')
        ->and($sidebar)->toContain('ref={setRail}')
        // The popover's own outside-press dismiss is what closes the rail, so no overlay is added:
        // an overlay would sit over the rail and block its destinations.
        ->and($flyout)->not->toContain('create-flyout-scrim')
        ->and($flyout)->toContain('Read only')
        ->and($flyout)->toContain("router.visit('/simedia/content/create')")
        // The Create page renders outside this shell, so an open menu is the only state in which
        // the rail can show Create engaged; the stroke follows it.
        ->and($sidebar)->toContain('createIconWeight(active || createOpen)')
        ->and($sidebar)->toContain('isActive={active || createOpen}');
});

test('create page saves through the api with the server accounts', function () {
    $file = file_get_contents(resource_path('js/pages/create.tsx'));

    expect($file)->toContain('CreateWizard')
        ->and($file)->toContain('buildSavePayload')
        ->and($file)->toContain('usePage<CreatePageProps>')
        // News arrives as a prop now; only the templates and sample Instagram posts are still
        // client definitions.
        ->and($file)->toContain('news: NewsItem[]')
        ->and($file)->not->toContain('MOCK_NEWS')
        // A generated draft is patched into the row the AI flow already saved; a manual one is new.
        // Both go through the JSON helper, because these endpoints answer JSON and Inertia's router
        // renders a raw JSON body whenever one of them fails.
        ->and($file)->toContain("draftContentId === null ? 'POST' : 'PATCH'")
        ->and($file)->toContain("'/api/v1/contents'")
        ->and($file)->toContain('`/api/v1/contents/${draftContentId}`')
        // Saving ends on the Content page, where the draft now sits in the list.
        ->and($file)->toContain("router.visit('/simedia/content')")
        ->and($file)->not->toContain("router.post('/api/v1/contents', body")
        ->and($file)->not->toContain('router.patch(`/api/v1/contents/${draftContentId}`')
        ->and($file)->toContain("'/api/v1/media'")
        ->and($file)->toContain('targets: account')
        ->and($file)->not->toContain('MOCK_ACCOUNTS')
        ->and($file)->not->toContain('/api/v1/contents/generate');
});

test('create page runs account, mode, then the reference pickers before the wizard', function () {
    $file = file_get_contents(resource_path('js/pages/create.tsx'));
    $source = file_get_contents(resource_path('js/components/simedia/create/CreateSourceDialog.tsx'));
    $pick = file_get_contents(resource_path('js/components/simedia/create/CreatePickDialog.tsx'));

    expect($file)->toContain("useState<Stage>(initialDraft ? 'wizard' : 'account')")
        ->and($file)->toContain("setStage(mode === 'ai' ? 'source' : 'wizard')")
        ->and($file)->toContain('draftSeedForReference')
        ->and($source)->toContain('w-[510px]!')
        ->and($source)->toContain('InstagramLogoIcon')
        ->and($pick)->toContain('w-[770px]!')
        ->and($pick)->toContain('overflow-x-auto')
        ->and($pick)->toContain('snap-x')
        // Instagram posts come from the server now (scraped per province), not a client catalogue.
        ->and($pick)->toContain('postItems(posts, location)');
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

    // The dialog reads the generation's server status; nothing here may advance on a timer.
    expect($page)->toContain('ai-process')
        ->and($page)->toContain('status={generation.status}')
        ->and($page)->toContain('error={generation.error}')
        // A retry reuses the draft an earlier attempt saved, so the id travels with the pick.
        ->and($page)->toContain('void generation.start(selected, draftContentId)')
        // A generated draft opens on Media (`0`); an edited draft opens on Detail (`1`).
        ->and($page)->toContain('startAt={generated ? (initialDraft ? 1 : 0) : undefined}')
        ->and($process)->toContain('w-[770px]!')
        ->and($process)->toContain('motion-reduce:animate-none')
        ->and($process)->not->toContain('bg-gradient')
        ->and($process)->not->toContain('setInterval')
        ->and($process)->toContain('onRetry')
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
    $page = file_get_contents(resource_path('js/pages/create.tsx'));

    // The draft is assembled from one slide per picture, and the model's copy is overlaid index by
    // index, so a five-slide draft never falls back to empty copy — the closing slide keeps its
    // call to action when the model wrote nothing for it.
    expect($page)->toContain('(seed.slides ?? []).map((slide, index)')
        ->and($page)->toContain('headlines[index]')
        ->and($page)->toContain('bodies?.[index] ?? slide.body')
        ->and($page)->toContain('slidesFromSeed({ slides }, ai.slideHeadlines ?? [], ai.slideBodies)');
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

    // Articles keep the scope filter; posts are narrowed by the account's province instead.
    expect($file)->toContain('scope')
        ->and($file)->toContain('SimediaEmptyState')
        ->and($file)->toContain('item.scope !== scope')
        ->and($file)->toContain('post.location === location');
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

test('the save payload carries the target media list', function () {
    $page = file_get_contents(resource_path('js/pages/create.tsx'));

    // Publishing checks the target's own media list; a save without it leaves a draft that can
    // never go out even though its slides are all uploaded.
    expect($page)->toContain('media_urls: media.slide_media_urls');
});

test('the wizard save sends the news source for a draft started from an article', function () {
    $page = file_get_contents(resource_path('js/pages/create.tsx'));

    expect($page)->toContain('news.find((item) => String(item.id) === draft.newsId)');
});

test('a publish action publishes the saved draft after saving it', function () {
    $page = file_get_contents(resource_path('js/pages/create.tsx'));

    expect($page)->toContain('/api/v1/contents/publish')
        ->and($page)->toContain("submission.action === 'publish'");
});

test('a schedule action saves the draft and opens a schedule', function () {
    $page = file_get_contents(resource_path('js/pages/create.tsx'));

    expect($page)->toContain('/schedule')
        ->and($page)->toContain('scheduled_at')
        ->and($page)->toContain('toISOString');
});
