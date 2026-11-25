import { useEffect, useMemo, useRef, useState } from 'react'

import { router } from '@inertiajs/react'
import {
  ArrowsClockwiseIcon,
  CheckIcon,
  ImageSquareIcon,
  MapPinIcon,
  SquaresFourIcon
} from '@phosphor-icons/react'
import { toast } from 'sonner'

import { useLocale } from '@/components/LocaleProvider'
import { AccountAvatar } from '@/components/simedia/accounts/AccountAvatar'
import { BatchProgressView, batchStatusLabel } from '@/components/simedia/batch/BatchProgressView'
import { BatchReferenceGrid } from '@/components/simedia/batch/BatchReferenceGrid'
import { BatchRunSummary } from '@/components/simedia/batch/BatchRunSummary'
import { BatchStepCard } from '@/components/simedia/batch/BatchStepCard'
import { ImageStylePopover } from '@/components/simedia/create/ImageStylePicker'
import { SimediaEmptyState, SimediaPageHeader } from '@/components/simedia/SimediaUi'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { DEFAULT_FRAMING } from '@/lib/wizard'
import { normalizeTextStyle } from '@/lib/text-style'
import { refreshReferenceFeed, SIMEDIA_REFERENCES_REFRESHED_EVENT } from '@/lib/reference-refresh'
import { relativeTime } from '@/lib/relative-time'
import { snapshotSlide } from '@/lib/slide-snapshot'
import AppLayout from '@/layouts/AppLayout'
import { apiHeaders, uploadMediaBlob } from '@/lib/http'
import { cn } from '@/lib/utils'
import type { Content, NarviaTemplate } from '@/types/narvia-types'
import type { BatchAccount, BatchReference, BatchReferenceType, BatchRun } from '@/components/simedia/batch/types'

const api = async <T,>(method: string, url: string, body?: unknown): Promise<T> => {
  const response = await fetch(url, {
    method,
    headers: apiHeaders(),
    body: body === undefined ? undefined : JSON.stringify(body)
  })

  const payload = (await response.json().catch(() => null)) as { data?: T; message?: string } | null

  if (!response.ok) {
    throw new Error(payload?.message ?? 'The batch could not be created.')
  }

  return payload?.data as T
}

const uploadRendered = (blob: Blob, name: string): Promise<string> =>
  uploadMediaBlob(blob, name, 'A rendered slide could not be uploaded.')

const proxied = async (url: string | null): Promise<string | null> => {
  if (url === null || !url.startsWith('https://') || url.startsWith(window.location.origin)) {
    return url
  }

  const response = await fetch('/api/v1/media/proxy', {
    method: 'POST',
    headers: apiHeaders(),
    body: JSON.stringify({ url })
  })

  if (!response.ok) {
    throw new Error('A reference image could not be read.')
  }

  return ((await response.json()) as { data: { url: string } }).data.url
}

const renderBatchContent = async (content: Content, handle: string, templates: NarviaTemplate[]): Promise<string[]> => {
  const version = content.versions?.find((entry) => entry.id === content.selected_version_id) ?? content.versions?.[0]
  const target = content.targets?.[0]
  const isCarousel = content.content_type === 'Carousel'
  const total = isCarousel ? Math.max(1, version?.slide_bodies?.length ?? 1) : 1
  const urls: string[] = []

  for (let index = 0; index < total; index += 1) {
    const cover = index === 0
    const closing = isCarousel && index === total - 1
    const role = closing ? 'cta' : cover ? (isCarousel ? 'cover' : 'single') : 'content'
    const source = version?.slide_media_urls?.[index] ?? content.media_url
    const blob = await snapshotSlide({
      aspect: content.aspect,
      templateId: target?.template_id ?? null,
      slideIndex: index,
      slideCount: total,
      showSource: version?.slide_show_source?.[index] ?? version?.show_source ?? false,
      newsSource: version?.slide_sources?.[index] || content.news_source,
      imageUrl: await proxied(source),
      framing: DEFAULT_FRAMING,
      category: version?.cover_category ?? 'NEWS',
      headline: cover || closing ? (version?.headline ?? content.title) : (version?.slide_headlines?.[index] ?? ''),
      body: cover ? (version?.supporting_text ?? '') : (version?.slide_bodies?.[index] ?? ''),
      handle,
      textStyle: normalizeTextStyle(content.text_style),
      role,
      customConfig: (templates.find((entry) => entry.id === target?.template_id) ?? null)?.customConfig ?? null
    })
    urls.push(await uploadRendered(blob, `batch-${content.id}-${index + 1}.png`))
  }

  return urls
}

