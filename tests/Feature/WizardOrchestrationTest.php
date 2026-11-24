<?php

test('create wizard changes width per step', function () {
    $file = file_get_contents(resource_path('js/components/simedia/wizard/CreateWizard.tsx'));

    expect($file)->toContain("0: 'w-[min(39rem,calc((min(56rem,100dvh-2rem)-3.5rem)*4/5))]!'")
        ->and($file)->toContain("1: 'w-[64rem]!'")
        ->and($file)->toContain("2: 'w-[64rem]!'")
        ->and($file)->toContain('h-[min(56rem,calc(100dvh-2rem))]');
});

test('create wizard spells prev and next rather than using arrow labels', function () {
    $topBar = file_get_contents(resource_path('js/components/simedia/wizard/WizardTopBar.tsx'));
    $wizard = file_get_contents(resource_path('js/components/simedia/wizard/CreateWizard.tsx'));

    expect($topBar)->toContain("nextLabel = 'Next'")
        ->and($topBar)->toContain('Prev')
        ->and($wizard)->toContain("step !== 2 ? t('Next')")
        ->and($wizard)->not->toContain('Continue');
});

test('the schedule switch renames the top bar action and swaps in publish now', function () {
    $wizard = file_get_contents(resource_path('js/components/simedia/wizard/CreateWizard.tsx'));
    $publication = file_get_contents(resource_path('js/components/simedia/wizard/PublicationStep.tsx'));
    $topBar = file_get_contents(resource_path('js/components/simedia/wizard/WizardTopBar.tsx'));

    // The label is not enough: the top bar must render any named action as text, not only Save draft.
    expect($wizard)->toContain("draft.schedule.enabled ? t('Schedule') : t('Save draft')")
        ->and($wizard)->toContain("draft.schedule.enabled ? 'schedule' : 'draft'")
        ->and($topBar)->toContain("label !== t('Next')")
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
        ->and($file)->toContain('openCreate()')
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
        ->and($sidebar)->toContain('useCreate')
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
        ->and($flyout)->toContain('openCreate()')
        // An open menu or an open Create flow keeps the rail engaged; the stroke follows it.
        ->and($sidebar)->toContain('createIconWeight(active || createOpen || isOpen)')
        ->and($sidebar)->toContain('isActive={active || createOpen || isOpen}');
});

test('create flow saves through the api with the server accounts', function () {
    $file = file_get_contents(resource_path('js/components/simedia/create/CreateFlow.tsx'));

    expect($file)->toContain('CreateWizard')
        ->and($file)->toContain('buildSavePayload')
        ->and($file)->toContain('initialDraftId')
        // News arrives from the create-data endpoint; only the templates remain client definitions.
        ->and($file)->toContain('news: NewsItem[]')
        ->and($file)->not->toContain('MOCK_NEWS')
        // A generated draft is patched into the row the AI flow already saved; a manual one is new.
        // Both go through the JSON helper, because these endpoints answer JSON and Inertia's router
        // renders a raw JSON body whenever one of them fails.
        ->and($file)->toContain("draftContentId === null ? 'POST' : 'PATCH'")
        ->and($file)->toContain("'/api/v1/contents'")
        ->and($file)->toContain('`/api/v1/contents/${draftContentId}`')
        // Saving hands the content id to the host, which lands on Content.
        ->and($file)->toContain('onSaved(contentId)')
        ->and($file)->not->toContain("router.post('/api/v1/contents', body")
        ->and($file)->not->toContain('router.patch(`/api/v1/contents/${draftContentId}`')
        ->and(file_get_contents(resource_path('js/lib/draft-export.ts')))->toContain("'/api/v1/media'")
        ->and($file)->toContain('targets: account')
        ->and($file)->not->toContain('MOCK_ACCOUNTS')
        ->and($file)->not->toContain('/api/v1/contents/generate');
});

