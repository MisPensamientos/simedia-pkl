<?php

test('list and dialog images decode off the main path', function () {
    $files = [
        'js/components/simedia/content/ContentDetailDialog.tsx',
        'js/components/simedia/accounts/AccountDetailDialog.tsx',
        'js/components/simedia/create/CreateAccountDialog.tsx',
        'js/components/simedia/reference/ReferenceCard.tsx',
        'js/pages/accounts.tsx',
    ];

    foreach ($files as $file) {
        $source = file_get_contents(resource_path($file));

        // Every picture is above or beside text on a page that already has its layout; decoding
        // them asynchronously keeps the main thread free while the list paints.
        expect($source)->toContain("decoding='async'");
    }
});

test('the charts never mount into a zero sized container', function () {
    $charts = [
        'js/components/simedia/analytics/AnalyticsChart.tsx',
        'js/components/simedia/dashboard/ContentCompositionChart.tsx',
        'js/components/simedia/dashboard/PublishingActivityChart.tsx',
    ];

    foreach ($charts as $chart) {
        $source = file_get_contents(resource_path($chart));

        // Recharts' default initialDimension is {-1,-1}, so its own render path warns
        // "width(-1) and height(-1)" once per chart on every load. An explicit starting size
        // silences it without delaying the render.
        expect($source)->toContain(
            $chart === 'js/components/simedia/dashboard/ContentCompositionChart.tsx'
                ? 'ChartContainer'
                : 'initialDimension={{ width: 320, height: 160 }}'
        );
    }
});

test('the charts reserve their space while the data is still loading', function () {
    $charts = [
        'js/components/simedia/analytics/AnalyticsChart.tsx',
        'js/components/simedia/dashboard/ContentCompositionChart.tsx',
        'js/components/simedia/dashboard/PublishingActivityChart.tsx',
    ];

    foreach ($charts as $chart) {
        $source = file_get_contents(resource_path($chart));

        // A chart whose data has not arrived must show a skeleton of its own height, never a
        // collapsed box that snaps open when the response lands.
        expect($source)->toContain('Skeleton');
    }
});
