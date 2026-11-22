<?php

test('the publication watcher polls a version while a publication is open', function () {
    $hook = file_get_contents(resource_path('js/hooks/use-publication-watch.ts'));

    // One list of open states, shared by the predicate and nothing else.
    expect($hook)->toContain("export const OPEN_STATES: PublicationState[] = ['PENDING', 'SUBMITTING', 'UNKNOWN']")
        // The predicate is exported so a page can reason about it without polling.
        ->and($hook)->toContain('export const needsPolling = (publications: Publication[]): boolean =>')
        ->and($hook)->toContain('publications.some((publication) => OPEN_STATES.includes(publication.state))')
        // Three seconds, a tiny version check, and a partial reload only when it moves.
        ->and($hook)->toContain("fetch('/api/v1/sync-version'")
        ->and($hook)->toContain('3000')
        ->and($hook)->toContain('lastVersion')
        ->and($hook)->toContain('router.reload({ only })')
        // Hidden tabs and cleanup stop spending requests.
        ->and($hook)->toContain('document.hidden')
        ->and($hook)->toContain('controller?.abort()')
        ->and($hook)->not->toContain('usePoll(');
});

test('the watcher opens and closes with the list it is given', function () {
    $hook = file_get_contents(resource_path('js/hooks/use-publication-watch.ts'));

    // The effect is keyed on the boolean, not the array: a reload that returns a new array with the
    // same states must not tear the poll down and rebuild it on every response.
    expect($hook)->toContain('const open = needsPolling(publications)')
        ->and($hook)->toContain('}, [open, onlyKey])')
        ->and($hook)->toContain('if (!open)');
});

test('the content page refreshes its publications while one is open', function () {
    $page = file_get_contents(resource_path('js/pages/content.tsx'));

    expect($page)->toContain("from '@/hooks/use-publication-watch'")
        ->and($page)->toContain('usePublicationWatch(')
        // Only the two collections the grid and the tabs read: `accounts` only changes on Accounts,
        // and `lastDay` is owned by the day rollover.
        ->and($page)->toContain("['contents', 'publications']")
        ->and($page)->not->toContain("['publications']");
});

test('every page that shows a publication status keeps it fresh', function () {
    $schedule = file_get_contents(resource_path('js/pages/schedule.tsx'));
    $dashboard = file_get_contents(resource_path('js/pages/dashboard.tsx'));
    $analytics = file_get_contents(resource_path('js/pages/analytics.tsx'));

    // Schedule reads its own local list while placing drafts (`setPublications`), so the watcher is
    // fed the server rows, not the local copies.
    expect($schedule)->toContain("from '@/hooks/use-publication-watch'")
        ->and($schedule)->toContain('usePublicationWatch(propPublications')
        ->and($schedule)->toContain("['contents', 'publications']")
        // Dashboard composes accountRows, so its partial reload must carry them as well.
        ->and($dashboard)->toContain('usePublicationWatch(')
        ->and($dashboard)->toContain("['contents', 'publications', 'accounts', 'accountRows']")
        // Analytics plots series and metrics; a reload that drops them blanks both charts.
        ->and($analytics)->toContain('usePublicationWatch(')
        ->and($analytics)->toContain(
            "['contents', 'publications', 'accounts', 'accountRows', 'metrics', 'series']"
        );
});

test('the accounts page refreshes its rows, and pauses while the setup wizard is open', function () {
    $hook = file_get_contents(resource_path('js/hooks/use-accounts-watch.ts'));
    $page = file_get_contents(resource_path('js/pages/accounts.tsx'));

    expect($hook)->toContain('export const useAccountsWatch = (active: boolean): void =>')
        ->and($hook)->toContain('5000')
        ->and($hook)->toContain("only: ['accounts']")
        ->and($hook)->toContain('autoStart: active')
        // The same keyed-on-boolean effect as the publication watcher.
        ->and($hook)->toContain('}, [active])')
        ->and($page)->toContain("from '@/hooks/use-accounts-watch'")
        // A poll must never rewrite the province or template fields while the operator is filling
        // them in, so the wizard's open state is what switches the watch off.
        ->and($page)->toContain('useAccountsWatch(')
        ->and($page)->toContain('setupAccount === null');
});

test('a page whose lastDay is stale reloads once when the WITA date moves on', function () {
    $hook = file_get_contents(resource_path('js/hooks/use-day-rollover.ts'));
    $pages = [
        file_get_contents(resource_path('js/pages/content.tsx')),
        file_get_contents(resource_path('js/pages/schedule.tsx')),
        file_get_contents(resource_path('js/pages/dashboard.tsx')),
        file_get_contents(resource_path('js/pages/analytics.tsx')),
    ];

    // The comparison is done in WITA, through the one helper that already does it, so a server and
    // a browser in different zones still agree on which day it is.
    expect($hook)->toContain('export const useDayRollover = (lastDay: string): void =>')
        ->and($hook)->toContain('witaDate')
        ->and($hook)->toContain('60_000')
        ->and($hook)->toContain('router.reload()')
        ->and($hook)->toContain('clearInterval')
        // Reload once per day, not once per tick: the guard is the same lastDay comparison, and the
        // reload swaps the props so the next tick sees the new day and stays quiet.
        ->and($hook)->toContain('if (witaDate(new Date().toISOString()) === lastDay)');

    foreach ($pages as $page) {
        expect($page)->toContain('useDayRollover(lastDay)');
    }
});

test('a connection that is not ready yet is retried before the page gives up', function () {
    $page = file_get_contents(resource_path('js/pages/accounts.tsx'));

    // Composio can report INITIATED for a few seconds after the browser returns. Retrying the same
    // reference is safe now that the session survives a premature attempt.
    expect($page)->toContain('RETRY_DELAYS_MS')
        ->and($page)->toContain('409')
        // A failure still repaints the page: a row the provider already created must not stay hidden.
        ->and($page)->toContain('router.reload()');
});
