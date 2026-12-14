import { useMemo, useState } from 'react'

import {
  ArrowLeftIcon,
  ArrowsClockwiseIcon,
  CalendarDotsIcon,
  ChartBarIcon,
  FileTextIcon,
  InstagramLogoIcon,
  MapPinIcon,
  SlidersHorizontalIcon
} from '@phosphor-icons/react'
import { Link, router, usePage } from '@inertiajs/react'
import { toast } from 'sonner'

import { useLocale } from '@/components/LocaleProvider'
import { AccountAvatar } from '@/components/simedia/accounts/AccountAvatar'
import { AccountDetailDialog } from '@/components/simedia/accounts/AccountDetailDialog'
import { AccountSetupWizard } from '@/components/simedia/accounts/AccountSetupWizard'
import AnalyticsChart from '@/components/simedia/analytics/AnalyticsChart'
import AnalyticsKpiRow from '@/components/simedia/analytics/AnalyticsKpiRow'
import ExternalMediaGrid from '@/components/simedia/analytics/ExternalMediaSection'
import ContentDetailDialog from '@/components/simedia/content/ContentDetailDialog'
import { TIME_RANGES } from '@/components/simedia/content/ContentFilters'
import ContentGrid from '@/components/simedia/content/ContentGrid'
import { useCreate } from '@/components/simedia/create/CreateProvider'
import { SimediaEmptyState } from '@/components/simedia/SimediaUi'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardDescription, CardHeader } from '@/components/ui/card'
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs'
import { TEMPLATES } from '@/configs/templates'
import { useDayRollover } from '@/hooks/use-day-rollover'
import { usePublicationWatch } from '@/hooks/use-publication-watch'
import AppLayout from '@/layouts/AppLayout'
import { templateFor, type AccountRow } from '@/lib/accounts'
import { allTimeSeries, analyticsSummary, formatCount, seriesForDays, type DatedMetricEntry } from '@/lib/analytics'
import {
  STATE_LABEL,
  buildPublicationGrid,
  findPublicationRow,
  publishedAt,
  slideUrls,
  type GridRow
} from '@/lib/content-grid'
import { activityWindow, witaDate } from '@/lib/dashboard'
import { apiHeaders } from '@/lib/http'
import { relativeTime } from '@/lib/relative-time'
import { cn } from '@/lib/utils'
import { draftFromContent } from '@/lib/wizard'
import type {
  AccountInsightsStats,
  Content,
  ExternalInstagramMedia,
  InstagramAccount,
  MetricPoint,
  NarviaTemplate,
  PostMetric,
  Province,
  Publication
} from '@/types/narvia-types'

type AccountDetailPageProps = {
  account: AccountRow
  instagramAccount: InstagramAccount
  accountStats?: AccountInsightsStats
  provinces: Province[]
  customTemplates: NarviaTemplate[]
  contents: Content[]
  publications: Publication[]
  metrics: PostMetric[]
  series: MetricPoint[]
  externalMedia?: ExternalInstagramMedia[]
  lastDay: string
}

type ApiPayload = {
  ok: boolean
  status: number
  data?: Record<string, unknown> | null
  message?: string
  errors?: Record<string, string[]>
}

const apiRequest = async (method: string, url: string, body?: unknown): Promise<ApiPayload> => {
  const response = await fetch(url, {
    method,
    headers: apiHeaders(body !== undefined),
    ...(body === undefined ? {} : { body: JSON.stringify(body) })
  })

  const parsed = (await response.json().catch(() => null)) as Omit<ApiPayload, 'ok' | 'status'> | null

  return { ok: response.ok, status: response.status, ...(parsed ?? {}) }
}

const apiReason = (payload: ApiPayload, fallback: string): string =>
  Object.values(payload.errors ?? {})[0]?.[0] ?? payload.message ?? fallback

