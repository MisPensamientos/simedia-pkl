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
        ->and($types)->toContain('export type PostMetric')
        // Views is the third series; every point and every post carries it.
        ->and($types)->toContain('views: number')
        ->and($mock)->toContain('views:');
});

test('the kpi row states likes, comments, views and posts in one flex row', function () {
    $file = file_get_contents(resource_path('js/components/simedia/analytics/AnalyticsKpiRow.tsx'));

    expect($file)->toContain("label: 'Likes'")
        ->and($file)->toContain("label: 'Comments'")
        ->and($file)->toContain("label: 'Views'")
        ->and($file)->toContain("label: 'Total posts'")
        ->and($file)->toContain('formatCount')
        ->and($file)->toContain('flex flex-col gap-3 sm:flex-row')
        ->and($file)->toContain("className='flex-1'")
        ->and($file)->toContain("size='sm'")
        // The number must print for zero as well, so a truthiness guard around it is a bug.
        ->and($file)->not->toContain('value &&');
});

test('the engagement chart draws likes and comments as monochrome token series', function () {
    $file = file_get_contents(resource_path('js/components/simedia/analytics/AnalyticsChart.tsx'));

    expect($file)->toContain("from 'recharts'")
        ->and($file)->toContain('ResponsiveContainer')
        ->and($file)->toContain('AreaChart')
        ->and($file)->toContain("dataKey='likes'")
        ->and($file)->toContain("dataKey='comments'")
        // The Product Owner asked for the reference's white-to-black gradient: the series are ink
        // and muted ink, so no coloured chart token appears anywhere in the file.
        ->and($file)->toContain('var(--color-foreground)')
        ->and($file)->toContain('var(--color-muted-foreground)')
        ->and($file)->not->toContain('var(--chart-')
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

test('views has its own chart card, so the engagement chart stays readable', function () {
    $file = file_get_contents(resource_path('js/components/simedia/analytics/AnalyticsViewsChart.tsx'));

    expect($file)->toContain('AreaChart')
        ->and($file)->toContain("dataKey='views'")
        ->and($file)->toContain('var(--color-foreground)')
        ->and($file)->not->toContain('var(--chart-')
        ->and($file)->toContain("'Views'")
        ->and($file)->toContain('Total for the ')
        ->and($file)->toContain('axisDate')
        ->and($file)->toContain('formatCount');
});

test('the chart card names its metric and points at the period', function () {
    $file = file_get_contents(resource_path('js/components/simedia/analytics/AnalyticsChart.tsx'));

    expect($file)->toContain("'Likes and comments'")
        ->and($file)->toContain('Total for the ')
        // Title flush left, period control pinned top-right as in the reference.
        ->and($file)->toContain('flex flex-wrap items-start justify-between gap-3')
        ->and($file)->not->toContain('CardAction')
        // A fixed control width keeps the segments still when the active range changes; the
        // primitive gives every trigger `flex-1`, so each segment is the same size.
        ->and($file)->toContain('w-full sm:w-72')
        // The period control is the page's primary action on a phone; its segments must clear the
        // 44px touch target the primitive's default height cannot reach.
        ->and($file)->toContain('min-h-14')
        ->and($file)->toContain('min-h-11');
});

test('the analytics page composes kpi, chart, account filter and the post grid', function () {
    $page = file_get_contents(resource_path('js/pages/analytics.tsx'));

    expect($page)->toContain('AnalyticsKpiRow')
        ->and($page)->toContain('AnalyticsChart')
        ->and($page)->toContain('AnalyticsViewsChart')
        ->and($page)->toContain('ContentGrid')
        ->and($page)->toContain('seriesForPeriod')
        ->and($page)->toContain('summaryForPeriod')
        ->and($page)->toContain("useState<AnalyticsPeriod>('3m')")
        ->and($page)->toContain("'all'")
        ->and($page)->toContain('Select')
        ->and($page)->toContain("'All accounts'")
        // The grid must be fed only posts whose account matches the filter.
        ->and($page)->toContain('MOCK_METRICS')
        ->and($page)->toContain('SimediaEmptyState')
        ->and($page)->not->toContain('/api/v1');
});

test('the kpi totals follow the chosen period', function () {
    $page = file_get_contents(resource_path('js/pages/analytics.tsx'));
    $lib = file_get_contents(resource_path('js/lib/analytics.ts'));
    $row = file_get_contents(resource_path('js/components/simedia/analytics/AnalyticsKpiRow.tsx'));

    expect($lib)->toContain('export const summaryForPeriod')
        ->and($page)->toContain('summaryForPeriod')
        ->and($page)->toContain('periodDays')
        ->and($page)->not->toContain('summary = analyticsSummary')
        // The all-time label is gone together with the all-time numbers.
        ->and($row)->not->toContain('All time');
});

test('the post grid shows only posts from the chosen period', function () {
    $page = file_get_contents(resource_path('js/pages/analytics.tsx'));

    // A KPI that counts posts in the period must not sit above a grid counting every post ever.
    expect($page)->toContain('activityWindow')
        ->and($page)->toContain('witaDate')
        ->and($page)->toContain('No posts in this period');
});

test('the account filter can be cleared and says when it is active', function () {
    $page = file_get_contents(resource_path('js/pages/analytics.tsx'));

    // A filter with no way back leaves a scoped number looking like a total.
    expect($page)->toContain('Clear account filter')
        ->and($page)->toContain("accountId !== 'all'");
});

test('an analytics tile opens the same post detail with its metrics', function () {
    $page = file_get_contents(resource_path('js/pages/analytics.tsx'));

    // The tile advertises a dialog, so it has to open one; a dead `onOpen` breaks that promise.
    expect($page)->toContain('ContentDetailDialog')
        ->and($page)->toContain('findPublicationRow')
        ->and($page)->toContain('setSelectedId')
        ->and($page)->not->toContain('onOpen={() => {}}')
        // The detail is the publish detail, extended with the post's performance.
        ->and($page)->toContain('stats={selectedMetrics}');
});

test('the post detail shows performance only when it is given', function () {
    $file = file_get_contents(resource_path('js/components/simedia/content/ContentDetailDialog.tsx'));

    expect($file)->toContain('stats?:')
        ->and($file)->toContain('stats &&')
        ->and($file)->toContain("label: 'Likes'")
        ->and($file)->toContain("label: 'Comments'")
        ->and($file)->toContain("label: 'Views'")
        ->and($file)->toContain('formatCount')
        ->and($file)->not->toContain('stats.likes &&');
});
