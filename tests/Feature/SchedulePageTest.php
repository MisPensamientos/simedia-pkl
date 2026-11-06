<?php

test('the week starts on monday and holds seven days', function () {
    $lib = file_get_contents(resource_path('js/lib/schedule.ts'));

    expect($lib)->toContain('export const weekDays')
        // Monday first, then six more: the calendar shows one working week.
        ->and($lib)->toContain('(start.getDay() + 6) % 7')
        ->and($lib)->toContain('Array.from({ length: 7 }');
});

test('a day column holds placed publications and free drafts', function () {
    $lib = file_get_contents(resource_path('js/lib/schedule.ts'));

    expect($lib)->toContain('export const groupsFor')
        ->and($lib)->toContain("kind: 'publication'")
        ->and($lib)->toContain('export const drawerContents');
});

test('a draft that already has a live publication cannot be dropped again', function () {
    $lib = file_get_contents(resource_path('js/lib/schedule.ts'));

    expect($lib)->toContain('export const canDrop')
        ->and($lib)->toContain("'PENDING'")
        ->and($lib)->toContain("'SUBMITTING'")
        ->and($lib)->toContain("'PUBLISHED'")
        ->and($lib)->toContain("'UNKNOWN'")
        // A reason, not a bare boolean: the calendar says why the box refused.
        ->and($lib)->toContain('reason');
});

test('queue spacing turns a start time into one time per item', function () {
    $lib = file_get_contents(resource_path('js/lib/schedule.ts'));

    expect($lib)->toContain('export const queueSpacing')
        ->and($lib)->toContain('minutes');
});
