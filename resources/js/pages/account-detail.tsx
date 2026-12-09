import { useMemo, useState } from 'react'

import {
  ArrowLeftIcon,
  ArrowsClockwiseIcon,
  CalendarDotsIcon,
  ChartBarIcon,
  FileTextIcon,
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
import ContentDetailDialog from '@/components/simedia/content/ContentDetailDialog'
import { TIME_RANGES } from '@/components/simedia/content/ContentFilters'
import ContentGrid from '@/components/simedia/content/ContentGrid'
import { useCreate } from '@/components/simedia/create/CreateProvider'
import { SimediaEmptyState } from '@/components/simedia/SimediaUi'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs'
import { TEMPLATES } from '@/configs/templates'
import { useDayRollover } from '@/hooks/use-day-rollover'
import { usePublicationWatch } from '@/hooks/use-publication-watch'
import AppLayout from '@/layouts/AppLayout'
import { templateFor, type AccountRow } from '@/lib/accounts'
import { analyticsSummary, seriesForDays } from '@/lib/analytics'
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
  Content,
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
  provinces: Province[]
  customTemplates: NarviaTemplate[]
  contents: Content[]
  publications: Publication[]
  metrics: PostMetric[]
  series: MetricPoint[]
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
    provinces,
    customTemplates,
    contents,
    publications,
    metrics,
    series,
    lastDay
  } = usePage<AccountDetailPageProps>().props

  useDayRollover(lastDay)
  usePublicationWatch(publications, ['contents', 'publications', 'metrics', 'series'])

  const [daysFilter, setDaysFilter] = useState<string>('all')
  const [contentTab, setContentTab] = useState<'published' | 'scheduled' | 'drafts'>('published')
  const [selectedContentId, setSelectedContentId] = useState<number | null>(null)
  const [detailOpen, setDetailOpen] = useState(false)
  const [editingTemplate, setEditingTemplate] = useState(false)
  const [refreshingMetrics, setRefreshingMetrics] = useState(false)
  const [verifying, setVerifying] = useState(false)
  const [deleting, setDeleting] = useState(false)

  const accountList = useMemo(() => [instagramAccount], [instagramAccount])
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

  const scheduledRows = useMemo(
    () =>
      grid.published.filter(
        (row) => row.publication.state === 'PENDING' || row.publication.state === 'SUBMITTING'
      ),
    [grid.published]
  )

  const summary = analyticsSummary(
    publishedRows.map((row) => metricsById.get(row.content.id) ?? { likes: 0, comments: 0, views: 0 })
  )

  const points = seriesForDays(series, chartDays)
  const rangeLabel = `the last ${chartDays} days`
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
        body: JSON.stringify({ account_id: account.id })
      })

      const payload = (await response.json().catch(() => null)) as
        | { data?: { refreshed?: number; skipped?: number; cooldown?: number; warnings?: string[] }; message?: string }
        | null

      if (!response.ok) {
        throw new Error(payload?.message ?? `Metrics could not be refreshed (HTTP ${response.status}).`)
      }

      const data = payload?.data
      const warnings = data?.warnings ?? []

      if (warnings.length > 0) {
        toast.warning(warnings[0])
      } else if ((data?.refreshed ?? 0) === 0) {
        if ((data?.cooldown ?? 0) > 0) {
          toast.info(t('Metrics were refreshed recently. Try again in a minute.'))
        } else {
          toast.info(t('No provider metrics to refresh yet.'))
        }
      } else {
        toast.success(`Refreshed metrics for ${data?.refreshed} post${data?.refreshed === 1 ? '' : 's'}.`)
      }

      router.reload({ only: ['metrics', 'series', 'contents', 'publications'] })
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
            </div>
          </div>
        </div>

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
          <TabsList variant='line'>
            <TabsTrigger value='published' className='gap-1.5'>
              <ChartBarIcon aria-hidden='true' className='size-4' />
              {t('Published')}
              <span className='text-muted-foreground text-xs tabular-nums'>({publishedGridRows.length})</span>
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

          <TabsContent value='published'>
            {publishedGridRows.length === 0 ? (
              <div className='border-border rounded-lg border border-dashed'>
                <SimediaEmptyState
                  icon={<ChartBarIcon aria-hidden='true' className='size-5' />}
                  title={t('No posts in this period')}
                  description={t('Nothing was published for this account in this range. Pick a longer period or publish a draft.')}
                />
              </div>
            ) : (
              <ContentGrid
                rows={publishedGridRows}
                visibleCount={publishedGridRows.length}
                heading={t('Published posts')}
                onOpen={setSelectedContentId}
              />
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