test('create page opens one setup screen before the wizard', function () {
    $file = file_get_contents(resource_path('js/components/simedia/create/CreateFlow.tsx'));
    $setup = file_get_contents(resource_path('js/components/simedia/create/CreateSetupDialog.tsx'));
    $pick = file_get_contents(resource_path('js/components/simedia/create/CreatePickDialog.tsx'));

    expect($file)->toContain("useState<Stage>(initialDraft ? 'wizard' : 'setup')")
        // The AI entry questions are Account, How, and the combined Reference step.
        ->and($setup)->toContain("'account'")
        ->and($setup)->toContain("'how'")
        ->and($setup)->toContain("'reference'")
        ->and($setup)->not->toContain("'source'")
        ->and($setup)->toContain('w-[510px]!')
        ->and($setup)->toContain('CreateAccountDialog')
        ->and($setup)->toContain('CreateModeDialog')
        ->and($setup)->toContain('CreatePickDialog')
        ->and($file)->toContain('draftSeedForReference')
        ->and($pick)->toContain('grid-cols-2')
        ->and($pick)->toContain('md:grid-cols-4')
        // Instagram posts come from the server now (scraped per province), not a client catalogue.
        ->and($pick)->toContain('postItems(posts, location)');
});

test('the setup asks one question per screen and advances with next', function () {
    $setup = file_get_contents(resource_path('js/components/simedia/create/CreateSetupDialog.tsx'));

    // One question on screen at a time, with the same thin progress bar the phone header carries.
    // The numbered pipeline was removed: it named one step out of seven and the title above the
    // bar already names it.
    expect($setup)->toContain("useState<SetupStep>(initialStep ?? 'account')")
        ->and($setup)->not->toContain('WizardStepNav')
        ->and($setup)->toContain('STEP_ORDER')
        ->and($setup)->toContain('setStep')
        // The footer is the only way forward; a row click only chooses a value.
        ->and($setup)->toContain('Back')
        ->and($setup)->toContain('Next')
        // Progress is the bar, measured over the whole flow rather than the setup's own steps.
        ->and($setup)->toContain('(index + 1) / flow.length');
});

test('manual shrinks the setup to two steps and starts from the how step', function () {
    $setup = file_get_contents(resource_path('js/components/simedia/create/CreateSetupDialog.tsx'));

    // A manual draft never needs a source or a reference, so those steps are not part of its path at
    // all; the button on the how step finishes the setup instead of advancing to a step that is not
    // there.
    expect($setup)->toContain('manualSteps')
        ->and($setup)->toContain("const manualSteps: SetupStep[] = ['account', 'how']")
        ->and($setup)->toContain("mode === 'manual' ? manualSteps : STEP_ORDER");
});

test('the active step names itself at both widths, without a numbered pipeline', function () {
    $setup = file_get_contents(resource_path('js/components/simedia/create/CreateSetupDialog.tsx'));
    $wizard = file_get_contents(resource_path('js/components/simedia/wizard/CreateWizard.tsx'));

    // The numbered pipeline is gone from both. The step being answered names itself in a header at
    // every width, and the thin bar under it carries the progress.
    expect($wizard)->not->toContain('WizardStepNav')
        ->and($wizard)->toContain('(flowLabels ?? WIZARD_STEPS)[step + flowOffset]')
        ->and($wizard)->toContain('((step + flowOffset + 1) / (flowLabels ?? WIZARD_STEPS).length)')
        // The setup names its step with the dialog title, so it needs no extra label beside the bar.
        ->and($setup)->toContain('{tText(copy.title)}')
        ->and($setup)->toContain('(index + 1) / flow.length');
});

test('the phone canvas leaves room for the fields', function () {
    $detail = file_get_contents(resource_path('js/components/simedia/wizard/DetailStep.tsx'));
    $publication = file_get_contents(resource_path('js/components/simedia/wizard/PublicationStep.tsx'));

    // A thumbnail preview on a phone, so the copy and the facts under it stay reachable without
    // scrolling. The desktop canvas is unchanged, which is what `md:h-full` keeps.
    foreach ([$detail, $publication] as $source) {
        expect($source)->toContain('h-[180px]')
            ->and($source)->toContain('max-h-[180px]')
            ->and($source)->toContain('md:h-full')
            ->and($source)->not->toContain('h-[34dvh]');
    }
});

test('the setup rows stay at their natural height', function () {
    $account = file_get_contents(resource_path('js/components/simedia/create/CreateAccountDialog.tsx'));
    $mode = file_get_contents(resource_path('js/components/simedia/create/CreateModeDialog.tsx'));

    // These steps hold two or three choices, so the card is sized to them rather than stretched.
    // Rows keep their own padding and each list still centres itself with `my-auto`, which costs
    // nothing when the list already fills its box.
    foreach ([$account, $mode] as $file) {
        expect($file)->not->toContain('min-h-[4.5rem]')
            ->and($file)->not->toContain('min-h-[5.5rem]')
            ->and($file)->not->toContain('max-md:my-auto')
            ->and($file)->toContain('my-auto');
    }
});

