import { useEffect, useMemo, useRef, useState } from 'react'

import { router } from '@inertiajs/react'
import {
  ArrowSquareOutIcon,
  ArrowsClockwiseIcon,
  CheckIcon,
  GlobeHemisphereWestIcon,
  InstagramLogoIcon,
  NewspaperClippingIcon,
  PlusIcon,
  SpinnerGapIcon
} from '@phosphor-icons/react'
import { toast } from 'sonner'

import ContentPreview from '@/components/simedia/content/ContentPreview'
import { ContentStatusIcon } from '@/components/simedia/content/ContentStatusIcon'
import { SimediaPageHeader } from '@/components/simedia/SimediaUi'
import { Button } from '@/components/ui/button'
import { ScrollArea } from '@/components/ui/scroll-area'
import { Skeleton } from '@/components/ui/skeleton'
import { DEFAULT_FRAMING } from '@/lib/wizard'
import { normalizeTextStyle } from '@/lib/text-style'
import { snapshotSlide } from '@/lib/slide-snapshot'
import AppLayout from '@/layouts/AppLayout'
import { relativeTime } from '@/lib/relative-time'
import { cn } from '@/lib/utils'
import type { Content, NarviaTemplate } from '@/types/narvia-types'

type Account = {
  id: number
  handle: string
  location: string | null
  location_id: string | null
  template_id: string | null
  profile_picture_url: string | null
}

type Reference = {
  id: number | string
  title: string
  source: string
  url: string
  image_url: string | null
  scope: 'national' | 'local' | 'instagram'
  summary?: string | null
  published_at?: string | null
  location_id?: string | null
  location?: string | null
}

type BatchItem = {
  id: number
  status: string
  error: string | null
  account: { id: number | null; handle: string | null }
  content: Content | null
}

type Batch = {
  id: number
  title: string
  status: string
  total: number
  completed: number
  failed: number
  slide_count: number | null
  created_at: string | null
  items?: BatchItem[]
}

const api = async <T,>(method: string, url: string, body?: unknown): Promise<T> => {
  const response = await fetch(url, {
    method,
    headers: {
      Accept: 'application/json',
      'Content-Type': 'application/json',
      'X-Requested-With': 'XMLHttpRequest',
      'X-XSRF-TOKEN': decodeURIComponent(document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/)?.[1] ?? '')
    },
    body: body === undefined ? undefined : JSON.stringify(body)
  })

  const payload = (await response.json().catch(() => null)) as { data?: T; message?: string } | null

  if (!response.ok) {
    throw new Error(payload?.message ?? 'The batch could not be created.')
  }

  return payload?.data as T
}

const csrf = (): string =>
  decodeURIComponent(document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/)?.[1] ?? '')

const uploadRendered = async (blob: Blob, name: string): Promise<string> => {
  const body = new FormData()
  body.append('file', blob, name)
  const response = await fetch('/api/v1/media', {
    method: 'POST',
    headers: {
      Accept: 'application/json',
      'X-Requested-With': 'XMLHttpRequest',
      'X-XSRF-TOKEN': csrf()
    },
    body
  })

  if (!response.ok) {
    throw new Error('A rendered slide could not be uploaded.')
  }

  return ((await response.json()) as { data: { url: string } }).data.url
}

