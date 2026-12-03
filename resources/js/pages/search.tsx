import { useState, type FormEvent, type ReactElement } from 'react'

import {
  ArrowSquareOutIcon,
  CheckIcon,
  CopyIcon,
  GlobeHemisphereWestIcon,
  LinkSimpleIcon,
  MagnifyingGlassIcon,
  NewspaperClippingIcon,
  PlusIcon,
  SpinnerGapIcon,
  WarningCircleIcon
} from '@phosphor-icons/react'
import { toast } from 'sonner'

import { useLocale } from '@/components/LocaleProvider'
import { useCreate } from '@/components/simedia/create/CreateProvider'
import { SimediaEmptyState, SimediaPageHeader } from '@/components/simedia/SimediaUi'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Skeleton } from '@/components/ui/skeleton'
import AppLayout from '@/layouts/AppLayout'
import { apiHeaders } from '@/lib/http'
import type { ScrapedReference } from '@/types/wizard'

type SearchResultItem = {
  id: string
  title: string
  snippet: string
  source: string
  url: string
  image_url: string | null
  published_at: string | null
  platform: string
}

type SearchMeta = {
  keyword: string
  platform: string
  cached: boolean
  total: number
}

const platformLabel = (platform: string): string => {
  switch (platform) {
    case 'article':
    case 'articles':
      return 'Article'
    case 'instagram':
      return 'Instagram'
    case 'tiktok':
      return 'TikTok'
    case 'x':
      return 'X'
    case 'facebook':
      return 'Facebook'
    case 'threads':
      return 'Threads'
    default:
      return 'Web'
  }
}

const SEARCH_STORAGE_KEY = 'simedia:search-state'

type PersistedSearchState = {
  keyword: string
  items: SearchResultItem[]
  meta: SearchMeta | null
}

const readPersistedSearch = (): PersistedSearchState | null => {
  if (typeof window === 'undefined') {
    return null
  }

  try {
    const raw = window.sessionStorage.getItem(SEARCH_STORAGE_KEY)
    if (!raw) {
      return null
    }

    const parsed = JSON.parse(raw) as Partial<PersistedSearchState>
    if (typeof parsed.keyword !== 'string' || !Array.isArray(parsed.items)) {
      return null
    }

    return {
      keyword: parsed.keyword,
      items: parsed.items as SearchResultItem[],
      meta: parsed.meta ?? null
    }
  } catch {
    return null
  }
}

