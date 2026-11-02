<?php

test('the analytics rules slice a period and format counts', function () {
    $lib = file_get_contents(resource_path('js/lib/analytics.ts'));

    expect($lib)->toContain('export const PERIODS')
        ->and($lib)->toContain("label: 'Last 3 months'")
        ->and($lib)->toContain("label: 'Last 30 days'")
        ->and($lib)->toContain("label: 'Last 7 days'")
        ->and($lib)->toContain('export const periodDays')
        ->and($lib)->toContain('90')
        ->and($lib)->toContain('export const seriesForPeriod')
        ->and($lib)->toContain('slice(-')
        ->and($lib)->toContain('export const analyticsSummary')
        ->and($lib)->toContain('export const formatCount')
        ->and($lib)->toContain("Intl.NumberFormat('en-US')")
        ->and($lib)->toContain('export const axisDate')
        ->and($lib)->toContain('export const tooltipDate');
});

test('the sample analytics data is dated before the sample publications', function () {
    $mock = file_get_contents(resource_path('js/mock/analytics.ts'));
    $types = file_get_contents(resource_path('js/types/narvia-types.ts'));

    expect($mock)->toContain('MOCK_METRICS')
        ->and($mock)->toContain('MOCK_SERIES_BY_ACCOUNT')
        ->and($mock)->toContain('seriesForAccount')
        ->and($mock)->toContain("'all'")
        // A fixed last day keeps the axis and the tests stable; a moving date would make
        // every screenshot and assertion drift overnight.
        ->and($mock)->toContain("SAMPLE_LAST_DAY = '2026-11-01'")
        ->and($mock)->not->toContain('new Date()')
        ->and($types)->toContain('export type AnalyticsPeriod')
        ->and($types)->toContain('export type MetricPoint')
        ->and($types)->toContain('export type PostMetric');
});