const BatchPage = ({
  accounts,
  news,
  posts,
  batches,
  customTemplates
}: {
  accounts: BatchAccount[]
  news: BatchReference[]
  posts: BatchReference[]
  batches: BatchRun[]
  customTemplates: NarviaTemplate[]
}) => {
  const { t, tText } = useLocale()
  const [referenceType, setReferenceType] = useState<BatchReferenceType>('national')
  const [selected, setSelected] = useState<number[]>([])
  const [nationalReference, setNationalReference] = useState<BatchReference | null>(null)
  const [assignments, setAssignments] = useState<Record<number, BatchReference>>({})
  const [activeAccountId, setActiveAccountId] = useState<number | null>(null)
  const [format, setFormat] = useState<'Single Image' | 'Carousel'>('Single Image')
  const [slideCount, setSlideCount] = useState(3)
  const [imageStyle, setImageStyle] = useState('photo')
  const [busy, setBusy] = useState(false)
  const [active, setActive] = useState<BatchRun | null>(null)
  const [history, setHistory] = useState(batches)
  const [rendering, setRendering] = useState(false)
  const [refreshing, setRefreshing] = useState(false)
  const renderKey = useRef<number | null>(null)

  const selectedAccounts = accounts.filter((account) => selected.includes(account.id))
  const activeAccount = accounts.find((account) => account.id === activeAccountId) ?? null

  useEffect(() => {
    setAssignments({})
    setNationalReference(null)
    setActiveAccountId(selected[0] ?? null)
  }, [referenceType])

  useEffect(() => {
    const onExternalRefresh = (event: Event) => {
      const detail = (event as CustomEvent<{ origin?: string }>).detail

      if (detail?.origin === 'batch') {
        return
      }

      router.reload({ only: ['news', 'posts'] })
    }

    window.addEventListener(SIMEDIA_REFERENCES_REFRESHED_EVENT, onExternalRefresh)

    return () => window.removeEventListener(SIMEDIA_REFERENCES_REFRESHED_EVENT, onExternalRefresh)
  }, [])

  useEffect(() => {
    if (!active || !['queued', 'running'].includes(active.status)) {
      return
    }

    const timer = window.setInterval(() => {
      void api<BatchRun>('GET', `/api/v1/batches/${active.id}`).then(setActive)
    }, 1800)

    return () => window.clearInterval(timer)
  }, [active])

  useEffect(() => {
    if (!active || !['completed', 'partial'].includes(active.status) || renderKey.current === active.id) {
      return
    }

    const pending = (active.items ?? []).filter((item) => {
      if (item.content === null) return false
      const rendered = item.content.targets?.[0]?.rendered_media_urls ?? []
      return rendered.length === 0 || !item.content.draft_ready
    })

    if (pending.length === 0) {
      return
    }

    renderKey.current = active.id
    setRendering(true)

    void (async () => {
      let failed = 0

      for (const item of pending) {
        const content = item.content

        if (content === null) continue

        try {
          const existing = content.targets?.[0]?.rendered_media_urls ?? []
          const account = accounts.find((entry) => String(entry.id) === String(content.targets?.[0]?.account_id))
          const urls = existing.length > 0
            ? existing
            : await renderBatchContent(content, account?.handle ?? item.account.handle ?? '@account', customTemplates)
          await api('PATCH', `/api/v1/contents/${content.id}/rendered-media`, { rendered_media_urls: urls })
        } catch {
          failed += 1
        }
      }

      setRendering(false)

      if (failed > 0) {
        toast.warning(`${failed} draft${failed === 1 ? '' : 's'} still need a rendered slide. Open Content and save them again.`)
      } else {
        toast.success(t('Batch previews are ready to schedule.'))
      }
    })()
  }, [accounts, active, customTemplates])

  const selectAll = () => {
    const next = selected.length === accounts.length ? [] : accounts.map((account) => account.id)
    setSelected(next)

    if (next.length === 0) {
      setAssignments({})
      setActiveAccountId(null)
      return
    }

    setActiveAccountId((current) => current !== null && next.includes(current) ? current : next[0])
  }

  const toggleAccount = (id: number) => {
    const isSelected = selected.includes(id)
    const next = isSelected ? selected.filter((entry) => entry !== id) : [...selected, id]
    setSelected(next)

    if (isSelected) {
      setAssignments((current) => {
        const copy = { ...current }
        delete copy[id]

        return copy
      })
      setActiveAccountId((current) => current === id ? (next[0] ?? null) : current)
    } else {
      setActiveAccountId(id)
    }
  }

  const assignReference = (item: BatchReference) => {
    if (referenceType === 'national') {
      setNationalReference(item)
      return
    }

    if (activeAccountId === null) {
      return
    }

    const nextAssignments = { ...assignments, [activeAccountId]: item }
    setAssignments(nextAssignments)
    const next = selected.find((id) => id !== activeAccountId && nextAssignments[id] === undefined)
    setActiveAccountId(next ?? activeAccountId)
  }

  const referenceItems = useMemo(() => {
    if (referenceType === 'national') {
      return news.filter((item) => item.scope === 'national')
    }

    if (referenceType === 'instagram') {
      return posts.filter((item) => item.location === activeAccount?.location)
    }

    if (activeAccount?.location === null || activeAccount?.location === undefined) {
      return []
    }

    return news.filter((item) => item.scope === 'local' && item.location_id === activeAccount.location_id)
  }, [referenceType, news, posts, activeAccount])

  const currentReference = referenceType === 'national' ? nationalReference : activeAccountId ? assignments[activeAccountId] : null
  const allAssigned = selected.length > 0
    && (referenceType === 'national' ? nationalReference !== null : selected.every((id) => assignments[id] !== undefined))

  const refreshReferences = async () => {
    setRefreshing(true)

    try {
      if (referenceType === 'instagram') {
        const location = activeAccount?.location ?? accounts.find((entry) => selected.includes(entry.id))?.location ?? null

        if (location === null) {
          throw new Error(t('Select an account with a province before refreshing Instagram references.'))
        }

        const result = await refreshReferenceFeed({
          kind: 'instagram',
          endpoint: '/api/v1/instagram-posts/refresh',
          origin: 'batch',
          location,
          t
        })

        if (result.warning) {
          toast.info(result.warning)
        }
      } else {
        if (referenceType === 'local' && !activeAccount?.location) {
          throw new Error(t('Select an account with a province before refreshing local references.'))
        }

        const result = await refreshReferenceFeed({
          kind: 'news',
          endpoint: '/api/v1/news/refresh',
          origin: 'batch',
          scope: referenceType,
          location: activeAccount?.location ?? null,
          t
        })

        if (result.warning) {
          toast.info(result.warning)
        }
      }

      setAssignments({})
      setNationalReference(null)
      setActiveAccountId(selected[0] ?? null)
      router.reload({ only: ['news', 'posts'] })
      toast.success(t('References refreshed.'))
    } catch (error) {
      toast.error(error instanceof Error ? error.message : t('The references could not be refreshed.'))
    } finally {
      setRefreshing(false)
    }
  }

  const start = async () => {
    if (!allAssigned) {
      toast.error(referenceType === 'national' ? t('Choose a national reference first.') : t('Assign a reference to every selected account.'))
      return
    }

    setBusy(true)

    try {
      const assignmentPayload = selected.map((accountId) => {
        const chosen = referenceType === 'national' ? nationalReference : assignments[accountId]

        return {
          account_id: accountId,
          reference_id: Number(chosen?.id) || null,
          reference_label: chosen?.title ?? '',
          reference_source: chosen?.source ?? null,
          reference_url: chosen?.url ?? null,
          reference_image: chosen?.image_url ?? null,
          reference_summary: chosen?.summary ?? null
        }
      })
      const batch = await api<BatchRun>('POST', '/api/v1/batches', {
        reference_type: referenceType,
        format,
        slide_count: format === 'Carousel' ? slideCount : null,
        image_style: format === 'Carousel' ? imageStyle : null,
        assignments: assignmentPayload
      })
      setActive(batch)
      setHistory((current) => [batch, ...current])
    } catch (error) {
      toast.error(error instanceof Error ? error.message : t('The batch could not be created.'))
    } finally {
      setBusy(false)
    }
  }

  const openBatch = async (id: number) => {
    try {
      setActive(await api<BatchRun>('GET', `/api/v1/batches/${id}`))
    } catch {
      toast.error(t('The batch could not be loaded.'))
    }
  }

  const retry = async () => {
    if (active === null) return

    try {
      const batch = await api<BatchRun>('POST', `/api/v1/batches/${active.id}/retry`)
      renderKey.current = null
      setActive(batch)
      setHistory((current) => current.map((entry) => entry.id === batch.id ? batch : entry))
    } catch (error) {
      toast.error(error instanceof Error ? error.message : t('The batch could not be retried.'))
    }
  }

  const reset = () => {
    setActive(null)
    setSelected([])
    setAssignments({})
    setNationalReference(null)
    setActiveAccountId(null)
    renderKey.current = null
    setRendering(false)
  }

  return (
    <AppLayout>
      <div className='flex flex-col gap-6'>
        <SimediaPageHeader
          title={t('Batch')}
          description={t('Choose accounts, assign one reference per account, then generate drafts for review.')}
          actions={active ? <Button variant='outline' onClick={reset}>New batch</Button> : undefined}
        />

        {!active ? (
          <div className='grid items-start gap-6 pb-44 lg:grid-cols-[minmax(0,1fr)_320px] lg:pb-0'>
            <div className='flex min-w-0 flex-col gap-4'>
              <BatchStepCard
                step={1}
                title={t('Choose accounts')}
                description={t('Every selected account receives one draft.')}
                complete={selected.length > 0}
                action={accounts.length > 0 ? <Button type='button' size='sm' variant='outline' onClick={selectAll}>{selected.length === accounts.length ? t('Clear') : t('Select all')}</Button> : undefined}
              >
                {accounts.length === 0 ? (
                  <SimediaEmptyState
                    title={t('No connected accounts')}
                    description={t('Connect an Instagram account before creating a batch.')}
                    action={<Button type='button' variant='outline' onClick={() => router.visit('/simedia/accounts')}>Open Accounts</Button>}
                  />
                ) : (
                  <div className='grid gap-2.5 sm:grid-cols-2'>
                    {accounts.map((account) => {
                      const checked = selected.includes(account.id)

                      return (
                        <button
                          key={account.id}
                          type='button'
                          aria-pressed={checked}
                          onClick={() => toggleAccount(account.id)}
                          className={cn(
                            'border-border bg-background flex min-w-0 items-center gap-3 rounded-xl border p-3 text-left transition-colors',
                            checked ? 'border-primary bg-primary/5' : 'hover:border-foreground/30'
                          )}
                        >
                          <span className={cn('flex size-5 shrink-0 items-center justify-center rounded-full border', checked ? 'border-primary bg-primary text-primary-foreground' : 'border-border')}>
                            {checked ? <CheckIcon aria-hidden='true' className='size-3' weight='bold' /> : null}
                          </span>
                          <AccountAvatar src={account.profile_picture_url} className='size-9' />
                          <span className='flex min-w-0 flex-1 flex-col gap-0.5'>
                            <span className='truncate text-sm font-medium'>{account.handle}</span>
                            <span className='text-muted-foreground inline-flex items-center gap-1 truncate text-xs'>
                              <MapPinIcon aria-hidden='true' className='size-3' />
                              {account.location ?? 'No location'}
                            </span>
                          </span>
                        </button>
                      )
                    })}
                  </div>
                )}
              </BatchStepCard>

              <BatchStepCard
                step={2}
                title={t('Choose reference')}
                description={t('National uses one story. Local and Instagram assign a reference to each account.')}
                complete={allAssigned}
                action={(
                  <Button type='button' variant='outline' size='sm' className='shrink-0' disabled={refreshing} onClick={() => void refreshReferences()}>
                    <ArrowsClockwiseIcon aria-hidden='true' className={cn('size-4', refreshing && 'animate-spin motion-reduce:animate-none')} />
                    {refreshing ? t('Refreshing…') : t('Refresh')}
                  </Button>
                )}
              >
                <BatchReferenceGrid
                  accounts={accounts}
                  selectedIds={selected}
                  activeAccountId={activeAccountId}
                  referenceType={referenceType}
                  items={referenceItems}
                  activeId={currentReference?.id ?? null}
                  assignments={assignments}
                  refreshing={refreshing}
                  onTypeChange={setReferenceType}
                  onActiveAccount={setActiveAccountId}
                  onSelect={assignReference}
                />
              </BatchStepCard>

              <BatchStepCard
                step={3}
                title={t('Output format')}
                description={t('Choose the shape of every draft in this batch.')}
                complete={allAssigned}
              >
                <div className='grid gap-2.5 sm:grid-cols-2'>
                  {[
                    { value: 'Single Image' as const, label: t('Single Image'), description: t('One strong cover per account.'), icon: ImageSquareIcon },
                    { value: 'Carousel' as const, label: t('Carousel'), description: t('A cover, body slides, and a closing slide.'), icon: SquaresFourIcon }
                  ].map(({ value, label, description, icon: Icon }) => (
                    <button
                      key={value}
                      type='button'
                      aria-pressed={format === value}
                      onClick={() => setFormat(value)}
                      className={cn(
                        'border-border flex items-start gap-3 rounded-xl border p-3 text-left transition-colors',
                        format === value ? 'border-primary bg-primary/5' : 'hover:border-foreground/30'
                      )}
                    >
                      <span className={cn('flex size-9 shrink-0 items-center justify-center rounded-lg', format === value ? 'bg-primary text-primary-foreground' : 'bg-muted text-muted-foreground')}>
                        <Icon aria-hidden='true' className='size-4' />
                      </span>
                      <span className='flex min-w-0 flex-col gap-0.5'>
                        <span className='text-sm font-medium'>{label}</span>
                        <span className='text-muted-foreground text-xs leading-5'>{description}</span>
                      </span>
                    </button>
                  ))}
                </div>

                {format === 'Carousel' ? (
                  <div className='flex flex-wrap items-center justify-between gap-3'>
                    <div className='flex flex-wrap items-center gap-2'>
                      <span className='text-muted-foreground text-xs font-medium'>{t('Slides')}</span>
                      {[2, 3, 4, 5].map((count) => (
                        <button
                          key={count}
                          type='button'
                          aria-pressed={slideCount === count}
                          onClick={() => setSlideCount(count)}
                          className={cn(
                            'size-8 rounded-full text-xs font-medium transition-colors',
                            slideCount === count ? 'bg-primary text-primary-foreground' : 'bg-muted text-muted-foreground hover:text-foreground'
                          )}
                        >
                          {count}
                        </button>
                      ))}
                    </div>

                    <div className='flex items-center gap-2'>
                      <span className='text-muted-foreground text-xs font-medium'>AI image style</span>
                      <ImageStylePopover value={imageStyle} onChange={setImageStyle} align='end' />
                    </div>
                  </div>
                ) : null}
              </BatchStepCard>
            </div>

            <BatchRunSummary
              selectedAccounts={selectedAccounts}
              assignments={assignments}
              nationalReference={nationalReference}
              referenceType={referenceType}
              format={format}
              slideCount={slideCount}
              busy={busy}
              onStart={() => void start()}
            />
          </div>
        ) : (
          <BatchProgressView
            batch={active}
            accounts={accounts}
            rendering={rendering}
            onRetry={() => void retry()}
            onReset={reset}
          />
        )}

        {history.length > 0 ? (
          <section className='flex flex-col gap-3'>
            <h2 className='font-heading text-lg font-medium'>{t('Recent batches')}</h2>
            <div className='grid gap-3 sm:grid-cols-2'>
              {history.map((batch) => {
                const percentage = batch.total === 0 ? 0 : Math.round(((batch.completed + batch.failed) / batch.total) * 100)
                const formatMeta = batch.format === 'Carousel'
                  ? `${t('Carousel')}${batch.slide_count ? ` · ${t('{count} slides', { count: batch.slide_count })}` : ''}`
                  : batch.format ?? null

                return (
                  <button
                    key={batch.id}
                    type='button'
                    onClick={() => void openBatch(batch.id)}
                    className='border-border bg-card hover:border-foreground/30 focus-visible:ring-ring flex min-w-0 flex-col gap-3 overflow-hidden rounded-xl border p-4 text-left transition-colors focus-visible:ring-2 focus-visible:outline-none'
                  >
                    <div className='flex items-start justify-between gap-2'>
                      <div className='flex min-w-0 flex-col gap-0.5'>
                        <span className='truncate text-sm font-medium'>{batch.title}</span>
                        <span className='text-muted-foreground text-xs'>
                          {batch.created_at === null ? 'Unknown time' : relativeTime(batch.created_at)}
                          {formatMeta !== null ? ` · ${formatMeta}` : ''}
                        </span>
                      </div>
                      <Badge variant={batch.status === 'failed' ? 'destructive' : 'outline'}>{tText(batchStatusLabel(batch.status))}</Badge>
                    </div>
                    <div className='flex items-center gap-3'>
                      <div className='bg-muted h-1.5 flex-1 overflow-hidden rounded-full'>
                        <div className='bg-primary h-full rounded-full' style={{ width: `${percentage}%` }} />
                      </div>
                      <span className='text-muted-foreground shrink-0 text-xs tabular-nums'>{batch.completed}/{batch.total}</span>
                    </div>
                  </button>
                )
              })}
            </div>
          </section>
        ) : null}
      </div>
    </AppLayout>
  )
}

export default BatchPage
