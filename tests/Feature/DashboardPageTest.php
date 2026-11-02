<?php

test('the dashboard rules derive every number from the shared grid', function () {
    $lib = file_get_contents(resource_path('js/lib/dashboard.ts'));

    expect($lib)->toContain('export const ACTIVITY_DAYS = 14')
        ->and($lib)->toContain('export const witaDate')
        // WITA is UTC+8; the offset has to be added before the date is read.
        ->and($lib)->toContain('8 * 60 * 60 * 1000')
        ->and($lib)->toContain('getUTCDate')
        ->and($lib)->toContain('export const activityWindow')
        ->and($lib)->toContain('export type DashboardSnapshot')
        ->and($lib)->toContain('export const dashboardSnapshot')
        // A failure that a later publish recovered is not a problem: only the representative
        // publication decides, never a historical attempt.
        ->and($lib)->toContain("publication.state === 'FAILED'")
        // A day with no events still gets a row, otherwise the axis silently loses a slot.
        ->and($lib)->toContain('failed: 0')
        // The recent list is capped, the dashboard is one screen.
        ->and($lib)->toContain('RECENT_LIMIT = 5')
        ->and($lib)->toContain('slice(0, RECENT_LIMIT)')
        ->and($lib)->not->toContain('/api/v1');
});