test('the wizard is a full screen on a phone, the setup steps are cards', function () {
    $setup = file_get_contents(resource_path('js/components/simedia/create/CreateSetupDialog.tsx'));
    $wizard = file_get_contents(resource_path('js/components/simedia/wizard/CreateWizard.tsx'));

    // The wizard's three steps fill a screen, so they keep the full-screen shell. The setup steps
    // are a few rows, so they became floating cards — except Reference, whose two-column grid does
    // fill the screen and still needs the edge-to-edge shell.
    expect($wizard)->toContain('max-md:h-dvh')
        ->and($wizard)->toContain('max-md:p-0!')
        ->and($setup)->toContain("current === 'reference' &&")
        ->and($setup)->toContain("'max-md:h-dvh! max-md:max-h-dvh! max-md:w-full! max-md:max-w-none! max-md:rounded-none! max-md:p-0!'")
        // The phone header is kept at every width below `md`, so the compact card still has
        // Prev, Close and Next in the header rather than the desktop footer.
        ->and($setup)->toContain('max-md:flex! max-md:flex-col!')
        ->and($setup)->toContain('md:hidden');

    // Reference is judged from its pictures. Four 208px cards plus gaps and gutters need 908px,
    // so the dialog uses 920px; the other setup steps stay at the setup's own width.
    expect($setup)->toContain("current === 'reference' ? 'flex! w-[64rem]! flex-col! md:h-[min(56rem,calc(100dvh-2rem))]! overflow-hidden!' : 'w-[510px]!'")
        ->and($wizard)->toContain('(flowLabels ?? WIZARD_STEPS)[step + flowOffset]');
});

test('the phone header is the only place the actions live', function () {
    $setup = file_get_contents(resource_path('js/components/simedia/create/CreateSetupDialog.tsx'));
    $wizard = file_get_contents(resource_path('js/components/simedia/wizard/CreateWizard.tsx'));

    // The footer and the desktop top bar are hidden on a phone; without that the phone would show
    // two Next buttons and the old header as well.
    expect($setup)->toContain('max-md:hidden')
        ->and($wizard)->toContain('max-md:hidden');
});

test('the whole create flow reads as one progress bar', function () {
    $setup = file_get_contents(resource_path('js/components/simedia/create/CreateSetupDialog.tsx'));
    $wizard = file_get_contents(resource_path('js/components/simedia/wizard/CreateWizard.tsx'));
    $rules = file_get_contents(resource_path('js/lib/wizard.ts'));

    // Setup and wizard share one list of step labels, so the operator measures progress against a
    // single journey rather than two bars that restart at Media.
    expect($rules)->toContain('SETUP_STEPS')
        ->and($rules)->toContain('flowSteps')
        ->and($setup)->toContain('flowSteps')
        ->and($wizard)->toContain('flowLabels')
        ->and($wizard)->toContain('flowOffset');
});

test('the slides input sits on the reference step, not the how step', function () {
    $mode = file_get_contents(resource_path('js/components/simedia/create/CreateModeDialog.tsx'));
    $pick = file_get_contents(resource_path('js/components/simedia/create/CreatePickDialog.tsx'));
    $rules = file_get_contents(resource_path('js/lib/ai-process.ts'));

    expect($mode)->not->toContain('slideCount')
        ->and($mode)->not->toContain('onSlideCountChange')
        ->and($mode)->not->toContain('clampSlideCount')
        ->and($mode)->not->toContain('MAX_SLIDES')
        ->and($pick)->toContain('reference-slides')
        ->and($pick)->toContain('clampSlideCount')
        ->and($pick)->toContain('MAX_SLIDES')
        ->and($rules)->toContain('export const MAX_SLIDES = 5');
});

test('the reference step owns the scope radio and filters without a request', function () {
    $pick = file_get_contents(resource_path('js/components/simedia/create/CreatePickDialog.tsx'));
    $page = file_get_contents(resource_path('js/components/simedia/create/CreateFlow.tsx'));

    // Two radio buttons replace the switch that used to sit a step earlier. Changing one only
    // re-filters rows already on the page; only Refresh asks the server for new ones.
    expect($pick)->toContain('aria-pressed={scope === option.value}')
        ->and($pick)->toContain('onScopeChange')
        ->and($pick)->toContain("activeKind === 'news'")
        ->and($pick)->toContain('item.scope !== scope')
        ->and($page)->toContain('onScopeChange');
});

