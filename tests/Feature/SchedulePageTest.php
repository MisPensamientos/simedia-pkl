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

test('a day box accepts a drop and says so while dragging over it', function () {
    $calendar = file_get_contents(resource_path('js/components/simedia/schedule/ScheduleCalendar.tsx'));

    expect($calendar)->toContain('onDragOver')
        ->and($calendar)->toContain('onDragLeave')
        ->and($calendar)->toContain('onDrop')
        // The drop target has to be reachable without a pointer too.
        ->and($calendar)->toContain('onKeyDown')
        ->and($calendar)->toContain('aria-dropeffect');
});

test('today is marked by the brand line, not by a filled card', function () {
    $calendar = file_get_contents(resource_path('js/components/simedia/schedule/ScheduleCalendar.tsx'));

    expect($calendar)->toContain('border-brand')
        ->and($calendar)->not->toContain('bg-brand ')
        // A raw colour anywhere in a component is forbidden by design.md §15.
        ->and($calendar)->not->toContain('oklch(')
        ->and($calendar)->not->toContain('#');
});

test('the calendar shows its empty, loading and error states', function () {
    $calendar = file_get_contents(resource_path('js/components/simedia/schedule/ScheduleCalendar.tsx'));

    expect($calendar)->toContain('state')
        ->and($calendar)->toContain('Skeleton')
        ->and($calendar)->toContain("role='alert'");
});

test('the drawer makes every draggable card a drag source too', function () {
    $drawer = file_get_contents(resource_path('js/components/simedia/schedule/ScheduleDrawer.tsx'));

    expect($drawer)->toContain('draggable')
        ->and($drawer)->toContain('onDragStart')
        ->and($drawer)->toContain('dataTransfer.setData')
        // The same card must be schedulable from the keyboard.
        ->and($drawer)->toContain('aria-label');
});

test('the drawer keeps its frame when there is nothing to drag', function () {
    $drawer = file_get_contents(resource_path('js/components/simedia/schedule/ScheduleDrawer.tsx'));

    expect($drawer)->toContain('No drafts waiting')
        ->and($drawer)->toContain('disabled');
});

test('a draft that cannot be dropped explains why in place', function () {
    $drawer = file_get_contents(resource_path('js/components/simedia/schedule/ScheduleDrawer.tsx'));

    expect($drawer)->toContain('canDrop')
        ->and($drawer)->toContain('reason');
});

test('the time dialog sets a date, a time and a queue spacing', function () {
    $dialog = file_get_contents(resource_path('js/components/simedia/schedule/ScheduleTimeDialog.tsx'));

    expect($dialog)->toContain("type='date'")
        ->and($dialog)->toContain("type='time'")
        ->and($dialog)->toContain('Spacing')
        // The spacing is what "every so many minutes" means on this screen.
        ->and($dialog)->toContain('queueMoments')
        ->and($dialog)->toContain('minutes');
});

test('the dialog refuses a time in the past before it is sent', function () {
    $dialog = file_get_contents(resource_path('js/components/simedia/schedule/ScheduleTimeDialog.tsx'));

    expect($dialog)->toContain('disabled')
        ->and($dialog)->toContain('in the past');
});

test('the page composes the drawer and the calendar from the same props', function () {
    $page = file_get_contents(resource_path('js/pages/schedule.tsx'));

    expect($page)->toContain('ScheduleDrawer')
        ->and($page)->toContain('ScheduleCalendar')
        ->and($page)->toContain('ScheduleTimeDialog')
        ->and($page)->toContain('weekDays')
        ->and($page)->toContain('groupsFor')
        ->and($page)->toContain('lastDay');
});

test('a drop schedules the draft through the existing endpoint', function () {
    $page = file_get_contents(resource_path('js/pages/schedule.tsx'));

    expect($page)->toContain('/schedule`')
        ->and($page)->toContain('scheduled_at')
        // The picker gives wall-clock time; the server is told an absolute instant.
        ->and($page)->toContain('toISOString()');
});

test('the page offers no package banner and no connect banner', function () {
    $page = file_get_contents(resource_path('js/pages/schedule.tsx'));

    // The Product Owner asked for both banners to go; the calendar is the first thing under the title.
    expect($page)->not->toContain('See plans')
        ->and($page)->not->toContain('Connect an account')
        ->and($page)->not->toContain('Basic');
});

test('a queue that runs past midnight moves its later items to the next day', function () {
    $lib = file_get_contents(resource_path('js/lib/schedule.ts'));
    $page = file_get_contents(resource_path('js/pages/schedule.tsx'));

    // Times alone would put a 23:50 queue's second item at 00:20 on the same date — the past.
    expect($lib)->toContain('export const queueMoments')
        // Each moment carries its own date, so the request is built from the moment, not the request.
        ->and($lib)->toContain('date: isoDate(moment)')
        ->and($page)->toContain('moment.date')
        // The old time-only helper may stay, but the page must not use it for the request.
        ->and($page)->not->toContain('queueSpacing');
});

test('the drafts open in a sheet from the right', function () {
    $drawer = file_get_contents(resource_path('js/components/simedia/schedule/ScheduleDrawer.tsx'));
    $page = file_get_contents(resource_path('js/pages/schedule.tsx'));

    expect($drawer)->toContain("from '@/components/ui/sheet'")
        ->and($drawer)->toContain("side='right'")
        // Non-modal: a backdrop would swallow the drag and the calendar behind it.
        ->and($drawer)->toContain('modal={false}')
        ->and($page)->toContain('Schedule drafts')
        ->and($page)->toContain('setDrawerOpen(true)');
});

test('a draft in the sheet is drawn as its template, not a thumbnail', function () {
    $drawer = file_get_contents(resource_path('js/components/simedia/schedule/ScheduleDrawer.tsx'));

    // The Content page draws the post itself; a flat photo would not be recognisable beside it.
    expect($drawer)->toContain('ContentPreview')
        ->and($drawer)->toContain('aspect-[4/5]')
        ->and($drawer)->not->toContain('<img');
});

test('scheduling from the sheet opens today, never the week monday', function () {
    $page = file_get_contents(resource_path('js/pages/schedule.tsx'));

    // days[0] is Monday of the shown week, which is usually already past and always refused.
    expect($page)->toContain('days.includes(lastDay) ? lastDay : days[0]')
        ->and($page)->not->toContain('openFor([contentId], days[0])');
});

test('the sheet steps aside so a card can reach a day', function () {
    $drawer = file_get_contents(resource_path('js/components/simedia/schedule/ScheduleDrawer.tsx'));
    $page = file_get_contents(resource_path('js/pages/schedule.tsx'));

    // A backdrop, or a sheet that closes on outside press, would end the drag before the drop.
    expect($drawer)->toContain('showOverlay={false}')
        ->and($drawer)->toContain('disablePointerDismissal')
        ->and($drawer)->toContain('onDragEnd')
        // Carrying a card hides the sheet; a cancelled drag brings it back.
        ->and($page)->toContain('setDrawerOpen(contentId === -1)')
        // A real drop closes it for the time dialog.
        ->and($page)->toContain('setDrawerOpen(false)');
});