const proxied = async (url: string | null): Promise<string | null> => {
  if (url === null || !url.startsWith('https://') || url.startsWith(window.location.origin)) {
    return url
  }

  const response = await fetch('/api/v1/media/proxy', {
    method: 'POST',
    headers: {
      Accept: 'application/json',
      'Content-Type': 'application/json',
      'X-Requested-With': 'XMLHttpRequest',
      'X-XSRF-TOKEN': csrf()
    },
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

const statusTone = (status: string): string =>
  status === 'completed'
    ? 'Published'
    : status === 'partial'
      ? 'Unknown'
      : status === 'failed'
        ? 'Failed'
        : status === 'running'
          ? 'Sending'
          : 'Pending'

const Section = ({
  title,
  description,
  action,
  children
}: {
  title: string
  description: string
  action?: React.ReactNode
  children: React.ReactNode
}) => (
  <section className='border-border border-b px-5 py-5'>
    <div className='mb-4 flex items-start justify-between gap-3'>
      <div className='flex min-w-0 flex-col gap-1'>
        <h2 className='text-sm font-medium'>{title}</h2>
        <p className='text-muted-foreground text-xs leading-5'>{description}</p>
      </div>
      {action}
    </div>
    {children}
  </section>
)

const InstagramReferenceCard = ({
  item,
  active,
  onSelect
}: {
  item: Reference
  active: boolean
  onSelect: () => void
}) => {
  const [expanded, setExpanded] = useState(false)
  const long = item.title.length > 180

  return (
    <div
      className={cn(
        'relative flex min-w-0 items-start gap-3 rounded-lg border p-2 pr-9 transition-colors',
        active ? 'border-foreground bg-muted' : 'border-border hover:border-foreground/40'
      )}
    >
      <button type='button' aria-label={`Use reference ${item.title.slice(0, 60)}`} onClick={onSelect} className='absolute inset-0 z-0 rounded-lg' />
      {item.image_url ? (
        <img src={item.image_url} alt='' className='pointer-events-none relative z-10 size-12 shrink-0 rounded object-cover' loading='lazy' />
      ) : (
        <span className='bg-muted relative z-10 size-12 shrink-0 rounded' />
      )}
      <span className='pointer-events-none relative z-10 min-w-0 flex-1'>
        <span className={cn('block text-sm leading-5 font-medium', !expanded && 'line-clamp-3')}>{item.title}</span>
        <span className='text-muted-foreground mt-1 flex flex-wrap items-center gap-2 text-xs'>
          <span>{[item.source, item.published_at ? relativeTime(item.published_at) : ''].filter(Boolean).join(' · ')}</span>
          {long ? (
            <button
              type='button'
              onClick={() => setExpanded((value) => !value)}
              className='pointer-events-auto text-foreground underline underline-offset-2'
            >
              {expanded ? 'Show less' : 'Read more'}
            </button>
          ) : null}
        </span>
      </span>
      {active ? (
        <span className='bg-primary text-primary-foreground absolute top-2 right-2 z-20 flex size-5 items-center justify-center rounded-full'>
          <CheckIcon aria-hidden='true' className='size-3' weight='bold' />
        </span>
      ) : null}
    </div>
  )
}

const ReferenceList = ({
  items,
  activeId,
  kind,
  onSelect
}: {
  items: Reference[]
  activeId: number | string | null
  kind: 'news' | 'instagram'
  onSelect: (item: Reference) => void
}) => (
  <ScrollArea className='h-72'>
  <div className='grid gap-2 pr-2 sm:grid-cols-2'>
    {kind === 'instagram'
      ? items.map((item) => (
          <InstagramReferenceCard
            key={item.id}
            item={item}
            active={activeId === item.id}
            onSelect={() => onSelect(item)}
          />
        ))
      : items.map((item) => (
      <div key={item.id} className='relative min-w-0'>
        <button
          type='button'
          onClick={() => onSelect(item)}
          className={cn(
            'flex w-full min-w-0 items-center gap-3 rounded-lg border p-2 pr-9 text-left transition-colors',
            activeId === item.id ? 'border-foreground bg-muted' : 'border-border hover:border-foreground/40'
          )}
        >
          {item.image_url ? (
            <img src={item.image_url} alt='' className='size-12 shrink-0 rounded object-cover' loading='lazy' />
          ) : (
            <span className='bg-muted size-12 shrink-0 rounded' />
          )}
          <span className='min-w-0 flex-1'>
            <span className='line-clamp-2 block text-sm leading-5 font-medium'>{item.title}</span>
            <span className='text-muted-foreground mt-0.5 block truncate text-xs'>
              {[item.source, item.published_at ? relativeTime(item.published_at) : ''].filter(Boolean).join(' · ')}
            </span>
          </span>
          {activeId === item.id ? (
            <span className='bg-primary text-primary-foreground flex size-5 shrink-0 items-center justify-center rounded-full'>
              <CheckIcon aria-hidden='true' className='size-3' weight='bold' />
            </span>
          ) : null}
        </button>
        <a
          href={item.url}
          target='_blank'
          rel='noopener noreferrer'
          aria-label='Open article in a new tab'
          className='text-muted-foreground hover:text-foreground absolute top-2 right-2 z-10 flex size-6 items-center justify-center rounded'
        >
          <ArrowSquareOutIcon aria-hidden='true' className='size-3.5' />
        </a>
      </div>
        ))}
    {items.length === 0 ? <p className='text-muted-foreground col-span-full py-3 text-sm'>No references available.</p> : null}
  </div>
  </ScrollArea>
)

const BatchPage = ({
  accounts,
  news,
  posts,
  batches,
  customTemplates
}: {
  accounts: Account[]
  news: Reference[]
  posts: Reference[]
  batches: Batch[]
  customTemplates: NarviaTemplate[]
}) => {
  const [referenceType, setReferenceType] = useState<'national' | 'local' | 'instagram'>('national')
  const [selected, setSelected] = useState<number[]>([])
  const [nationalReference, setNationalReference] = useState<Reference | null>(null)
  const [assignments, setAssignments] = useState<Record<number, Reference>>({})
  const [activeAccountId, setActiveAccountId] = useState<number | null>(null)
  const [format, setFormat] = useState<'Single Image' | 'Carousel'>('Single Image')
  const [slideCount, setSlideCount] = useState(3)
  const [busy, setBusy] = useState(false)
  const [active, setActive] = useState<Batch | null>(null)
  const [history, setHistory] = useState(batches)
  const [rendering, setRendering] = useState(false)
  const [refreshing, setRefreshing] = useState(false)
  const renderKey = useRef<number | null>(null)

  const isMulti = referenceType === 'national' || referenceType === 'local' || referenceType === 'instagram'
  const activeAccount = accounts.find((account) => account.id === activeAccountId) ?? null

  useEffect(() => {
    setSelected([])
    setAssignments({})
    setNationalReference(null)
    setActiveAccountId(null)
  }, [referenceType])

  useEffect(() => {
    if (!active || !['queued', 'running'].includes(active.status)) {
      return
    }

    const timer = window.setInterval(() => {
      void api<Batch>('GET', `/api/v1/batches/${active.id}`).then(setActive)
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
        toast.success('Batch previews are ready to schedule.')
      }
    })()
  }, [accounts, active, customTemplates])

  const toggleAccount = (id: number) => {
    setSelected((current) => {
      if (!isMulti) {
        setActiveAccountId(id)
        return [id]
      }

      if ((referenceType === 'local' || referenceType === 'instagram') && current.includes(id)) {
        setActiveAccountId(id)
        return current
      }

      const next = current.includes(id) ? current.filter((entry) => entry !== id) : [...current, id]

      if (!current.includes(id)) {
        setActiveAccountId(id)
      }

      return next
    })
  }

  const assignReference = (item: Reference) => {
    if (referenceType === 'national') {
      setNationalReference(item)
      return
    }

    if (activeAccountId === null) {
      return
    }

    setAssignments((current) => ({ ...current, [activeAccountId]: item }))
    const next = selected.find((id) => id !== activeAccountId && !assignments[id])
    setActiveAccountId(next ?? selected[0] ?? null)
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
  const allAssigned =
    selected.length > 0 &&
    (referenceType === 'national'
      ? nationalReference !== null
      : selected.every((id) => assignments[id] !== undefined))

  const refreshReferences = async () => {
    setRefreshing(true)

    try {
      if (referenceType === 'instagram') {
        const location = activeAccount?.location ?? accounts.find((entry) => selected.includes(entry.id))?.location ?? null

        if (location === null) {
          throw new Error('Select an account with a province before refreshing Instagram references.')
        }

        const queued = await api<{ queued: boolean; status_url?: string }>('POST', '/api/v1/instagram-posts/refresh', {
          force: true,
          location,
          async: true
        })

        if (queued.status_url) {
          const deadline = Date.now() + 60_000

          while (Date.now() < deadline) {
            await new Promise((resolve) => window.setTimeout(resolve, 1_500))
            const status = await api<{ status: string; warning: string | null }>('GET', queued.status_url)

            if (status.status === 'done') {
              if (status.warning) {
                toast.info(status.warning)
              }

              break
            }

            if (status.status === 'failed') {
              throw new Error(status.warning ?? 'The Instagram refresh failed.')
            }
          }
        }
      } else {
        if (referenceType === 'local' && !activeAccount?.location) {
          throw new Error('Select an account with a province before refreshing local references.')
        }

        await api('POST', '/api/v1/news/refresh', referenceType === 'local'
          ? { location: activeAccount?.location }
          : { scope: 'national' })
      }

      setSelected([])
      setAssignments({})
      setNationalReference(null)
      setActiveAccountId(null)
      router.reload({ only: ['news', 'posts'] })
      toast.success('References refreshed.')
    } catch (error) {
      toast.error(error instanceof Error ? error.message : 'The references could not be refreshed.')
    } finally {
      setRefreshing(false)
    }
  }

  const start = async () => {
    if (!allAssigned) {
      toast.error(referenceType === 'local' ? 'Assign a reference to every account.' : 'Choose a reference and account.')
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
          reference_url: chosen?.url ?? null,
          reference_image: chosen?.image_url ?? null,
          reference_summary: chosen?.summary ?? null
        }
      })
      const batch = await api<Batch>('POST', '/api/v1/batches', {
        reference_type: referenceType,
        format,
        slide_count: format === 'Carousel' ? slideCount : null,
        assignments: assignmentPayload
      })
      setActive(batch)
      setHistory((current) => [batch, ...current])
    } catch (error) {
      toast.error(error instanceof Error ? error.message : 'The batch could not be created.')
    } finally {
      setBusy(false)
    }
  }

  const openBatch = async (id: number) => {
    try {
      setActive(await api<Batch>('GET', `/api/v1/batches/${id}`))
    } catch {
      toast.error('The batch could not be loaded.')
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
          title='Batch'
          description='One reference, one account or a national set.'
          actions={active ? <Button variant='outline' onClick={reset}>New batch</Button> : undefined}
        />

        {!active ? (
          <div className='grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_280px]'>
            <div className='border-border overflow-hidden rounded-xl border'>
              <Section
                title='Reference'
                description='National reaches many accounts. Local assigns one story per account.'
                action={(
                  <Button type='button' variant='outline' size='sm' className='shrink-0' disabled={refreshing} onClick={() => void refreshReferences()}>
                    <ArrowsClockwiseIcon aria-hidden='true' className={cn('size-4', refreshing && 'animate-spin motion-reduce:animate-none')} />
                    {refreshing ? 'Refreshing…' : 'Refresh'}
                  </Button>
                )}
              >
                <div className='mb-3 flex flex-wrap gap-2'>
                  {[
                    { value: 'national', label: 'National', icon: GlobeHemisphereWestIcon },
                    { value: 'local', label: 'Local', icon: NewspaperClippingIcon },
                    { value: 'instagram', label: 'Instagram', icon: InstagramLogoIcon }
                  ].map(({ value, label, icon: Icon }) => (
                    <button
                      key={value}
                      type='button'
                      onClick={() => setReferenceType(value as typeof referenceType)}
                      className={cn(
                        'inline-flex h-9 items-center gap-2 rounded-lg border px-3 text-sm transition-colors',
                        referenceType === value ? 'border-foreground bg-muted text-foreground' : 'border-border text-muted-foreground hover:border-foreground/40'
                      )}
                    >
                      <Icon aria-hidden='true' className='size-4' />
                      {label}
                    </button>
                  ))}
                </div>

                {referenceType !== 'national' ? (
                  <div className='flex flex-col gap-3'>
                    {activeAccount ? (
                      <div className='flex items-center justify-between gap-3 rounded-lg bg-muted px-3 py-2'>
                        <p className='text-sm font-medium'>{activeAccount.handle} · {activeAccount.location ?? 'No location'}</p>
                        <p className='text-muted-foreground text-xs'>{selected.filter((id) => assignments[id]).length}/{selected.length} assigned</p>
                      </div>
                    ) : (
                      <p className='text-muted-foreground text-sm'>Select accounts first, then assign a reference to each.</p>
                    )}
                    <ReferenceList
                      items={referenceItems}
                      activeId={currentReference?.id ?? null}
                      kind={referenceType === 'instagram' ? 'instagram' : 'news'}
                      onSelect={assignReference}
                    />
                  </div>
                ) : (
                  <ReferenceList
                    items={referenceItems}
                    activeId={currentReference?.id ?? null}
                    kind='news'
                    onSelect={assignReference}
                  />
                )}
              </Section>

              <Section
                title='Accounts'
                description='Select every account this batch should reach.'
              >
                <div className='divide-border border-border divide-y rounded-lg border'>
                  {accounts.map((account) => {
                    const checked = selected.includes(account.id)

                    return (
                      <button
                        key={account.id}
                        type='button'
                        onClick={() => toggleAccount(account.id)}
                        className={cn('hover:bg-muted/50 flex w-full min-w-0 items-center gap-3 px-3 py-2.5 text-left', referenceType === 'local' && activeAccountId === account.id && 'bg-muted')}
                      >
                        <span className={cn('flex size-5 shrink-0 items-center justify-center rounded border', checked ? 'border-foreground bg-foreground text-background' : 'border-border')}>
                          {checked ? <CheckIcon aria-hidden='true' className='size-3' weight='bold' /> : null}
                        </span>
                        {account.profile_picture_url ? <img src={account.profile_picture_url} alt='' className='size-8 rounded-full object-cover' loading='lazy' /> : null}
                        <span className='min-w-0 flex-1'>
                          <span className='block truncate text-sm font-medium'>{account.handle}</span>
                          <span className='text-muted-foreground block truncate text-xs'>{account.location ?? 'No location'}</span>
                        </span>
                        {referenceType !== 'national' ? (
                          <span className={cn('shrink-0 text-xs', assignments[account.id] ? 'text-muted-foreground' : 'text-destructive')}>
                            {assignments[account.id] ? 'Assigned' : 'Needs reference'}
                          </span>
                        ) : null}
                      </button>
                    )
                  })}
                  {accounts.length === 0 ? <p className='text-muted-foreground px-3 py-4 text-sm'>No connected accounts.</p> : null}
                </div>
              </Section>

              <Section title='Output' description='Drafts only. Publish from Content after review.'>
                <div className='flex flex-wrap items-center gap-2'>
                  {(['Single Image', 'Carousel'] as const).map((value) => (
                    <button
                      key={value}
                      type='button'
                      onClick={() => setFormat(value)}
                      className={cn('h-9 rounded-lg border px-3 text-sm transition-colors', format === value ? 'border-foreground bg-muted text-foreground' : 'border-border text-muted-foreground hover:border-foreground/40')}
                    >
                      {value}
                    </button>
                  ))}
                  {format === 'Carousel' ? (
                    <label className='text-muted-foreground flex items-center gap-2 text-sm'>
                      Slides
                      <select
                        value={slideCount}
                        onChange={(event) => setSlideCount(Number(event.target.value))}
                        className='border-border bg-background text-foreground h-9 rounded-lg border px-2 text-sm'
                      >
                        {[2, 3, 4, 5].map((count) => <option key={count} value={count}>{count}</option>)}
                      </select>
                    </label>
                  ) : null}
                </div>
              </Section>
            </div>

            <aside className='border-border bg-card sticky top-20 hidden rounded-xl border p-5 lg:block'>
              <p className='text-sm font-medium'>Run summary</p>
              <dl className='mt-4 grid gap-2 text-sm'>
                <div className='flex justify-between gap-3'><dt className='text-muted-foreground'>Accounts</dt><dd className='tabular-nums'>{selected.length}</dd></div>
                <div className='flex justify-between gap-3'><dt className='text-muted-foreground'>Drafts</dt><dd className='tabular-nums'>{selected.length}</dd></div>
                <div className='flex justify-between gap-3'><dt className='text-muted-foreground'>Format</dt><dd>{format}{format === 'Carousel' ? ` · ${slideCount} slides` : ''}</dd></div>
                <div className='flex justify-between gap-3'><dt className='text-muted-foreground'>Assigned</dt><dd className='tabular-nums'>{selected.filter((id) => assignments[id]).length}</dd></div>
              </dl>
              <Button className='mt-5 w-full' onClick={() => void start()} disabled={busy || !allAssigned}>
                {busy ? <SpinnerGapIcon className='animate-spin' /> : <PlusIcon />}
                Generate drafts
              </Button>
              <p className='text-muted-foreground mt-2 text-xs'>AI writes one draft per account. Review remains in Content.</p>
            </aside>

            <div className='lg:hidden'>
              <Button className='w-full' onClick={() => void start()} disabled={busy || !allAssigned}>
                {busy ? <SpinnerGapIcon className='animate-spin' /> : <PlusIcon />}
                Generate {selected.length || ''} drafts
              </Button>
            </div>
          </div>
        ) : (
          <div className='flex flex-col gap-5'>
            <div className='flex flex-wrap items-center justify-between gap-3'>
              <div>
                <p className='text-sm font-medium'>{active.title}</p>
                <p className='text-muted-foreground text-xs'>{active.completed}/{active.total} drafts · {active.failed} failed</p>
              </div>
              <div className='flex items-center gap-2'>
                <ContentStatusIcon state={statusTone(active.status)} />
                <span className='text-sm'>{rendering ? 'Rendering previews…' : active.status}</span>
                {active.failed > 0 ? <Button size='sm' variant='outline' onClick={() => void api<Batch>('POST', `/api/v1/batches/${active.id}/retry`).then((batch) => { renderKey.current = null; setActive(batch) })}>Retry failed</Button> : null}
              </div>
            </div>
            <div className='bg-muted h-1 overflow-hidden rounded-full'>
              <div className='bg-foreground h-full transition-[width] duration-500' style={{ width: `${active.total === 0 ? 0 : ((active.completed + active.failed) / active.total) * 100}%` }} />
            </div>
            <div className='border-border divide-border divide-y rounded-xl border'>
              {(active.items ?? []).map((item) => (
                <div key={item.id} className='flex min-w-0 items-center gap-3 px-4 py-3'>
                  <div className='bg-muted relative h-14 w-12 shrink-0 overflow-hidden rounded'>
                    {item.content ? <ContentPreview content={item.content} handle={item.account.handle} className='h-full! w-full!' /> : <Skeleton className='h-full w-full rounded-none' />}
                  </div>
                  <div className='min-w-0 flex-1'>
                    <p className='truncate text-sm font-medium'>{item.account.handle ?? 'Account'}</p>
                    <p className='text-muted-foreground truncate text-xs'>{item.error ?? item.status}</p>
                  </div>
                  <ContentStatusIcon state={statusTone(item.status)} />
                  {item.content ? <Button size='sm' variant='ghost' onClick={() => router.visit('/simedia/content')}>Open</Button> : null}
                </div>
              ))}
            </div>
          </div>
        )}

        {!active && history.length > 0 ? (
          <section className='flex flex-col gap-3'>
            <h2 className='font-heading text-lg font-medium'>Recent batches</h2>
            <div className='divide-border border-border divide-y overflow-hidden rounded-xl border'>
              {history.map((batch) => (
                <button key={batch.id} type='button' onClick={() => void openBatch(batch.id)} className='hover:bg-muted/50 focus-visible:ring-ring flex w-full items-center gap-3 px-4 py-3 text-left focus-visible:ring-2 focus-visible:outline-none'>
                  <span className='min-w-0 flex-1 truncate text-sm'>{batch.title}</span>
                  <span className='text-muted-foreground shrink-0 text-xs tabular-nums'>{batch.completed}/{batch.total}</span>
                  <ContentStatusIcon state={statusTone(batch.status)} />
                </button>
              ))}
            </div>
          </section>
        ) : null}
      </div>
    </AppLayout>
  )
}

export default BatchPage