const SearchPage = ({ configured }: { configured: boolean }) => {
  const { tText } = useLocale()
  const { openCreateWithReference } = useCreate()
  const [persisted] = useState<PersistedSearchState | null>(() => readPersistedSearch())
  const [keyword, setKeyword] = useState(persisted?.keyword ?? '')
  const [status, setStatus] = useState<'idle' | 'loading' | 'error' | 'populated'>(
    persisted ? 'populated' : 'idle'
  )
  const [items, setItems] = useState<SearchResultItem[]>(persisted?.items ?? [])
  const [meta, setMeta] = useState<SearchMeta | null>(persisted?.meta ?? null)
  const [error, setError] = useState<string | null>(null)
  const [creatingId, setCreatingId] = useState<string | null>(null)
  const [scrapingDirectUrl, setScrapingDirectUrl] = useState(false)
  const [copiedId, setCopiedId] = useState<string | null>(null)
  const [failedImages, setFailedImages] = useState<Record<string, boolean>>({})
  const trimmedInput = keyword.trim()
  const isDirectUrl = /^https?:\/\/\S+/i.test(trimmedInput)

  const runSearch = async (nextKeyword: string) => {
    const trimmed = nextKeyword.trim()

    if (trimmed.length < 2) {
      toast.error(tText('Enter at least 2 characters to search.'))
      return
    }

    setStatus('loading')
    setError(null)

    try {
      const response = await fetch('/api/v1/search/references', {
        method: 'POST',
        credentials: 'same-origin',
        headers: apiHeaders(),
        body: JSON.stringify({ keyword: trimmed, platform: 'all' })
      })

      const payload = (await response.json().catch(() => null)) as {
        data?: SearchResultItem[]
        meta?: SearchMeta
        message?: string
      } | null

      if (!response.ok || !Array.isArray(payload?.data)) {
        throw new Error(payload?.message ?? `Search failed (HTTP ${response.status}).`)
      }

      setItems(payload.data)
      setMeta(payload.meta ?? null)
      setFailedImages({})
      setStatus('populated')

      try {
        window.sessionStorage.setItem(
          SEARCH_STORAGE_KEY,
          JSON.stringify({
            keyword: trimmed,
            items: payload.data,
            meta: payload.meta ?? null
          } satisfies PersistedSearchState)
        )
      } catch {
        // Ignore storage quota errors.
      }
    } catch (caught) {
      const message = caught instanceof Error ? caught.message : tText('Search could not be completed.')
      setError(message)
      setStatus('error')
    }
  }

  const scrapeDirectUrl = async (rawUrl: string) => {
    setScrapingDirectUrl(true)
    setError(null)

    try {
      const response = await fetch('/api/v1/references/scrape', {
        method: 'POST',
        credentials: 'same-origin',
        headers: apiHeaders(),
        body: JSON.stringify({ url: rawUrl })
      })

      const payload = (await response.json().catch(() => null)) as {
        data?: {
          id: string
          title: string
          summary: string
          source: string
          url: string
          image_url: string | null
          image_urls?: string[]
          video_url?: string | null
          media_items?: { type: 'image' | 'video'; url: string; cover_url: string | null }[]
          published_at: string | null
          platform: string
        }
        message?: string
      } | null

      if (!response.ok || !payload?.data) {
        throw new Error(payload?.message ?? tText('The link could not be scraped.'))
      }

      openCreateWithReference({
        id: payload.data.id,
        title: payload.data.title,
        summary: payload.data.summary,
        source: payload.data.source,
        url: payload.data.url,
        imageUrl: payload.data.image_url,
        imageUrls: payload.data.image_urls ?? (payload.data.image_url ? [payload.data.image_url] : []),
        videoUrl: payload.data.video_url ?? null,
        mediaItems: (payload.data.media_items ?? []).map((entry) => ({
          type: entry.type,
          url: entry.url,
          coverUrl: entry.cover_url
        })),
        publishedAt: payload.data.published_at,
        platform: payload.data.platform
      })
    } catch (caught) {
      toast.error(caught instanceof Error ? caught.message : tText('The link could not be scraped.'))
    } finally {
      setScrapingDirectUrl(false)
    }
  }

  const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault()

    if (isDirectUrl) {
      void scrapeDirectUrl(trimmedInput)

      return
    }

    void runSearch(keyword)
  }

  const handleCopy = async (item: SearchResultItem) => {
    try {
      await navigator.clipboard.writeText(item.url)
      setCopiedId(item.id)
      toast.success(tText('Reference link copied.'))
      window.setTimeout(() => setCopiedId((current) => (current === item.id ? null : current)), 1800)
    } catch {
      toast.error(tText('Could not copy link.'))
    }
  }

  const handleCreate = async (item: SearchResultItem) => {
    if (creatingId !== null) {
      return
    }

    setCreatingId(item.id)

    try {
      const response = await fetch('/api/v1/references/scrape', {
        method: 'POST',
        credentials: 'same-origin',
        headers: apiHeaders(),
        body: JSON.stringify({ url: item.url })
      })

      const payload = (await response.json().catch(() => null)) as {
        data?: {
          id: string
          title: string
          summary: string
          source: string
          url: string
          image_url: string | null
          image_urls?: string[]
          video_url?: string | null
          media_items?: { type: 'image' | 'video'; url: string; cover_url: string | null }[]
          published_at: string | null
          platform: string
        }
      } | null

      if (response.ok && payload?.data) {
        const scraped: ScrapedReference = {
          id: payload.data.id,
          title: payload.data.title,
          summary: payload.data.summary,
          source: payload.data.source,
          url: payload.data.url,
          imageUrl: payload.data.image_url,
          imageUrls: payload.data.image_urls ?? (payload.data.image_url ? [payload.data.image_url] : []),
          videoUrl: payload.data.video_url ?? null,
          mediaItems: (payload.data.media_items ?? []).map((entry) => ({
            type: entry.type,
            url: entry.url,
            coverUrl: entry.cover_url
          })),
          publishedAt: payload.data.published_at,
          platform: payload.data.platform
        }

        openCreateWithReference(scraped)
        return
      }

      // Fall back to search snippet metadata so the operator can still create content even if the
      // target website blocks direct scraping.
      openCreateWithReference({
        id: item.id,
        title: item.title,
        summary: item.snippet || item.title,
        source: item.source,
        url: item.url,
        imageUrl: item.image_url,
        publishedAt: item.published_at,
        platform: item.platform
      })
    } catch {
      openCreateWithReference({
        id: item.id,
        title: item.title,
        summary: item.snippet || item.title,
        source: item.source,
        url: item.url,
        imageUrl: item.image_url,
        publishedAt: item.published_at,
        platform: item.platform
      })
    } finally {
      setCreatingId(null)
    }
  }

  return (
    <div className='flex flex-col gap-6'>
      <SimediaPageHeader
        title={tText('Search')}
        description={tText('Search news and social posts by keyword, or paste any link to create content.')}
      />

      {!configured ? (
        <div
          role='alert'
          className='border-destructive/40 bg-destructive/10 text-destructive flex items-start gap-2.5 rounded-xl border px-4 py-3 text-sm'
        >
          <WarningCircleIcon aria-hidden='true' className='mt-0.5 size-4 shrink-0' weight='fill' />
          <span>
            {tText('SERPER_API_KEY is not configured yet. Add it to your environment file to enable keyword search.')}
          </span>
        </div>
      ) : null}

      <div className='border-border bg-card flex flex-col gap-3 rounded-xl border p-4'>
        <form onSubmit={handleSubmit} className='flex flex-col gap-2 sm:flex-row'>
          <div className='relative min-w-0 flex-1'>
            {isDirectUrl ? (
              <LinkSimpleIcon
                aria-hidden='true'
                className='text-primary pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2'
              />
            ) : (
              <MagnifyingGlassIcon
                aria-hidden='true'
                className='text-muted-foreground pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2'
              />
            )}
            <Input
              type='search'
              value={keyword}
              onChange={(event) => setKeyword(event.target.value)}
              placeholder={tText('Search a keyword, or paste http(s):// link to create content...')}
              aria-label={tText('Search keyword')}
              className='h-11 pl-9 lg:h-10'
            />
          </div>
          <Button
            type='submit'
            className='h-11 shrink-0 gap-1.5 px-5 lg:h-10'
            disabled={status === 'loading' || scrapingDirectUrl || (!isDirectUrl && !configured)}
          >
            {status === 'loading' || scrapingDirectUrl ? (
              <SpinnerGapIcon aria-hidden='true' className='size-4 animate-spin' />
            ) : isDirectUrl ? (
              <PlusIcon aria-hidden='true' className='size-4' />
            ) : (
              <MagnifyingGlassIcon aria-hidden='true' className='size-4' />
            )}
            {scrapingDirectUrl
              ? tText('Scraping…')
              : status === 'loading'
                ? tText('Searching…')
                : isDirectUrl
                  ? tText('Create')
                  : tText('Search')}
          </Button>
        </form>
      </div>

      {status === 'loading' ? (
        <div className='grid gap-4 sm:grid-cols-2 lg:grid-cols-3' aria-label={tText('Loading search results')}>
          {Array.from({ length: 6 }, (_, index) => (
            <Skeleton key={index} className='h-72 rounded-xl' />
          ))}
        </div>
      ) : status === 'error' ? (
        <div className='border-border bg-card flex flex-col items-center justify-center gap-3 rounded-xl border px-6 py-12 text-center'>
          <WarningCircleIcon aria-hidden='true' className='text-destructive size-8' />
          <div className='flex flex-col gap-1'>
            <p className='text-sm font-medium'>{tText('Search failed')}</p>
            <p className='text-muted-foreground max-w-md text-xs'>{error}</p>
          </div>
          <Button type='button' variant='outline' size='sm' onClick={() => void runSearch(keyword)}>
            {tText('Try again')}
          </Button>
        </div>
      ) : status === 'idle' ? (
        <SimediaEmptyState
          icon={<MagnifyingGlassIcon aria-hidden='true' className='size-6' />}
          title={tText('Search across news and social platforms')}
          description={tText('Enter a keyword to search across news articles, Instagram, TikTok, X, Facebook, and Threads at once.')}
        />
      ) : items.length === 0 ? (
        <SimediaEmptyState
          icon={<MagnifyingGlassIcon aria-hidden='true' className='size-6' />}
          title={tText('No results found')}
          description={tText('Try a broader or different keyword.')}
        />
      ) : (
        <div className='flex flex-col gap-3'>
          {meta ? (
            <div className='text-muted-foreground flex flex-wrap items-center justify-between gap-2 text-xs'>
              <span>
                {meta.total} {tText('results for')} “{meta.keyword}”
              </span>
              {meta.cached ? <Badge variant='secondary'>{tText('Cached')}</Badge> : null}
            </div>
          ) : null}

          <div className='grid gap-4 sm:grid-cols-2 lg:grid-cols-3'>
            {items.map((item) => {
              const busy = creatingId === item.id
              const copied = copiedId === item.id

              return (
                <article
                  key={item.id}
                  className='border-border bg-card flex flex-col overflow-hidden rounded-xl border transition-colors hover:border-foreground/25'
                >
                  <div className='bg-muted relative aspect-[16/10] w-full overflow-hidden'>
                    {item.image_url && !failedImages[item.id] ? (
                      <img
                        src={item.image_url}
                        alt=''
                        loading='lazy'
                        decoding='async'
                        referrerPolicy='no-referrer'
                        onError={() => setFailedImages((current) => ({ ...current, [item.id]: true }))}
                        className='size-full object-cover'
                      />
                    ) : (
                      <div className='text-muted-foreground flex size-full items-center justify-center'>
                        {item.platform === 'article' ? (
                          <NewspaperClippingIcon aria-hidden='true' className='size-7' />
                        ) : (
                          <GlobeHemisphereWestIcon aria-hidden='true' className='size-7' />
                        )}
                      </div>
                    )}

                    <Badge variant='secondary' className='bg-background/90 text-foreground absolute top-2 left-2 backdrop-blur-xs'>
                      {tText(platformLabel(item.platform))}
                    </Badge>

                    <Button
                      type='button'
                      size='icon-sm'
                      variant='secondary'
                      className='bg-background/90 text-foreground absolute top-2 right-2 size-7 rounded-full shadow-sm backdrop-blur-xs'
                      nativeButton={false}
                      render={<a href={item.url} target='_blank' rel='noopener noreferrer' aria-label={tText('Open source in a new tab')} />}
                    >
                      <ArrowSquareOutIcon aria-hidden='true' className='size-4' />
                    </Button>
                  </div>

                  <div className='flex flex-1 flex-col gap-2 p-3.5'>
                    <div className='text-muted-foreground flex items-center justify-between gap-2 text-[11px]'>
                      <span className='truncate font-medium'>{item.source}</span>
                      {item.published_at ? <span className='shrink-0'>{item.published_at}</span> : null}
                    </div>

                    <h2 className='line-clamp-2 text-sm leading-5 font-medium'>{item.title}</h2>

                    {item.snippet ? (
                      <p className='text-muted-foreground line-clamp-3 text-xs leading-5'>{item.snippet}</p>
                    ) : null}

                    <div className='mt-auto flex items-center gap-2 pt-2'>
                      <Button
                        type='button'
                        size='sm'
                        className='h-8 flex-1 gap-1.5 text-xs'
                        disabled={creatingId !== null}
                        onClick={() => void handleCreate(item)}
                      >
                        {busy ? (
                          <SpinnerGapIcon aria-hidden='true' className='size-3.5 animate-spin' />
                        ) : (
                          <PlusIcon aria-hidden='true' className='size-3.5' />
                        )}
                        {busy ? tText('Preparing…') : tText('Create content')}
                      </Button>

                      <Button
                        type='button'
                        size='icon-sm'
                        variant='outline'
                        className='size-8 shrink-0'
                        aria-label={tText('Copy link')}
                        onClick={() => void handleCopy(item)}
                      >
                        {copied ? (
                          <CheckIcon aria-hidden='true' className='text-primary size-3.5' weight='bold' />
                        ) : (
                          <CopyIcon aria-hidden='true' className='size-3.5' />
                        )}
                      </Button>
                    </div>
                  </div>
                </article>
              )
            })}
          </div>
        </div>
      )}
    </div>
  )
}

SearchPage.layout = (page: ReactElement) => <AppLayout>{page}</AppLayout>

export default SearchPage
