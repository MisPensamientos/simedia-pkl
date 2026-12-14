import { useEffect, useState } from 'react'

import { ArrowsClockwiseIcon, ChartBarIcon } from '@phosphor-icons/react'
import { router, usePage } from '@inertiajs/react'
import { toast } from 'sonner'

import AnalyticsChart from '@/components/simedia/analytics/AnalyticsChart'
import { useLocale } from '@/components/LocaleProvider'
import AnalyticsKpiRow from '@/components/simedia/analytics/AnalyticsKpiRow'
import ExternalMediaGrid from '@/components/simedia/analytics/ExternalMediaSection'
import ContentDetailDialog from '@/components/simedia/content/ContentDetailDialog'
import ContentFilters, {
  DEFAULT_FILTERS,
  TIME_RANGES,
  type ContentFiltersState
} from '@/components/simedia/content/ContentFilters'
import ContentGrid from '@/components/simedia/content/ContentGrid'
import { Button } from '@/components/ui/button'
import { SimediaEmptyState, SimediaPageHeader } from '@/components/simedia/SimediaUi'
import { useDayRollover } from '@/hooks/use-day-rollover'
import { usePublicationWatch } from '@/hooks/use-publication-watch'
import { activityWindow, witaDate } from '@/lib/dashboard'
import { allTimeSeries, analyticsSummary, seriesForDays, type DatedMetricEntry } from '@/lib/analytics'
import { STATE_LABEL, buildPublicationGrid, findPublicationRow, publishedAt, slideUrls, type GridRow } from '@/lib/content-grid'
import { relativeTime } from '@/lib/relative-time'
import { cn } from '@/lib/utils'
import AppLayout from '@/layouts/AppLayout'
import { apiHeaders } from '@/lib/http'
import type { Platform } from '@/configs/platforms'
import type { Content, ExternalInstagramMedia, InstagramAccount, MetricPoint, PostMetric, Publication } from '@/types/narvia-types'

/** Everything the page plots, sent with the page. */
type AnalyticsPageProps = {
  contents: Content[]
  publications: Publication[]
  accounts: InstagramAccount[]
  metrics: PostMetric[]
  series: Record<string, MetricPoint[]>
  externalMedia?: ExternalInstagramMedia[]
  lastDay: string
}

/**
 * How the published posts performed: totals, two charts over the chosen window, and the posts
 * themselves.
 *
 * One filter row drives all of them — KPI, chart series, and grid — so the numbers on screen always
 * describe the same set of posts. The same three controls the Content page uses, because "last 7
 * days" and an account have to mean the same thing on both pages.
 *
 * shortcut: loading and error states are unreachable without the API, add them with the fetch.
 */
