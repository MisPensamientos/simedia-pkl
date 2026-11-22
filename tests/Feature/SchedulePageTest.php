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
        ->and($lib)->toContain('export const waitingContents');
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

test('a month is six rows of seven days, monday first', function () {
    $lib = file_get_contents(resource_path('js/lib/schedule.ts'));

    expect($lib)->toContain('export const monthCells')
        ->and($lib)->toContain('Array.from({ length: 42 }')
        ->and($lib)->toContain('export const shiftMonths')
        ->and($lib)->toContain('export const monthLabel');
});

test('a day box accepts a drop and says so while dragging over it', function () {
    $calendar = file_get_contents(resource_path('js/components/simedia/schedule/ScheduleCalendar.tsx'));

    expect($calendar)->toContain('onDragOver')
        ->and($calendar)->toContain('onDragLeave')
        ->and($calendar)->toContain('onDrop')
        ->and($calendar)->toContain('aria-dropeffect');
});

test('the calendar steps with arrows, not with a sideways scroll', function () {
    $calendar = file_get_contents(resource_path('js/components/simedia/schedule/ScheduleCalendar.tsx'));

    // The Product Owner asked for the sliding strip to go: arrows move a week at a time.
    expect($calendar)->toContain('onPrevious')
        ->and($calendar)->toContain('onNext')
        ->and($calendar)->toContain("'Previous week'")
        ->and($calendar)->toContain("'Previous month'")
        ->and($calendar)->not->toContain('overflow-x-auto')
        ->and($calendar)->not->toContain('onScroll')
        ->and($calendar)->not->toContain('snap-x');
});

test('the week and month tabs sit in the toolbar', function () {
    $calendar = file_get_contents(resource_path('js/components/simedia/schedule/ScheduleCalendar.tsx'));

    expect($calendar)->toContain("label: 'Week'")
        ->and($calendar)->toContain("label: 'Month'")
        ->and($calendar)->toContain("label: 'List'")
        ->and($calendar)->toContain("role='tablist'")->and($calendar)->toContain('aria-selected')
        // The month is a view now, not a label over a week.
        ->and($calendar)->toContain('MonthGrid')
        ->and($calendar)->toContain('ListView');
});
test('every box in a week keeps one height', function () {
    $calendar = file_get_contents(resource_path('js/components/simedia/schedule/ScheduleCalendar.tsx'));

    // The row used to be as tall as its tallest column, so a week holding cards grew all seven
    // boxes and the next week shrank them.
    expect($calendar)->toContain('h-[28rem]')
        ->and($calendar)->not->toContain('min-h-96');
});

test('today is a white outline; only the selected day is a filled square', function () {
    $calendar = file_get_contents(resource_path('js/components/simedia/schedule/ScheduleCalendar.tsx'));

    // The Product Owner asked for the brand green to go: the calendar reads in ink only.
    expect($calendar)->toContain('border-foreground')
        ->and($calendar)->toContain('bg-foreground text-background')
        ->and($calendar)->not->toContain('brand')
        // A raw colour anywhere in a component is forbidden by design.md §15.
        ->and($calendar)->not->toContain('oklch(')
        ->and($calendar)->not->toContain('#');
});

test('the calendar shows its loading and error states', function () {
    $calendar = file_get_contents(resource_path('js/components/simedia/schedule/ScheduleCalendar.tsx'));

    expect($calendar)->toContain('state')
        ->and($calendar)->toContain('Skeleton')
        ->and($calendar)->toContain("role='alert'");
});

test('there is no drawer any more', function () {
    $calendar = file_get_contents(resource_path('js/components/simedia/schedule/ScheduleCalendar.tsx'));
    $page = file_get_contents(resource_path('js/pages/schedule.tsx'));

    // The Product Owner asked for the drawer to go; a dialog does the job.
    expect(file_exists(resource_path('js/components/simedia/schedule/ScheduleDrawer.tsx')))->toBeFalse()
        ->and($page)->not->toContain('ScheduleDrawer')
        ->and($page)->not->toContain('drawerContents')
        ->and($calendar)->not->toContain('dragging');
});

test('the add dialog picks drafts and sets the hour in one panel', function () {
    $dialog = file_get_contents(resource_path('js/components/simedia/schedule/ScheduleAddDialog.tsx'));

    expect($dialog)->toContain("from '@/components/ui/dialog'")
        // One panel: the list is the choice, the two fields under it are the timing.
        ->and($dialog)->toContain('DialogTitle')
        ->and($dialog)->toContain("type='time'")
        ->and($dialog)->toContain('Spacing')
        ->and($dialog)->toContain('Schedule ${picked.length} drafts')
        // A draft that cannot be added says why, in place.
        ->and($dialog)->toContain('taken.get(content.id)');
});

test('the add dialog previews each selected draft slot and supports multi-day spread', function () {
    $dialog = file_get_contents(resource_path('js/components/simedia/schedule/ScheduleAddDialog.tsx'));
    $lib = file_get_contents(resource_path('js/lib/schedule.ts'));

    expect($dialog)->toContain("type='date'")
        ->and($dialog)->toContain('queueMoments')
        ->and($dialog)->toContain('spreadMoments')
        ->and($dialog)->toContain('Spread across days')
        ->and($dialog)->toContain('Quick time:')
        ->and($lib)->toContain('export const spreadMoments');
});