test('media step blocks Next without a photo and can go back a stage', function () {
    $wizard = file_get_contents(resource_path('js/components/simedia/wizard/CreateWizard.tsx'));
    $upload = file_get_contents(resource_path('js/components/simedia/wizard/MediaUpload.tsx'));
    $page = file_get_contents(resource_path('js/components/simedia/create/CreateFlow.tsx'));

    expect($wizard)->not->toContain('step !== 0')
        ->and($upload)->toContain("id='media-upload'")
        ->and($wizard)->toContain('onBack')
        // Leaving the wizard from its first step lands back on the setup, not out of Create.
        ->and($page)->toContain("setStage('setup')");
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

test('generated draft runs a process view and lands on media', function () {
    $page = file_get_contents(resource_path('js/components/simedia/create/CreateFlow.tsx'));
    $process = file_get_contents(resource_path('js/components/simedia/create/AiProcessView.tsx'));
    $rules = file_get_contents(resource_path('js/lib/ai-process.ts'));
    $wizard = file_get_contents(resource_path('js/components/simedia/wizard/CreateWizard.tsx'));

    // The view reads the generation's server status; nothing here may advance on a timer. It shares
    // the setup's dialog instead of opening one of its own.
    expect($page)->toContain('ai-process')
        ->and($page)->toContain('status={generation.status}')
        ->and($page)->toContain('error={generation.error}')
        // A retry reuses the draft an earlier attempt saved, so the id travels with the pick.
        ->and($page)->toContain('void generation.start(result.reference, draftContentId, imageStyle)')
        // A generated draft opens on Media (`0`); an edited draft opens on Detail (`1`).
        ->and($page)->toContain('startAt={generated ? (initialDraft ? (initialStep ?? 1) : 0) : undefined}')
        ->and($process)->toContain('motion-reduce:animate-none')
        ->and($process)->not->toContain('bg-gradient')
        ->and($process)->not->toContain('setInterval')
        ->and($process)->not->toContain('<Dialog')
        ->and($process)->toContain('onRetry')
        ->and($rules)->toContain("'Drawing the slide images'")
        ->and($wizard)->toContain('startAt');
});

test('the reference step caps the slide count at five', function () {
    $pick = file_get_contents(resource_path('js/components/simedia/create/CreatePickDialog.tsx'));
    $rules = file_get_contents(resource_path('js/lib/ai-process.ts'));

    expect($pick)->toContain('clampSlideCount')
        ->and($pick)->toContain('MAX_SLIDES')
        ->and($rules)->toContain('export const MAX_SLIDES = 5');
});

test('the reference grid scrolls without growing the dialog', function () {
    $pick = file_get_contents(resource_path('js/components/simedia/create/CreatePickDialog.tsx'));
    $setup = file_get_contents(resource_path('js/components/simedia/create/CreateSetupDialog.tsx'));

    expect($pick)->toContain('<ScrollArea')
        ->and($pick)->toContain("className='h-full'")
        ->and($pick)->toContain('grid-cols-2')
        ->and($pick)->toContain('md:grid-cols-4')
        ->and($pick)->not->toContain('overflow-x-auto')
        ->and($pick)->not->toContain('scroll-pl-5')
        ->and($pick)->not->toContain('FADE_GATE')
        ->and($setup)->toContain('md:h-[min(56rem,calc(100dvh-2rem))]!');
});

test('generated draft fills a field on every slide, including the closing one', function () {
    $page = file_get_contents(resource_path('js/components/simedia/create/CreateFlow.tsx'));

    // The draft is assembled from one slide per picture, and the model's copy is overlaid index by
    // index, so a five-slide draft never falls back to empty copy — the closing slide keeps its
    // call to action when the model wrote nothing for it.
    expect($page)->toContain('(seed.slides ?? []).map((slide, index)')
        ->and($page)->toContain('headlines[index]')
        ->and($page)->toContain('bodies?.[index] ?? slide.body')
        ->and($page)->toContain('slidesFromSeed({ slides }, ai.slideHeadlines ?? [], ai.slideBodies)');
});

test('create dialogs close only from their own controls', function () {
    // The entry flow is one dialog now; the wizard shares it, so only these two own a dismissal.
    $dialogs = [
        'js/components/simedia/create/CreateSetupDialog.tsx',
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

test('the page consumes the scope the reference step reports', function () {
    $page = file_get_contents(resource_path('js/components/simedia/create/CreateFlow.tsx'));
    $setup = file_get_contents(resource_path('js/components/simedia/create/CreateSetupDialog.tsx'));

    // The picker reports the scope it shows; the page clears the old pick because an article from
    // the other edition is no longer on screen.
    expect($page)->toContain('setScope(nextScope)')
        ->and($page)->toContain('setReference(null)')
        ->and($setup)->toContain('onScopeChange');
});

test('reference cards are labeled cards with a 4:3 cover', function () {
    $pick = file_get_contents(resource_path('js/components/simedia/create/CreatePickDialog.tsx'));
    $card = file_get_contents(resource_path('js/components/simedia/reference/ReferenceCard.tsx'));

    // The cover is an image block, not the card surface: the label sits under it on `bg-card`, so
    // a bright photograph cannot make the title or source disappear.
    expect($card)->toContain('aspect-[4/3]')
        ->and($card)->toContain('bg-card')
        ->and($card)->toContain('text-foreground')
        ->and($card)->toContain('text-muted-foreground')
        ->and($card)->not->toContain('var(--scrim)')
        ->and($card)->not->toContain('text-white')
        ->and($pick)->toContain('relativeTime');
});

test('the save payload carries the target media list', function () {
    $page = file_get_contents(resource_path('js/components/simedia/create/CreateFlow.tsx'));

    // Publishing checks the target's own media list; a save without it leaves a draft that can
    // never go out even though its slides are all uploaded.
    expect($page)->toContain('media_urls: media.slide_media_urls');
});

test('the wizard save sends the news source for a draft started from an article', function () {
    $page = file_get_contents(resource_path('js/components/simedia/create/CreateFlow.tsx'));

    expect($page)->toContain('news.find((item) => String(item.id) === draft.newsId)');
});

test('a publish action publishes the saved draft after saving it', function () {
    $page = file_get_contents(resource_path('js/components/simedia/create/CreateFlow.tsx'));

    expect($page)->toContain('/api/v1/contents/publish')
        ->and($page)->toContain("submission.action === 'publish'");
});

test('a schedule action saves the draft and opens a schedule', function () {
    $page = file_get_contents(resource_path('js/components/simedia/create/CreateFlow.tsx'));

    expect($page)->toContain('/schedule')
        ->and($page)->toContain('scheduled_at')
        ->and($page)->toContain('toISOString');
});

test('an instagram reference previews from the local path and saves the public url', function () {
    $wizard = file_get_contents(resource_path('js/lib/wizard.ts'));

    expect($wizard)->toContain('post.preview_urls?.[0] ?? post.image_urls[0]')
        ->and($wizard)->toContain("'instagram', post.image_urls[0]")
        ->and($wizard)->toContain('media.publicUrl ?? media.url');
});

test('video upload switches the wizard to a one-slide reel', function () {
    $wizard = file_get_contents(resource_path('js/components/simedia/wizard/CreateWizard.tsx'));
    $media = file_get_contents(resource_path('js/components/simedia/wizard/MediaStep.tsx'));
    $crop = file_get_contents(resource_path('js/components/simedia/wizard/MediaCropScreen.tsx'));
    $video = file_get_contents(resource_path('js/lib/video.ts'));

    expect($wizard)->toContain('formatForMedia')
        ->and($wizard)->toContain('defaultAspectForMedia')
        ->and($wizard)->toContain('captureVideoCover')
        ->and($media)->toContain('MediaCropScreen')
        ->and($media)->not->toContain('Reel video')
        ->and($crop)->toContain('isVideo')
        ->and($crop)->toContain('<video')
        ->and($crop)->toContain('object-cover')
        ->and($video)->toContain("toDataURL('image/png')")
        ->and($video)->toContain("imageSmoothingQuality = 'high'")
        // The crop canvas toggles on a click, so a drag can move the frame without playing.
        ->and($crop)->toContain('dragMoved')
        ->and($crop)->not->toContain("aria-label='Play video'");
});

test('the media upload shows a photo mark and a video mark', function () {
    $upload = file_get_contents(resource_path('js/components/simedia/wizard/MediaUpload.tsx'));

    expect($upload)->toContain('ImageSquareIcon')
        ->and($upload)->toContain('PlayIcon')
        ->and($upload)->toContain('size-16')
        ->and($upload)->toContain('size-12')
        ->and($upload)->toContain('border-[3px] border-current')
        ->and($upload)->toContain('text-muted-foreground')
        ->and($upload)->toContain("aria-hidden='true'")
        ->and($upload)->not->toContain("weight='fill'")
        ->and($upload)->not->toContain('bg-foreground')
        ->and($upload)->not->toContain('-translate-x-2');
});

test('the create flow is a standalone component hosted above the pages', function () {
    $flow = file_get_contents(resource_path('js/components/simedia/create/CreateFlow.tsx'));
    $provider = file_get_contents(resource_path('js/components/simedia/create/CreateProvider.tsx'));
    $app = file_get_contents(resource_path('js/app.tsx'));

    expect($flow)->toContain('initialDraftId')
        ->and($flow)->toContain('onClose')
        ->and($flow)->not->toContain('<main')
        ->and($provider)->toContain("params.set('create', '1')")
        ->and($provider)->toContain("params.set('draft'")
        ->and($provider)->toContain('pushState')
        ->and($provider)->toContain('popstate')
        ->and($provider)->toContain("fetch('/api/v1/create-data'")
        ->and($app)->toContain('CreateProvider');
});

test('the news picker names the local edition province', function () {
    $picker = file_get_contents(resource_path('js/components/simedia/create/CreatePickDialog.tsx'));

    expect($picker)->toContain('MapPinIcon')
        ->and($picker)->toContain('Local edition')
        ->and($picker)->toContain('No province set')
        ->and($picker)->toContain("activeKind === 'news' && scope === 'local'");
});

test('the account picker names the location instead of repeating the username', function () {
    $dialog = file_get_contents(resource_path('js/components/simedia/create/CreateAccountDialog.tsx'));

    expect($dialog)->toContain('account.location?.trim()')
        ->and($dialog)->toContain("'No location set'")
        ->and($dialog)->not->toContain('account.username ?? account.handle');
});

test('the account step keeps a fixed height and scrolls its list', function () {
    $setup = file_get_contents(resource_path('js/components/simedia/create/CreateSetupDialog.tsx'));
    $dialog = file_get_contents(resource_path('js/components/simedia/create/CreateAccountDialog.tsx'));

    expect($setup)->toContain("current === 'account' && 'md:h-[540px]!'")
        ->and($dialog)->toContain('min-h-0')
        ->and($dialog)->toContain('max-h-full')
        ->and($dialog)->toContain('ScrollArea');
});

test('prev from media reopens the setup at the last answered question', function () {
    $flow = file_get_contents(resource_path('js/components/simedia/create/CreateFlow.tsx'));
    $setup = file_get_contents(resource_path('js/components/simedia/create/CreateSetupDialog.tsx'));

    expect($flow)->toContain('resumeSetup')
        ->and($flow)->toContain('initialStep={')
        ->and($flow)->toContain("mode === 'manual' ? 'how' : mode === 'ai' ? 'reference' : 'account'")
        ->and($setup)->toContain('initialStep')
        ->and($setup)->toContain("useState<SetupStep>(initialStep ?? 'account')")
        ->and($setup)->not->toContain('sourceAnswered');
});

test('a long video is rejected before its player is rendered', function () {
    $crop = file_get_contents(resource_path('js/components/simedia/wizard/MediaCropScreen.tsx'));
    $limits = file_get_contents(resource_path('js/lib/video-limits.ts'));

    expect($limits)->toContain('probeVideoDuration')
        ->and($limits)->toContain("preload = 'metadata'")
        ->and($crop)->toContain('probeVideoDuration(url)')
        ->and($crop)->toContain('videoReady ? (')
        ->and($crop)->toContain("reason: 'long'")
        ->and($crop)->toContain("reason: 'unreadable'")
        ->and($crop)->toContain('Checking video…')
        ->and($crop)->not->toContain('if (video.duration > VIDEO_INPUT_MAX_SECONDS)');
});

test('the account list leaves room for its scrollbar', function () {
    $dialog = file_get_contents(resource_path('js/components/simedia/create/CreateAccountDialog.tsx'));

    expect($dialog)->toContain('<ScrollArea')
        ->and($dialog)->toContain("className='pr-3'")
        ->and($dialog)->not->toContain('overflow-y-scroll');
});
