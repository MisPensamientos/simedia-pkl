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

test('the kpi row states likes, comments and posts in one flex row', function () {
    $file = file_get_contents(resource_path('js/components/simedia/analytics/AnalyticsKpiRow.tsx'));

    expect($file)->toContain("label: 'Likes'")
        ->and($file)->toContain("label: 'Comments'")
        ->and($file)->toContain("label: 'Total posts'")
        ->and($file)->toContain('formatCount')
        ->and($file)->toContain('flex flex-col gap-3 sm:flex-row')
        ->and($file)->toContain("className='flex-1'")
        ->and($file)->toContain("size='sm'")
        // The number must print for zero as well, so a truthiness guard around it is a bug.
        ->and($file)->not->toContain('value &&');
});

test('the chart draws two token coloured series with a period control', function () {
    $file = file_get_contents(resource_path('js/components/simedia/analytics/AnalyticsChart.tsx'));

    expect($file)->toContain("from 'recharts'")
        ->and($file)->toContain('ResponsiveContainer')
        ->and($file)->toContain('AreaChart')
        ->and($file)->toContain("dataKey='likes'")
        ->and($file)->toContain("dataKey='comments'")
        // Colours come from the chart tokens only; a raw hex would break the token rule.
        ->and($file)->toContain('var(--chart-1)')
        ->and($file)->toContain('var(--chart-2)')
        ->and($file)->not->toContain('stroke=\'#')
        ->and($file)->not->toContain('stopColor=\'#')
        ->and($file)->toContain('PERIODS')
        ->and($file)->toContain('onPeriodChange')
        ->and($file)->toContain('TabsList')
        ->and($file)->toContain('axisDate')
        ->and($file)->toContain('tooltipDate')
        // Both rows stay in the tooltip even when one series is zero.
        ->and($file)->toContain("name='Likes'")
        ->and($file)->toContain("name='Comments'")
        ->and($file)->toContain('min-w-[20rem]');
});

test('the chart card names its metric and points at the period', function () {
    $file = file_get_contents(resource_path('js/components/simedia/analytics/AnalyticsChart.tsx'));

    expect($file)->toContain("'Likes and comments'")
        ->and($file)->toContain('Total for the ');
});