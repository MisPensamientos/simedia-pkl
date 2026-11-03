import { useState } from 'react'

import { ChartBarIcon } from '@phosphor-icons/react'

import AnalyticsChart from '@/components/simedia/analytics/AnalyticsChart'
import AnalyticsKpiRow from '@/components/simedia/analytics/AnalyticsKpiRow'
import AnalyticsViewsChart from '@/components/simedia/analytics/AnalyticsViewsChart'
import ContentDetailDialog from '@/components/simedia/content/ContentDetailDialog'
import ContentGrid from '@/components/simedia/content/ContentGrid'
import { SimediaEmptyState, SimediaPageHeader } from '@/components/simedia/SimediaUi'
import { Button } from '@/components/ui/button'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue
} from '@/components/ui/select'
import { periodDays, seriesForPeriod, summaryForPeriod } from '@/lib/analytics'
import { STATE_LABEL, buildPublicationGrid, findPublicationRow, slideUrls, type GridRow } from '@/lib/content-grid'
import { activityWindow, witaDate } from '@/lib/dashboard'
import { relativeTime } from '@/lib/relative-time'
import { MOCK_METRICS, SAMPLE_LAST_DAY, seriesForAccount } from '@/mock/analytics'
import { MOCK_CONTENTS, MOCK_PUBLICATIONS } from '@/mock/content'
import { MOCK_ACCOUNTS } from '@/mock/wizard'
import AppLayout from '@/layouts/AppLayout'
import type { AnalyticsPeriod } from '@/types/narvia-types'

/**
 * How the published posts performed: totals, a chart over the chosen period, and the posts
 * themselves.
 *
 * The account filter drives all three together — KPI, chart series, and grid — so the numbers on
 * screen always describe the same set of posts.
 */
const Analytics = () => {
  const [period, setPeriod] = useState<AnalyticsPeriod>('3m')
  const [accountId, setAccountId] = useState('all')
  const [selectedId, setSelectedId] = useState<number | null>(null)

  const grid = buildPublicationGrid(MOCK_CONTENTS, MOCK_PUBLICATIONS, MOCK_ACCOUNTS)
  const metricsById = new Map(MOCK_METRICS.map((row) => [row.content_id, row]))

  // One period drives every number on the page: the KPI totals, both charts, and the grid. The
  // window is the same one the charts slice, so a KPI total can never describe a different set of
  // posts from the cards underneath it.
  const dates = activityWindow(SAMPLE_LAST_DAY, periodDays(period))
  const inRange = new Set(dates)

  const rows = grid.published.filter(
    (row) =>
      (accountId === 'all' || row.publication.account_id === accountId) &&
      (row.publication.updated_at === null || inRange.has(witaDate(row.publication.updated_at)))
  )

  // The tile promises a dialog, so it opens the same detail the Content page opens rather than
  // doing nothing; the account is always present because every row here has a publication.
  const selected = selectedId === null ? null : findPublicationRow(grid, String(selectedId))
  const selectedMetrics = selectedId === null ? undefined : metricsById.get(selectedId)

  const postRows: GridRow[] = rows.map((row) => ({
    id: row.content.id,
    title: row.content.title,
    imageUrl: row.content.media_url ?? row.content.targets?.[0]?.preview_url ?? null,
    stateLabel: STATE_LABEL[row.publication.state],
    time: row.publication.updated_at ? relativeTime(row.publication.updated_at) : '',
    meta: row.account?.handle ?? '',
    platform: 'instagram',
    slideCount: slideUrls(row.content).length,
    stats: metricsById.get(row.content.id)
  }))

  const summary = summaryForPeriod(
    rows.map((row) => ({
      ...(metricsById.get(row.content.id) ?? { likes: 0, comments: 0, views: 0 }),
      date: row.publication.updated_at ? witaDate(row.publication.updated_at) : ''
    })),
    dates
  )
  const points = seriesForPeriod(seriesForAccount(accountId), period)
  const accounts = MOCK_ACCOUNTS.filter((account) => account.connected)
  const accountLabel = (id: string): string => accounts.find((account) => account.id === id)?.handle ?? 'All accounts'

  return (
    <AppLayout>
      <div className='flex flex-col gap-6'>
        <SimediaPageHeader
          title='Analytics'
          description='How your published Instagram posts performed over a chosen period.'
          actions={
            <div className='flex items-center gap-2'>
              <Select value={accountId} onValueChange={(next) => setAccountId(next ?? 'all')}>
                <SelectTrigger size='sm' className='w-48' aria-label='Account'>
                  <SelectValue>{(value: string) => accountLabel(value)}</SelectValue>
                </SelectTrigger>

                <SelectContent>
                  <SelectItem value='all'>{'All accounts'}</SelectItem>

                  {accounts.map((account) => (
                    <SelectItem key={account.id} value={account.id}>
                      {account.handle}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>

              {/* A filter with no way back leaves a scoped number looking like a total. */}
              {accountId !== 'all' && (
                <Button
                  type='button'
                  variant='ghost'
                  size='sm'
                  onClick={() => setAccountId('all')}
                  aria-label='Clear account filter'
                >
                  Clear
                </Button>
              )}
            </div>
          }
        />

        <AnalyticsKpiRow summary={summary} />

        <AnalyticsChart points={points} period={period} onPeriodChange={setPeriod} />

        <AnalyticsViewsChart points={points} period={period} />

        {rows.length === 0 ? (
          <SimediaEmptyState
            icon={<ChartBarIcon aria-hidden='true' className='size-5' />}
            title='No posts in this period'
            description='Nothing was published in this range. Pick a longer period or another account.'
          />
        ) : (
          <ContentGrid
            rows={postRows}
            visibleCount={postRows.length}
            heading='Published posts'
            onOpen={setSelectedId}
          />
        )}

        <ContentDetailDialog
          content={selected?.content ?? null}
          publication={selected?.publication ?? null}
          account={
            (selected?.publication &&
              MOCK_ACCOUNTS.find((entry) => entry.id === selected.publication?.account_id)) ||
            null
          }
          stats={selectedMetrics}
          onOpenChange={(open) => !open && setSelectedId(null)}
        />
      </div>
    </AppLayout>
  )
}

export default Analytics