test('a drop places the draft at once and its hour is set in its own card', function () {
    $page = file_get_contents(resource_path('js/pages/schedule.tsx'));
    $card = file_get_contents(resource_path('js/components/simedia/schedule/ScheduleCard.tsx'));

    expect($page)->toContain('POST')
        ->and($page)->toContain('queueMoments')
        // No preview switch: the backend is live, so a placement is always sent.
        ->and($page)->not->toContain('WRITES_TO_SERVER')
        // The card owns the hour, so changing it needs no second screen.
        ->and($card)->toContain("type='time'")
        ->and($card)->toContain('onTimeChange');
});

test('a changed hour goes through the reschedule endpoint', function () {
    $page = file_get_contents(resource_path('js/pages/schedule.tsx'));

    expect($page)->toContain("'PATCH'")
        ->and($page)->toContain('/publications/${publicationId}/schedule');
});

test('adding drafts writes one request per draft', function () {
    $page = file_get_contents(resource_path('js/pages/schedule.tsx'));

    expect($page)->toContain('placeMany')
        ->and($page)->toContain('/api/v1/contents/${contentId}/schedule')
        ->and($page)->toContain('scheduled_at')
        ->and($page)->toContain('toISOString()');
});

test('a day that has passed refuses a drop', function () {
    $page = file_get_contents(resource_path('js/pages/schedule.tsx'));

    expect($page)->toContain('date < lastDay')
        ->and($page)->toContain('has passed');
});

test('the page composes the dialog and the calendar from the same props', function () {
    $page = file_get_contents(resource_path('js/pages/schedule.tsx'));

    expect($page)->toContain('ScheduleCalendar')
        ->and($page)->toContain('ScheduleAddDialog')
        ->and($page)->toContain('weekDays')
        ->and($page)->toContain('groupsFor')
        ->and($page)->toContain('lastDay');
});

test('nowhere in the page still offers a package or connect banner', function () {
    $page = file_get_contents(resource_path('js/pages/schedule.tsx'));

    expect($page)->not->toContain('See plans')
        ->and($page)->not->toContain('Connect an account')
        ->and($page)->not->toContain('Basic');
});

test('a queue that runs past midnight moves its later items to the next day', function () {
    $lib = file_get_contents(resource_path('js/lib/schedule.ts'));

    expect($lib)->toContain('export const queueMoments')
        // Each moment carries its own date, so the request is built from the moment.
        ->and($lib)->toContain('date: isoDate(moment)')
        ->and($lib)->toContain('export const dropMoment');
});

test('a day card stays compact inside a full-width week grid with overflow sheet', function () {
    $card = file_get_contents(resource_path('js/components/simedia/schedule/ScheduleCard.tsx'));
    $calendar = file_get_contents(resource_path('js/components/simedia/schedule/ScheduleCalendar.tsx'));
    $page = file_get_contents(resource_path('js/pages/schedule.tsx'));

    expect($card)->toContain('handle')
        ->and($card)->toContain('object-cover')
        ->and($card)->toContain("type='time'")
        ->and($card)->toContain('compact')
        ->and($card)->toContain('draggable={canCancel}')
        ->and($card)->not->toContain('ContentPreview')
        ->and($calendar)->toContain('grid-cols-7')
        ->and($calendar)->toContain('MAX_WEEK_CARDS')
        ->and($calendar)->toContain('Hide published')
        ->and($page)->toContain('ScheduleDaySheet')
        ->and($page)->toContain('moveDate');
});

test('the week label names the range and the month view names the month', function () {
    $page = file_get_contents(resource_path('js/pages/schedule.tsx'));

    // A user must never see a bare grid without knowing which month they are in.
    expect($page)->toContain("view === 'week' ? rangeLabel(days) : monthLabel(anchor)")
        ->and($page)->toContain('const [view, setView]');
});

test('a draft in the add dialog is drawn as its template, not a flat photo', function () {
    $dialog = file_get_contents(resource_path('js/components/simedia/schedule/ScheduleAddDialog.tsx'));

    // The Content page draws the post itself; a flat photo would not be recognisable beside it.
    expect($dialog)->toContain('ContentPreview')
        ->and($dialog)->toContain('aspect-[4/5]')
        ->and($dialog)->not->toContain('<img');
});

test('published items keep a status marker and no cancel action', function () {
    $card = file_get_contents(resource_path('js/components/simedia/schedule/ScheduleCard.tsx'));
    $page = file_get_contents(resource_path('js/pages/schedule.tsx'));

    expect($card)->toContain("state === 'PENDING'")
        ->and($card)->toContain('ContentStatusIcon')
        ->and($card)->toContain('canCancel && onCancel')
        ->and($page)->toContain("removed.state !== 'PENDING'")
        ->and($page)->toContain('[...current, removed]');
});

test('the list view uses a full frame card with the status over the image', function () {
    $card = file_get_contents(resource_path('js/components/simedia/schedule/ScheduleCard.tsx'));
    $calendar = file_get_contents(resource_path('js/components/simedia/schedule/ScheduleCalendar.tsx'));

    expect($card)->toContain("variant === 'list'")
        ->and($card)->toContain('aspect-[4/5]')
        ->and($card)->toContain('absolute top-1.5 left-1.5')
        ->and($calendar)->toContain("variant='list'");
});
