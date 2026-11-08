<?php

test('the analytics rules slice a window and format counts', function () {
    $lib = file_get_contents(resource_path('js/lib/analytics.ts'));

    expect($lib)->toContain('export const seriesForDays')
        ->and($lib)->toContain('slice(-')
        ->and($lib)->toContain('export const analyticsSummary')
        ->and($lib)->toContain('export const formatCount')
        ->and($lib)->toContain("Intl.NumberFormat('en-US')")
        ->and($lib)->toContain('export const axisDate')
        ->and($lib)->toContain('export const tooltipDate')
        // The named periods are gone: the page's filter row owns the window now, and a second
        // vocabulary for the same thing is how two pages end up disagreeing about "last 7 days".
        ->and($lib)->not->toContain('PERIODS')
        ->and($lib)->not->toContain('periodDays')
        ->and($lib)->not->toContain('seriesForPeriod');
});

test('the analytics types carry the metric point the server sends', function () {
    $types = file_get_contents(resource_path('js/types/narvia-types.ts'));

    expect($types)->toContain('export type MetricPoint')
        ->and($types)->toContain('export type PostMetric')
        // The named period type went with the in-card period control.
        ->and($types)->not->toContain('export type AnalyticsPeriod')
        // Views is the third series; every point and every post carries it.
        ->and($types)->toContain('views: number');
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
        // The period control moved out of the card into the page's filter row.
        ->and($file)->not->toContain('PERIODS')
        ->and($file)->not->toContain('onPeriodChange')
        ->and($file)->not->toContain('TabsList')
        ->and($file)->toContain('rangeLabel')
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
        // The label now comes from the page, so the card itself no longer names a fixed period.
        ->and($file)->toContain('rangeLabel')
        ->and($file)->toContain('Total for ')
        ->and($file)->toContain('axisDate')
        ->and($file)->toContain('formatCount');
});

test('the chart card names its metric and the window it plots', function () {
    $file = file_get_contents(resource_path('js/components/simedia/analytics/AnalyticsChart.tsx'));

    expect($file)->toContain("'Likes and comments'")
        ->and($file)->toContain('Total for ')
        // No control inside the card: the page's filter row owns the window for both charts, so a
        // second control could not disagree with it.
        ->and($file)->not->toContain('Tabs')
        ->and($file)->not->toContain('CardAction');
});

test('the analytics page composes kpi, charts, one filter row and the post grid', function () {
    $page = file_get_contents(resource_path('js/pages/analytics.tsx'));

    expect($page)->toContain('AnalyticsKpiRow')
        ->and($page)->toContain('AnalyticsChart')
        ->and($page)->toContain('AnalyticsViewsChart')
        ->and($page)->toContain('ContentGrid')
        ->and($page)->toContain('seriesForDays')
        ->and($page)->toContain('analyticsSummary')
        // The same three controls the Content page uses, so both pages mean the same thing by a
        // range, an account, and a platform.
        ->and($page)->toContain('ContentFilters')
        ->and($page)->toContain('DEFAULT_FILTERS')
        ->and($page)->toContain('TIME_RANGES')
        ->and($page)->toContain('useState<ContentFiltersState>(DEFAULT_FILTERS)')
        ->and($page)->not->toContain('useState<AnalyticsPeriod>')
        ->and($page)->not->toContain('Clear account filter')
        // The `All accounts` option lives in the shared filter row now, so the page only points at it.
        ->and($page)->toContain('ContentFilters')
        // The grid must be fed only posts whose account matches the filter.
        ->and($page)->toContain('metricsById')
        ->and($page)->toContain('usePage<AnalyticsPageProps>')
        ->and($page)->toContain('SimediaEmptyState');
});

