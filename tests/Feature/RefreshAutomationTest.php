<?php

test('the publication watcher polls only while a publication is open', function () {
    $hook = file_get_contents(resource_path('js/hooks/use-publication-watch.ts'));

    // One list of open states, shared by the predicate and nothing else.
    expect($hook)->toContain("export const OPEN_STATES: PublicationState[] = ['PENDING', 'SUBMITTING', 'UNKNOWN']")
        // The predicate is exported so a page can reason about it without polling.
        ->and($hook)->toContain('export const needsPolling = (publications: Publication[]): boolean =>')
        ->and($hook)->toContain('publications.some((publication) => OPEN_STATES.includes(publication.state))')
        // Three seconds, a partial reload, and auto-start decided by the predicate.
        ->and($hook)->toContain('usePoll(')
        ->and($hook)->toContain('3000')
        ->and($hook)->toContain('only')
        ->and($hook)->toContain('autoStart')
        // The interval stops when nothing is open; a finished workspace must not keep asking.
        ->and($hook)->toContain('.stop()')
        ->and($hook)->toContain('.start()')
        ->and($hook)->not->toContain('/api/v1');
});

test('the watcher opens and closes with the list it is given', function () {
    $hook = file_get_contents(resource_path('js/hooks/use-publication-watch.ts'));

    // The effect is keyed on the boolean, not the array: a reload that returns a new array with the
    // same states must not tear the poll down and rebuild it on every response.
    expect($hook)->toContain('const open = needsPolling(publications)')
        ->and($hook)->toContain('}, [open])')
        ->and($hook)->toContain('if (open)');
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