const Analytics = () => {
  const { t } = useLocale()
  const { contents, publications, accounts: serverAccounts, metrics, series, externalMedia = [], lastDay } =
    usePage<AnalyticsPageProps>().props

  useDayRollover(lastDay)
  const [filters, setFilters] = useState<ContentFiltersState>(DEFAULT_FILTERS)
  const [selectedId, setSelectedId] = useState<number | null>(null)
  const [refreshingMetrics, setRefreshingMetrics] = useState(false)

  useEffect(() => {
    const param = new URLSearchParams(window.location.search).get('account')?.trim()
    if (!param) {
      return
    }

    const matched = serverAccounts.find(
      (entry) => entry.handle.toLowerCase() === param.replace(/^@/, '').toLowerCase()
    )

    if (matched) {
      setFilters((current) => (current.accountId === matched.handle ? current : { ...current, accountId: matched.handle }))
    }
  }, [serverAccounts])

  const grid = buildPublicationGrid(contents, publications, serverAccounts)
  const metricsById = new Map(metrics.map((row) => [row.content_id, row]))

  // Series and metrics travel with the poll, or both charts blank on the first refresh.
  usePublicationWatch(publications, ['contents', 'publications', 'accounts', 'metrics', 'series'])

  const days = TIME_RANGES.find((range) => range.value === filters.days)?.days ?? null
  // The charts always have a window: they plot a fixed number of days, so "all time" would either
  // draw a year or draw nothing. With no range chosen they fall back to the longest range on offer.
  const chartDays = days ?? 90
  const dates = activityWindow(lastDay, chartDays)
  const inRange = new Set(dates)

  // Every comparison here is by handle, the one value both the row list and the account list share.
  const selectedHandle = filters.accountId === 'all' ? null : filters.accountId
  const selectedPlatform =
    filters.platform === 'all'
      ? null
      : ((serverAccounts.find((row) => row.handle === selectedHandle)?.platform ?? 'instagram') as Platform['value'])

  const accountHandle = (accountId: string | null): string | null =>
    serverAccounts.find((account) => account.id === accountId)?.handle ?? null
  const handlePlatform = (handle: string | null): Platform['value'] =>
    (serverAccounts.find((row) => row.handle === handle)?.platform ?? 'instagram') as Platform['value']

  const rows = grid.published.filter((row) => {
    // The heading says "Published posts", and All time removes the only other bound: without this,
    // a post scheduled for next month or a cancelled schedule would be counted and drawn.
    if (row.publication.state !== 'PUBLISHED') {
      return false
    }

    const handle = accountHandle(row.publication.account_id)

    if (selectedHandle !== null && handle !== selectedHandle) {
      return false
    }

    if (selectedPlatform !== null && handlePlatform(handle) !== selectedPlatform) {
      return false
    }

    // `rows` is the one set the KPI row and the grid both read; the chart window never narrows it.
    if (days === null) {
      return true
    }

    // A publication without a date cannot be shown to fall inside a window.
    const at = publishedAt(row.publication)

    return at !== null && inRange.has(witaDate(at))
  })

  // The tile promises a dialog, so it opens the same detail the Content page opens rather than
  // doing nothing; the account is always present because every row here has a publication.
  const selected = selectedId === null ? null : findPublicationRow(grid, String(selectedId))
  const selectedMetrics = selectedId === null ? undefined : metricsById.get(selectedId)

  const postRows: GridRow[] = rows.map((row) => {
    const at = publishedAt(row.publication)

    return {
      id: row.content.id,
      title: row.content.title,
      imageUrl: row.content.media_url ?? row.content.targets?.[0]?.preview_url ?? null,
      // The post, not its source photo: Analytics reads the same cards the Content grid shows.
      content: row.content,
      stateLabel: STATE_LABEL[row.publication.state],
      time: at !== null ? relativeTime(at) : '',
      meta: row.account?.handle ?? '',
      platform: 'instagram',
      slideCount: slideUrls(row.content).length,
      stats: metricsById.get(row.content.id)
    }
  })

  const filteredExternalMedia = externalMedia.filter((item) => {
    const handle = accountHandle(item.account_id)

    if (selectedHandle !== null && handle !== selectedHandle) {
      return false
    }

    if (selectedPlatform !== null && handlePlatform(handle) !== selectedPlatform) {
      return false
    }

    if (days === null) {
      return true
    }

    return item.published_at !== null && inRange.has(witaDate(item.published_at))
  })

  const handleByAccountId = new Map(serverAccounts.map((entry) => [String(entry.id), entry.handle]))

  // Under All time `rows` holds every published post, and the KPI row reads that same set rather than
  // re-filtering by a window the grid never applied.
  const summary = analyticsSummary([
    ...rows.map((row) => metricsById.get(row.content.id) ?? { likes: 0, comments: 0, views: 0 }),
    ...filteredExternalMedia.map((item) => ({
      likes: item.likes,
      comments: item.comments,
      views: item.views
    }))
  ])

  // The series is the whole account history, sliced to the window's length. A platform filter does
  // not change the line: the sample accounts only publish on Instagram, so the platform narrows the
  // lists and leaves the chart on the account it already had.
  const windowPoints = seriesForDays(
    series[
      selectedHandle === null
        ? 'all'
        : (serverAccounts.find((account) => account.handle === selectedHandle)?.id ?? 'all')
    ] ?? [],
    chartDays
  )
  const datedPosts: DatedMetricEntry[] = [
    ...rows.flatMap((row) => {
      const at = publishedAt(row.publication)
      const stat = metricsById.get(row.content.id)

      return at !== null && stat
        ? [{ date: witaDate(at), views: stat.views, likes: stat.likes, comments: stat.comments }]
        : []
    }),
    ...filteredExternalMedia.flatMap((item) =>
      item.published_at !== null
        ? [{ date: witaDate(item.published_at), views: item.views, likes: item.likes, comments: item.comments }]
        : []
    )
  ]
  const resolvedChart = days === null ? allTimeSeries(windowPoints, datedPosts) : { points: windowPoints, isAllTime: false }
  const points = resolvedChart.points
  // Under All time, older synced or published posts switch the chart to full history; otherwise it
  // names the exact fixed window it plots.
  const rangeLabel = resolvedChart.isAllTime ? 'all time' : `the last ${chartDays} days`

  const accounts = serverAccounts
    .filter((account) => (account.platform ?? 'instagram') === 'instagram')
    .map((account) => ({
      id: account.id,
      handle: account.handle,
      platform: (account.platform ?? 'instagram') as Platform['value']
    }))
  const filterActive =
    filters.accountId !== 'all' || filters.platform !== 'all' || filters.days !== 'all'

  /**
   * The only trigger for provider insights. Nothing on page load calls Composio: the button is
   * explicit, and the server cooldown keeps a double press from spending the same call twice.
   */
  const refreshMetrics = async () => {
    setRefreshingMetrics(true)

    try {
      const selectedAccount = selectedHandle !== null
        ? serverAccounts.find((account) => account.handle === selectedHandle) ?? null
        : null

      const response = await fetch('/api/v1/analytics/refresh', {
        method: 'POST',
        headers: apiHeaders(),
        body: JSON.stringify({
          include_instagram: true,
          ...(selectedAccount ? { account_id: Number(selectedAccount.id) } : {})
        })
      })

      const payload = (await response.json().catch(() => null)) as
        | {
            data?: {
              refreshed?: number
              skipped?: number
              cooldown?: number
              media_synced?: number
              warnings?: string[]
            }
            message?: string
          }
        | null

      if (!response.ok) {
        throw new Error(payload?.message ?? `Metrics could not be refreshed (HTTP ${response.status}).`)
      }

      const data = payload?.data
      const warnings = data?.warnings ?? []
      const mediaSynced = data?.media_synced ?? 0
      const refreshed = data?.refreshed ?? 0

      if (warnings.length > 0 && mediaSynced === 0 && refreshed === 0) {
        toast.warning(warnings[0])
      } else if (mediaSynced > 0) {
        toast.success(
          t('Synced {media} Instagram posts and refreshed {refreshed} metrics.', {
            media: mediaSynced,
            refreshed
          })
        )
      } else if (refreshed === 0) {
        if ((data?.cooldown ?? 0) > 0) {
          toast.info(t('Metrics were refreshed recently. Try again in a minute.'))
        } else {
          toast.info(t('No provider metrics to refresh yet.'))
        }
      } else {
        toast.success(`Refreshed metrics for ${refreshed} post${refreshed === 1 ? '' : 's'}.`)
      }

      router.reload({
        only: ['metrics', 'series'],
        onSuccess: () => {
          router.reload({ only: ['externalMedia'] })
        }
      })
    } catch (error) {
      toast.error(error instanceof Error ? error.message : t('Metrics could not be refreshed.'))
    } finally {
      setRefreshingMetrics(false)
    }
  }

  return (
    <AppLayout>
      <div className='flex flex-col gap-6'>
        <SimediaPageHeader
          title={t('Analytics')}
          description={t('How your published posts performed over a chosen period.')}
          actions={
            <Button
              variant='outline'
              size='sm'
              className='h-9 gap-1.5'
              disabled={refreshingMetrics}
              onClick={() => void refreshMetrics()}
            >
              <ArrowsClockwiseIcon
                aria-hidden='true'
                className={cn('size-4', refreshingMetrics && 'animate-spin motion-reduce:animate-none')}
              />
              {refreshingMetrics ? t('Refreshing…') : t('Refresh metrics')}
            </Button>
          }
        />

        <ContentFilters
          value={filters}
          accounts={accounts}
          active={filterActive}
          onChange={setFilters}
          onClear={() => setFilters(DEFAULT_FILTERS)}
        />

        <AnalyticsKpiRow summary={summary} />

        <AnalyticsChart points={points} rangeLabel={rangeLabel} />

        {rows.length === 0 && filteredExternalMedia.length === 0 ? (
          <SimediaEmptyState
            icon={<ChartBarIcon aria-hidden='true' className='size-5' />}
            title={t('No posts in this period')}
            description={t('Nothing was published in this range. Pick a longer period or another account.')}
          />
        ) : (
          <div className='flex flex-col gap-6'>
            {rows.length > 0 ? (
              <ContentGrid
                rows={postRows}
                visibleCount={postRows.length}
                heading={t('Published posts')}
                onOpen={setSelectedId}
              />
            ) : null}

            {filteredExternalMedia.length > 0 ? (
              <ExternalMediaGrid
                items={filteredExternalMedia}
                handleByAccountId={handleByAccountId}
                heading={t('Synced from Instagram')}
              />
            ) : null}
          </div>
        )}

        <ContentDetailDialog
          content={selected?.content ?? null}
          publication={selected?.publication ?? null}
          account={
            (selected?.publication &&
              serverAccounts.find((entry) => entry.id === selected.publication?.account_id)) ||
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
