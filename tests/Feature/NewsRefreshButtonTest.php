<?php

/**
 * The article picker is the only trigger for a news refresh.
 *
 * There is no schedule, so this button is what keeps the list current. These assertions are on the
 * component sources because the flow is browser code; the endpoint behind it is covered by
 * `NewsEndpointTest`.
 */
test('the picker offers a refresh that stays open and reports failure', function () {
    $dialog = file_get_contents(resource_path('js/components/simedia/create/CreatePickDialog.tsx'));

    expect($dialog)->toContain("'/api/v1/news/refresh'")
        ->and($dialog)->toContain('ArrowsClockwiseIcon')
        ->and($dialog)->toContain('disabled={refreshing}')
        // A failed refresh must say so; a silent one reads as a dead button.
        ->and($dialog)->toContain("role='alert'")
        ->and($dialog)->toContain('429');
});

test('refreshing reloads the news props without leaving the picker', function () {
    $page = file_get_contents(resource_path('js/components/simedia/create/CreateFlow.tsx'));

    // Leaving the stage would close the dialog the operator is choosing in. The provider refetches
    // the create data in place; the setup never navigates away.
    expect($page)->toContain('onRefreshed={onRefresh}')
        ->and($page)->not->toContain('router.reload');
});

test('the refresh endpoint is not scheduled', function () {
    $console = file_get_contents(base_path('routes/console.php'));

    // PO asked for no schedule: the button is the trigger.
    expect($console)->not->toContain('news:refresh');
});

test('the news refresh sends the selected province', function () {
    $picker = file_get_contents(resource_path('js/components/simedia/create/CreatePickDialog.tsx'));

    expect($picker)->toContain('JSON.stringify({ location })');
});

test('the news refresh scopes national and local separately', function () {
    $picker = file_get_contents(resource_path('js/components/simedia/create/CreatePickDialog.tsx'));

    expect($picker)->toContain("JSON.stringify({ scope: 'national' })")
        ->and($picker)->toContain('JSON.stringify({ location })')
        ->and($picker)->toContain('const warnings = data.warnings ?? []');
});
