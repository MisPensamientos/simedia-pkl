import { useState } from 'react'

import { ChartBarIcon } from '@phosphor-icons/react'

import AnalyticsChart from '@/components/simedia/analytics/AnalyticsChart'
import AnalyticsKpiRow from '@/components/simedia/analytics/AnalyticsKpiRow'
import ContentGrid from '@/components/simedia/content/ContentGrid'
import { SimediaEmptyState, SimediaPageHeader } from '@/components/simedia/SimediaUi'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue
} from '@/components/ui/select'
import { analyticsSummary, seriesForPeriod } from '@/lib/analytics'
import { STATE_LABEL, buildPublicationGrid, type GridRow } from '@/lib/content-grid'
import { relativeTime } from '@/lib/relative-time'
import { MOCK_METRICS, seriesForAccount } from '@/mock/analytics'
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
 *
 * shortcut: a tile opens nothing here; the post detail does not exist yet, and a stacked dialog is
 * forbidden by docs/design.md.
 */
const Analytics = () => {
  const [period, setPeriod] = useState<AnalyticsPeriod>('3m')
  const [accountId, setAccountId] = useState('all')

  const grid = buildPublicationGrid(MOCK_CONTENTS, MOCK_PUBLICATIONS, MOCK_ACCOUNTS)
  const metricsById = new Map(MOCK_METRICS.map((row) => [row.content_id, row]))
  const rows = grid.published.filter((row) => accountId === 'all' || row.publication.account_id === accountId)

  const postRows: GridRow[] = rows.map((row) => ({
    id: row.content.id,
    title: row.content.title,
    imageUrl: row.content.media_url ?? row.content.targets?.[0]?.preview_url ?? null,
    stateLabel: STATE_LABEL[row.publication.state],
    time: row.publication.updated_at ? relativeTime(row.publication.updated_at) : '',
    meta: row.account?.handle ?? '',
    stats: metricsById.get(row.content.id)
  }))

  const summary = analyticsSummary(postRows.map((row) => row.stats ?? { likes: 0, comments: 0 }))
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
          }
        />

        <AnalyticsKpiRow summary={summary} />

        <AnalyticsChart points={points} period={period} onPeriodChange={setPeriod} />

        {rows.length === 0 ? (
          <SimediaEmptyState
            icon={<ChartBarIcon aria-hidden='true' className='size-5' />}
            title='No published posts yet'
            description='Publish a post from a connected account and its metrics appear here.'
          />
        ) : (
          <ContentGrid
            rows={postRows}
            visibleCount={postRows.length}
            heading='Published posts'
            onOpen={() => {}}
          />
        )}
      </div>
    </AppLayout>
  )
}

export default Analytics