test('the kpi totals follow the chosen window', function () {
    $page = file_get_contents(resource_path('js/pages/analytics.tsx'));
    $lib = file_get_contents(resource_path('js/lib/analytics.ts'));
    $row = file_get_contents(resource_path('js/components/simedia/analytics/AnalyticsKpiRow.tsx'));

    expect($lib)->not->toContain('summaryForPeriod')
        ->and($page)->toContain('analyticsSummary')
        ->and($page)->toContain('activityWindow')
        // The window comes from the filter row's range, not from a named period.
        ->and($page)->toContain('TIME_RANGES')
        // The KPI row reads the one `rows` set, so no second date filter can disagree with the grid.
        ->and($page)->not->toContain('summary = summaryForPeriod')
        // The all-time label is gone together with the all-time numbers.
        ->and($row)->not->toContain('All time');
});

test('the post grid shows only posts from the chosen window', function () {
    $page = file_get_contents(resource_path('js/pages/analytics.tsx'));

    // A KPI that counts posts in the window must not sit above a grid counting every post ever.
    expect($page)->toContain('activityWindow')
        ->and($page)->toContain('witaDate')
        ->and($page)->toContain('No posts in this period');
});

test('analytics filters through the same single control as content', function () {
    $page = file_get_contents(resource_path('js/pages/analytics.tsx'));
    $filters = file_get_contents(resource_path('js/components/simedia/content/ContentFilters.tsx'));

    expect($page)->toContain('<ContentFilters')
        ->and($page)->toContain('setFilters(DEFAULT_FILTERS)')
        ->and($page)->toContain('filterActive')
        // Filtering by platform needs the handle-to-platform map the account rows carry.
        ->and($page)->toContain('accountRows')
        // One trigger on the page; the three axes are groups inside its panel.
        ->and($filters)->toContain('PopoverTrigger')
        ->and($filters)->toContain('All accounts')
        ->and($filters)->toContain('All platforms')
        ->and($filters)->toContain('All time')
        ->and($filters)->toContain('Clear all');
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

test('all time counts every published post, not only the chart window', function () {
    $page = file_get_contents(resource_path('js/pages/analytics.tsx'));
    $lib = file_get_contents(resource_path('js/lib/analytics.ts'));

    // One `rows` set feeds both the KPI row and the grid: under All time, no date bound applies.
    expect($page)->toContain('days === null')
        ->and($page)->toContain('analyticsSummary')
        ->and($page)->not->toContain('summaryForPeriod')
        // The old double filter only confused the two; `rows` is already windowed.
        ->and($lib)->not->toContain('export const summaryForPeriod');
});

test('the chart still names the window it plots under all time', function () {
    $page = file_get_contents(resource_path('js/pages/analytics.tsx'));

    expect($page)->toContain('const chartDays = days ?? 90')
        ->and($page)->toContain('rangeLabel');
});

test('a window without metrics shows an empty chart card, not an empty axis', function () {
    $engagement = file_get_contents(resource_path('js/components/simedia/analytics/AnalyticsChart.tsx'));
    $views = file_get_contents(resource_path('js/components/simedia/analytics/AnalyticsViewsChart.tsx'));

    expect($engagement)->toContain('SimediaEmptyState')
        ->and($engagement)->toContain('points.some(')
        ->and($engagement)->toContain('point.likes > 0 || point.comments > 0')
        ->and($views)->toContain('SimediaEmptyState')
        ->and($views)->toContain('points.some(')
        ->and($views)->toContain('point.views > 0')
        // The loading state still comes first: skeleton, then empty, then the chart.
        ->and($engagement)->toContain('loading ? (')
        ->and($views)->toContain('loading ? (')
        ->and($engagement)->toContain('No metrics in this period')
        ->and($views)->toContain('No metrics in this period');
});

test('both chart cards take a loading flag and render a skeleton for it', function () {
    foreach (['AnalyticsChart', 'AnalyticsViewsChart'] as $name) {
        $file = file_get_contents(resource_path("js/components/simedia/analytics/{$name}.tsx"));

        // A comment claiming the states are deferred proves nothing; the branch has to exist.
        expect($file)->toContain('loading?: boolean')
            ->and($file)->toContain('<Skeleton');
    }
});
