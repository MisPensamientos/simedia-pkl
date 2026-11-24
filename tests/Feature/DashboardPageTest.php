<?php

use App\Models\Content;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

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

test('the attention strip hides itself and the kpi row states four totals', function () {
    $strip = file_get_contents(resource_path('js/components/simedia/dashboard/DashboardAttentionStrip.tsx'));
    $row = file_get_contents(resource_path('js/components/simedia/dashboard/DashboardKpiRow.tsx'));

    // The Product Owner chose no "All clear" card: nothing is rendered when nothing is wrong.
    expect($strip)->toContain('if (count === 0)')
        ->and($strip)->toContain('return null')
        ->and($strip)->toContain('Alert')
        ->and($strip)->toContain("variant='destructive'")
        ->and($strip)->toContain('publication')
        ->and($strip)->not->toContain('All clear')
        // Four cards, and the connected card shows the ratio, not a bare count.
        ->and($row)->toContain("label: 'Connected'")
        ->and($row)->toContain("label: 'Published'")
        ->and($row)->toContain("label: 'In process'")
        ->and($row)->toContain("label: 'Needs attention'")
        ->and($row)->toContain('of ')
        ->and($row)->toContain('grid grid-cols-2 gap-3 lg:grid-cols-4')
        ->and($row)->toContain("className='flex-1'")
        ->and($row)->toContain("size='sm'");
});

test('the composition donut and the activity bars stay monochrome', function () {
    $donut = file_get_contents(resource_path('js/components/simedia/dashboard/ContentCompositionChart.tsx'));
    $bars = file_get_contents(resource_path('js/components/simedia/dashboard/PublishingActivityChart.tsx'));

    expect($donut)->toContain('PieChart')
        ->and($donut)->toContain('Pie')
        ->and($donut)->toContain('ChartContainer')
        ->and($donut)->toContain('ChartTooltip')
        ->and($donut)->toContain("label: t('Published')")
        ->and($donut)->toContain("label: t('Draft')")
        // Tokens only, and the same monochrome language as Analytics.
        ->and($donut)->toContain('var(--color-foreground)')
        ->and($donut)->toContain('var(--color-muted-foreground)')
        ->and($donut)->not->toContain('var(--chart-')
        ->and($donut)->toContain('breakdown.total')
        ->and($bars)->toContain('BarChart')
        ->and($bars)->toContain("dataKey='published'")
        ->and($bars)->toContain('var(--color-foreground)')
        ->and($bars)->not->toContain('var(--chart-')
        // A day with a failure is marked with the destructive token, not a second colour series.
        ->and($bars)->toContain('var(--destructive)')
        ->and($bars)->toContain('axisDate');
});

test('a day whose only publications failed still draws a bar', function () {
    $file = file_get_contents(resource_path('js/components/simedia/dashboard/PublishingActivityChart.tsx'));

    // Recharts draws nothing for a zero value, so colouring the published bar per cell leaves a
    // failed-only day completely blank — on the one chart that shows when a failure happened.
    // Failures therefore get their own stacked bar, which renders even when published is zero.
    expect($file)->toContain("dataKey='failed'")
        ->and($file)->toContain('stackId=')
        ->and($file)->toContain("name={t('Failed')}");
});

test('the recent list is a five-card grid that opens the shared post detail', function () {
    $file = file_get_contents(resource_path('js/components/simedia/dashboard/RecentPublications.tsx'));

    expect($file)->toContain('export const RecentPublications')
        ->and($file)->toContain('onOpen')
        ->and($file)->toContain('publishedGridRows')
        ->and($file)->toContain('MediaTile')
        ->and($file)->toContain('ContentPreview')
        ->and($file)->toContain('slice(0, RECENT_PREVIEWS)')
        ->and($file)->toContain('xl:grid-cols-5')
        ->and($file)->toContain('Read more')
        ->and($file)->toContain('/simedia/content')
        ->and($file)->toContain('SimediaEmptyState')
        ->and($file)->not->toContain('CarouselCards')
        ->and($file)->not->toContain('RailItem')
        ->and($file)->not->toContain('onSelect')
        ->and($file)->not->toContain('/api/v1');
});

test('the dashboard page composes every section from one snapshot', function () {
    $page = file_get_contents(resource_path('js/pages/dashboard.tsx'));

    expect($page)->toContain('DashboardAttentionStrip')
        ->and($page)->toContain('DashboardKpiRow')
        ->and($page)->toContain('ContentCompositionChart')
        ->and($page)->toContain('PublishingActivityChart')
        ->and($page)->toContain('RecentPublications')
        ->and($page)->toContain('dashboardSnapshot')
        ->and($page)->toContain('buildPublicationGrid')
        ->and($page)->toContain('ContentDetailDialog')
        ->and($page)->toContain('serverAccounts')
        ->and($page)->toContain('usePage<DashboardPageProps>')
        // "Today" comes from the server in WITA, the same value Analytics anchors to.
        ->and($page)->toContain('lastDay');
});

test('the dashboard renders recent publications without the legacy carousel component', function () {
    $page = file_get_contents(resource_path('js/pages/dashboard.tsx'));

    expect($page)->not->toContain('carousel-cards')
        ->and(file_exists(resource_path('js/components/kokonutui/carousel-cards.tsx')))->toBeFalse();
});

test('the dashboard returns the same content count as the content page including drafts without draft_ready_at', function () {
    $user = User::factory()->create();
    Content::factory()->for($user)->create(['draft_ready_at' => null]);
    Content::factory()->for($user)->create(['draft_ready_at' => now()]);

    $this->actingAs($user)
        ->get('/simedia/home')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('contents', 2));

    $this->actingAs($user)
        ->get('/simedia/content')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('contents', 2));
});