const AccountDetail = () => {
  const { t, tText } = useLocale()
  const { openCreate } = useCreate()
  const {
    account,
    instagramAccount,
    accountStats,
    provinces,
    customTemplates,
    contents,
    publications,
    metrics,
    series,
    externalMedia = [],
    lastDay
  } = usePage<AccountDetailPageProps>().props

  useDayRollover(lastDay)
  usePublicationWatch(publications, ['contents', 'publications', 'metrics', 'series', 'externalMedia', 'accountStats'])

  const [daysFilter, setDaysFilter] = useState<string>('all')
  const [sourceFilter, setSourceFilter] = useState<'all' | 'instagram' | 'simedia'>('all')
  const [contentTab, setContentTab] = useState<'published' | 'scheduled' | 'drafts'>('published')
  const [selectedContentId, setSelectedContentId] = useState<number | null>(null)
  const [detailOpen, setDetailOpen] = useState(false)
  const [editingTemplate, setEditingTemplate] = useState(false)
  const [refreshingMetrics, setRefreshingMetrics] = useState(false)
  const [verifying, setVerifying] = useState(false)
  const [deleting, setDeleting] = useState(false)

  const accountList = useMemo(() => [instagramAccount], [instagramAccount])
  const handleByAccountId = useMemo(
    () => new Map([[String(account.id), account.handle]]),
    [account.id, account.handle]
  )
  const grid = useMemo(
    () => buildPublicationGrid(contents, publications, accountList),
    [contents, publications, accountList]
  )
  const metricsById = useMemo(
    () => new Map(metrics.map((row) => [row.content_id, row])),
    [metrics]
  )

  const days = TIME_RANGES.find((range) => range.value === daysFilter)?.days ?? null
  const chartDays = days ?? 90
  const dates = activityWindow(lastDay, chartDays)
  const inRange = useMemo(() => new Set(dates), [dates])

  const publishedRows = useMemo(
    () =>
      grid.published.filter((row) => {
        if (row.publication.state !== 'PUBLISHED') {
          return false
        }

        if (days === null) {
          return true
        }

        const at = publishedAt(row.publication)

        return at !== null && inRange.has(witaDate(at))
      }),
    [days, grid.published, inRange]
  )

  const filteredExternalMedia = useMemo(
    () =>
      externalMedia.filter((item) => {
        if (days === null) {
          return true
        }

        return item.published_at !== null && inRange.has(witaDate(item.published_at))
      }),
    [days, externalMedia, inRange]
  )

  const scheduledRows = useMemo(
    () =>
      grid.published.filter(
        (row) => row.publication.state === 'PENDING' || row.publication.state === 'SUBMITTING'
      ),
    [grid.published]
  )

  const summary = analyticsSummary([
    ...publishedRows.map((row) => metricsById.get(row.content.id) ?? { likes: 0, comments: 0, views: 0 }),
    ...filteredExternalMedia.map((item) => ({
      likes: item.likes,
      comments: item.comments,
      views: item.views
    }))
  ])

  const windowPoints = seriesForDays(series, chartDays)
  const datedPosts = useMemo<DatedMetricEntry[]>(() => {
    const entries: DatedMetricEntry[] = []

    for (const row of publishedRows) {
      const at = publishedAt(row.publication)
      const stat = metricsById.get(row.content.id)
      if (at !== null && stat) {
        entries.push({
          date: witaDate(at),
          views: stat.views,
          likes: stat.likes,
          comments: stat.comments
        })
      }
    }

    for (const item of filteredExternalMedia) {
      if (item.published_at !== null) {
        entries.push({
          date: witaDate(item.published_at),
          views: item.views,
          likes: item.likes,
          comments: item.comments
        })
      }
    }

    return entries
  }, [filteredExternalMedia, metricsById, publishedRows])

  const resolvedChart = days === null ? allTimeSeries(windowPoints, datedPosts) : { points: windowPoints, isAllTime: false }
  const points = resolvedChart.points
  const rangeLabel = resolvedChart.isAllTime ? 'all time' : `the last ${chartDays} days`
  const template = templateFor(account, customTemplates.length > 0 ? customTemplates : TEMPLATES)

  const publishedGridRows: GridRow[] = publishedRows.map((row) => {
    const at = publishedAt(row.publication)

    return {
      id: row.content.id,
      title: row.content.title,
      imageUrl: row.content.media_url ?? row.content.targets?.[0]?.preview_url ?? null,
      content: row.content,
      stateLabel: STATE_LABEL[row.publication.state],
      time: at !== null ? relativeTime(at) : '',
      meta: account.handle,
      platform: 'instagram',
      slideCount: slideUrls(row.content).length,
      stats: metricsById.get(row.content.id)
    }
  })

  const scheduledGridRows: GridRow[] = scheduledRows.map((row) => {
    const at = row.publication.scheduled_at_utc ?? row.publication.updated_at

    return {
      id: row.content.id,
      title: row.content.title,
      imageUrl: row.content.media_url ?? row.content.targets?.[0]?.preview_url ?? null,
      content: row.content,
      stateLabel: STATE_LABEL[row.publication.state],
      time: at ? relativeTime(at) : '',
      meta: account.handle,
      platform: 'instagram',
      slideCount: slideUrls(row.content).length
    }
  })

  const draftGridRows: GridRow[] = grid.drafts.map((content) => {
    const pub = grid.publicationsByContent.get(content.id)?.publication
    const stateLabel = !pub || pub.state === 'CANCELLED' ? 'Draft' : STATE_LABEL[pub.state]

    return {
      id: content.id,
      title: content.title,
      imageUrl: content.media_url ?? content.targets?.[0]?.preview_url ?? null,
      content,
      stateLabel,
      time: content.updated_at ? relativeTime(content.updated_at) : '',
      meta: account.handle,
      platform: 'instagram',
      slideCount: slideUrls(content).length
    }
  })

  const selected = selectedContentId === null ? null : findPublicationRow(grid, String(selectedContentId))
  const selectedMetrics = selectedContentId === null ? undefined : metricsById.get(selectedContentId)

  const canEditDraft = (id: number): boolean => {
    const state = grid.publicationsByContent.get(id)?.publication.state

    return state !== 'PENDING' && state !== 'SUBMITTING'
  }

  const editDraft = (id: number) => {
    if (!canEditDraft(id)) {
      return
    }

    const draft = grid.drafts.find((content) => content.id === id)
    if (!draft) {
      return
    }

    sessionStorage.setItem(
      `simedia:edit-draft:${id}`,
      JSON.stringify(draftFromContent(draft, account.handle))
    )

    openCreate(id)
  }

  const refreshMetrics = async () => {
    setRefreshingMetrics(true)

    try {
      const response = await fetch('/api/v1/analytics/refresh', {
        method: 'POST',
        headers: apiHeaders(),
        body: JSON.stringify({ account_id: account.id, include_instagram: true })
      })

      const payload = (await response.json().catch(() => null)) as
        | {
            data?: {
              refreshed?: number
              skipped?: number
              cooldown?: number
              accounts_synced?: number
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
      } else if (mediaSynced > 0 || refreshed > 0) {
        toast.success(
          t('Synced {media} Instagram posts and refreshed {refreshed} metrics.', {
            media: mediaSynced,
            refreshed
          })
        )
      } else if ((data?.cooldown ?? 0) > 0) {
        toast.info(t('Metrics were refreshed recently. Try again in a minute.'))
      } else {
        toast.info(t('Account insights synced from Instagram.'))
      }

      router.reload({
        only: ['account', 'accountStats', 'externalMedia', 'metrics', 'series', 'contents', 'publications']
      })
    } catch (error) {
      toast.error(error instanceof Error ? error.message : t('Metrics could not be refreshed.'))
    } finally {
      setRefreshingMetrics(false)
    }
  }

  const verifyConnection = async (id: number) => {
    setVerifying(true)
    try {
      const payload = await apiRequest('POST', `/api/v1/instagram-accounts/${id}/verify`, {})
      if (!payload.ok) {
        toast.error(apiReason(payload, t('The account could not be verified.')))

        return
      }

      const connectedNow = payload.data?.connected === true
      const lastError = typeof payload.data?.last_error === 'string' ? payload.data.last_error : null

      if (connectedNow) {
        toast.success(t('Connection verified.'))
      } else {
        toast.error(lastError ?? 'The Instagram connection needs to be reconnected.')
      }

      router.reload()
    } catch {
      toast.error('The account could not be verified. Check your connection and try again.')
    } finally {
      setVerifying(false)
    }
  }

  const toggleConnection = async (id: number) => {
    if (!account.connected) {
      const payload = await apiRequest('POST', '/api/v1/instagram-accounts', {})
      if (!payload.ok || !payload.data?.redirect_url) {
        toast.error(apiReason(payload, `The account could not be connected (HTTP ${payload.status}).`))

        return
      }
      window.location.assign(payload.data.redirect_url as string)

      return
    }

    const payload = await apiRequest('DELETE', `/api/v1/instagram-accounts/${id}?revoke=1`)
    if (!payload.ok) {
      toast.error(apiReason(payload, 'The account could not be disconnected.'))

      return
    }
    router.reload()
  }

  const deleteAccount = async (id: number) => {
    setDeleting(true)
    try {
      const payload = await apiRequest('DELETE', `/api/v1/instagram-accounts/${id}?purge=1`)
      if (!payload.ok) {
        toast.error(apiReason(payload, t('The account could not be deleted.')))

        return
      }

      toast.success(t('Account deleted.'))
      router.visit('/simedia/accounts')
    } catch {
      toast.error(t('The account could not be deleted. Check your connection and try again.'))
    } finally {
      setDeleting(false)
    }
  }

  const hasProfileStats =
    accountStats !== undefined &&
    (accountStats.followers_count !== null ||
      accountStats.media_count !== null ||
      accountStats.insights_summary !== null)

  const totalPublishedCount = publishedGridRows.length + filteredExternalMedia.length
  const showSimediaPublished = sourceFilter === 'all' || sourceFilter === 'simedia'
  const showExternalPublished = sourceFilter === 'all' || sourceFilter === 'instagram'
  const visiblePublishedTotal =
    (showSimediaPublished ? publishedGridRows.length : 0) +
    (showExternalPublished ? filteredExternalMedia.length : 0)

  return (
    <AppLayout>
      <div className='flex flex-col gap-6'>
        <div className='flex flex-col gap-4'>
          <div>
            <Button
              variant='ghost'
              size='sm'
              className='text-muted-foreground hover:text-foreground -ml-2 h-8 gap-1.5 px-2 text-xs'
              nativeButton={false}
              render={<Link href='/simedia/accounts' />}
            >
              <ArrowLeftIcon aria-hidden='true' className='size-3.5' />
              {t('Back to accounts')}
            </Button>
          </div>

          <div className='flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between'>
            <div className='flex min-w-0 items-center gap-3.5'>
              <AccountAvatar src={account.profilePictureUrl} className='size-12 shrink-0' />
              <div className='flex min-w-0 flex-col gap-1'>
                <div className='flex flex-wrap items-center gap-2'>
                  <h1 className='font-heading truncate text-2xl leading-tight font-semibold'>
                    @{account.handle}
                  </h1>
                  <Badge variant='outline' className='gap-1.5 font-normal'>
                    <span
                      aria-hidden='true'
                      className={cn(
                        'size-1.5 rounded-full',
                        account.connected ? 'bg-brand' : 'bg-destructive'
                      )}
                    />
                    {account.connected ? t('Connected') : t('Disconnected')}
                  </Badge>
                </div>

                <div className='text-muted-foreground flex flex-wrap items-center gap-x-3 gap-y-1 text-xs'>
                  <span className='inline-flex items-center gap-1'>
                    <MapPinIcon aria-hidden='true' className='size-3.5 shrink-0' />
                    {account.location || t('No location set')}
                  </span>
                  <span>·</span>
                  <span>{template.name}</span>
                  {accountStats?.insights_synced_at ? (
                    <>
                      <span>·</span>
                      <span>
                        {t('Synced {time}', { time: relativeTime(accountStats.insights_synced_at) })}
                      </span>
                    </>
                  ) : null}
                </div>
              </div>
            </div>

            <div className='flex flex-wrap items-center gap-2'>
              <Button
                type='button'
                variant='outline'
                size='sm'
                className='h-9 gap-1.5'
                onClick={() => setDetailOpen(true)}
              >
                <SlidersHorizontalIcon aria-hidden='true' className='size-4' />
                {t('Account details')}
              </Button>

              <Button
                type='button'
                variant='default'
                size='sm'
                className='h-9 gap-1.5'
                disabled={refreshingMetrics || !account.connected}
                onClick={() => void refreshMetrics()}
              >
                <ArrowsClockwiseIcon
                  aria-hidden='true'
                  className={cn('size-4', refreshingMetrics && 'animate-spin motion-reduce:animate-none')}
                />
                {refreshingMetrics ? t('Syncing Instagram…') : t('Sync Instagram insights')}
              </Button>
            </div>
          </div>
        </div>

        {hasProfileStats ? (
          <div className='grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6'>
            {[
              {
                label: t('Followers'),
                value: accountStats.followers_count !== null ? formatCount(accountStats.followers_count) : '—'
              },
              {
                label: t('Following'),
                value: accountStats.follows_count !== null ? formatCount(accountStats.follows_count) : '—'
              },
              {
                label: t('Instagram posts'),
                value: accountStats.media_count !== null ? formatCount(accountStats.media_count) : '—'
              },
              {
                label: t('30d Reach'),
                value:
                  typeof accountStats.insights_summary?.reach === 'number'
                    ? formatCount(accountStats.insights_summary.reach)
                    : '—'
              },
              {
                label: t('30d Views'),
                value:
                  typeof accountStats.insights_summary?.views === 'number'
                    ? formatCount(accountStats.insights_summary.views)
                    : '—'
              },
              {
                label: t('30d Interactions'),
                value:
                  typeof accountStats.insights_summary?.total_interactions === 'number'
                    ? formatCount(accountStats.insights_summary.total_interactions)
                    : '—'
              }
            ].map((item) => (
              <Card key={item.label} size='sm'>
                <CardHeader>
                  <CardDescription>{item.label}</CardDescription>
                  <p className='font-mono text-lg font-medium tabular-nums sm:text-xl'>{item.value}</p>
                </CardHeader>
              </Card>
            ))}
          </div>
        ) : null}

        <div className='flex flex-wrap items-center justify-between gap-2'>
          <div role='group' aria-label={t('Time range')} className='flex flex-wrap items-center gap-1.5'>
            {TIME_RANGES.map((range) => {
              const active = daysFilter === range.value

              return (
                <button
                  key={range.value}
                  type='button'
                  aria-pressed={active}
                  onClick={() => setDaysFilter(range.value)}
                  className={cn(
                    'cursor-pointer rounded-full px-3 py-1 text-xs font-medium transition-colors',
                    active
                      ? 'bg-primary text-primary-foreground'
                      : 'bg-muted text-muted-foreground hover:text-foreground'
                  )}
                >
                  {tText(range.label)}
                </button>
              )
            })}
          </div>

          <div className='text-muted-foreground flex flex-wrap items-center gap-3 text-xs tabular-nums'>
            <span>{t('{count} scheduled', { count: scheduledGridRows.length })}</span>
            <span>·</span>
            <span>{t('{count} drafts', { count: draftGridRows.length })}</span>
          </div>
        </div>

        <AnalyticsKpiRow summary={summary} />

        <AnalyticsChart points={points} rangeLabel={rangeLabel} />

        <Tabs
          value={contentTab}
          onValueChange={(value) => setContentTab(value as 'published' | 'scheduled' | 'drafts')}
          className='flex flex-col gap-4'
        >
          <div className='flex flex-wrap items-center justify-between gap-2'>
            <TabsList variant='line'>
              <TabsTrigger value='published' className='gap-1.5'>
                <ChartBarIcon aria-hidden='true' className='size-4' />
                {t('Published')}
                <span className='text-muted-foreground text-xs tabular-nums'>({totalPublishedCount})</span>
              </TabsTrigger>
              <TabsTrigger value='scheduled' className='gap-1.5'>
                <CalendarDotsIcon aria-hidden='true' className='size-4' />
                {t('Scheduled')}
                <span className='text-muted-foreground text-xs tabular-nums'>({scheduledGridRows.length})</span>
              </TabsTrigger>
              <TabsTrigger value='drafts' className='gap-1.5'>
                <FileTextIcon aria-hidden='true' className='size-4' />
                {t('Drafts')}
                <span className='text-muted-foreground text-xs tabular-nums'>({draftGridRows.length})</span>
              </TabsTrigger>
            </TabsList>

            {contentTab === 'published' && (publishedGridRows.length > 0 || filteredExternalMedia.length > 0) ? (
              <div role='group' aria-label={t('Post source')} className='flex items-center gap-1'>
                {(
                  [
                    { value: 'all', label: t('All sources') },
                    { value: 'instagram', label: t('From Instagram ({count})', { count: filteredExternalMedia.length }) },
                    { value: 'simedia', label: t('From Simedia ({count})', { count: publishedGridRows.length }) }
                  ] as const
                ).map((option) => (
                  <button
                    key={option.value}
                    type='button'
                    aria-pressed={sourceFilter === option.value}
                    onClick={() => setSourceFilter(option.value)}
                    className={cn(
                      'cursor-pointer rounded-full px-2.5 py-1 text-xs font-medium transition-colors',
                      sourceFilter === option.value
                        ? 'bg-foreground text-background'
                        : 'bg-muted text-muted-foreground hover:text-foreground'
                    )}
                  >
                    {option.label}
                  </button>
                ))}
              </div>
            ) : null}
          </div>

          <TabsContent value='published' className='flex flex-col gap-6'>
            {visiblePublishedTotal === 0 ? (
              <div className='border-border rounded-lg border border-dashed'>
                <SimediaEmptyState
                  icon={<InstagramLogoIcon aria-hidden='true' className='size-5' />}
                  title={t('No posts in this period')}
                  description={t('Sync directly from Instagram to pull organic posts & insights, or pick a longer time range.')}
                  action={
                    account.connected ? (
                      <Button
                        type='button'
                        variant='outline'
                        size='sm'
                        disabled={refreshingMetrics}
                        onClick={() => void refreshMetrics()}
                      >
                        <ArrowsClockwiseIcon
                          aria-hidden='true'
                          className={cn('size-4', refreshingMetrics && 'animate-spin motion-reduce:animate-none')}
                        />
                        {refreshingMetrics ? t('Syncing Instagram…') : t('Sync Instagram insights')}
                      </Button>
                    ) : undefined
                  }
                />
              </div>
            ) : (
              <>
                {showSimediaPublished && publishedGridRows.length > 0 ? (
                  <ContentGrid
                    rows={publishedGridRows}
                    visibleCount={publishedGridRows.length}
                    heading={t('Published via Simedia')}
                    onOpen={setSelectedContentId}
                  />
                ) : null}

                {showExternalPublished && filteredExternalMedia.length > 0 ? (
                  <ExternalMediaGrid
                    items={filteredExternalMedia}
                    handleByAccountId={handleByAccountId}
                    heading={t('Synced from Instagram')}
                  />
                ) : null}
              </>
            )}
          </TabsContent>

          <TabsContent value='scheduled'>
            {scheduledGridRows.length === 0 ? (
              <div className='border-border rounded-lg border border-dashed'>
                <SimediaEmptyState
                  icon={<CalendarDotsIcon aria-hidden='true' className='size-5' />}
                  title={t('No scheduled posts')}
                  description={t('Upcoming posts queued for this account will appear here.')}
                />
              </div>
            ) : (
              <ContentGrid
                rows={scheduledGridRows}
                visibleCount={scheduledGridRows.length}
                heading={t('Scheduled')}
                onOpen={setSelectedContentId}
              />
            )}
          </TabsContent>

          <TabsContent value='drafts'>
            {draftGridRows.length === 0 ? (
              <div className='border-border rounded-lg border border-dashed'>
                <SimediaEmptyState
                  icon={<FileTextIcon aria-hidden='true' className='size-5' />}
                  title={t('No drafts yet')}
                  description={t('Drafts assigned to this account appear here until scheduled or published.')}
                />
              </div>
            ) : (
              <ContentGrid
                rows={draftGridRows}
                visibleCount={draftGridRows.length}
                heading={t('Drafts')}
                onOpen={setSelectedContentId}
                onEdit={editDraft}
                canEdit={canEditDraft}
              />
            )}
          </TabsContent>
        </Tabs>

        <ContentDetailDialog
          content={selected?.content ?? null}
          publication={selected?.publication ?? null}
          account={instagramAccount}
          stats={selectedMetrics}
          onOpenChange={(open) => !open && setSelectedContentId(null)}
        />

        <AccountDetailDialog
          account={detailOpen ? account : null}
          templates={customTemplates}
          verifying={verifying}
          deleting={deleting}
          onOpenChange={(open) => !open && setDetailOpen(false)}
          onToggleConnection={toggleConnection}
          onVerifyConnection={verifyConnection}
          onDeleteAccount={deleteAccount}
          onChangeTemplate={() => {
            setDetailOpen(false)
            setEditingTemplate(true)
          }}
        />

        {editingTemplate ? (
          <AccountSetupWizard
            key={`${account.id}-template`}
            account={account}
            provinces={provinces}
            templates={customTemplates}
            initialStep={1}
            onCancel={() => setEditingTemplate(false)}
            onSave={async (setup) => {
              const payload = await apiRequest(
                'PATCH',
                `/api/v1/instagram-accounts/${account.id}/setup`,
                setup
              )

              if (!payload.ok) {
                toast.error(apiReason(payload, 'The setup could not be saved.'))

                return
              }

              setEditingTemplate(false)
              router.reload()
            }}
          />
        ) : null}
      </div>
    </AppLayout>
  )
}

export default AccountDetail
