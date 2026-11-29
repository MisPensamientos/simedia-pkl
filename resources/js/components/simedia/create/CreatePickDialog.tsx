import { useState } from 'react'

import { ArrowsClockwiseIcon, FunnelIcon, InstagramLogoIcon, LinkSimpleIcon, MapPinIcon, NewspaperIcon, SpinnerGapIcon } from '@phosphor-icons/react'
import { toast } from 'sonner'

import { apiHeaders } from '@/lib/http'
import { refreshReferenceFeed } from '@/lib/reference-refresh'

import { ImageStylePopover } from '@/components/simedia/create/ImageStylePicker'
import { ReferenceCard } from '@/components/simedia/reference/ReferenceCard'
import { SimediaEmptyState } from '@/components/simedia/SimediaUi'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { ScrollArea } from '@/components/ui/scroll-area'
import { useLocale } from '@/components/LocaleProvider'
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs'
import { MAX_SLIDES, clampSlideCount } from '@/lib/ai-process'
import { relativeTime } from '@/lib/relative-time'
import { cn } from '@/lib/utils'
import type { InstagramPost, NewsItem } from '@/types/narvia-types'
import type { ReferenceKind, ScrapedReference, WizardReference } from '@/types/wizard'

type PickItem = {
  id: string
  title: string
  source: string
  ago: string
  imageUrl: string | null
  url: string | null
  quality: 'good' | 'poor' | null
  isVideo: boolean
}

const newsItems = (news: NewsItem[]): PickItem[] =>
  news.map((item) => ({
    id: String(item.id),
    title: item.title,
    source: item.source,
    ago: relativeTime(item.publishedAt),
    imageUrl: item.imageUrl,
    url: item.url,
    quality: null,
    isVideo: false
  }))

const postItems = (posts: InstagramPost[], location: string | null): PickItem[] =>
  posts
    .filter((post) => location !== null && post.location === location)
    // A Reels row without a video URL can only seed a cover image; do not offer it as a Reel.
    .filter((post) => post.type !== 'Reels' || Boolean(post.video_url))
    .map((post) => ({
      id: String(post.id),
      title: post.headline,
      source: `${post.type === 'Reels' ? 'Reels · ' : ''}${post.handle ?? 'Instagram'} · ${post.likes + post.comments} ${typeof window !== 'undefined' && window.localStorage.getItem('simedia.locale') === 'id' ? 'interaksi' : 'interactions'}`,
      ago: post.published_at === null ? '' : relativeTime(post.published_at),
      imageUrl: post.preview_urls[0] ?? post.image_urls[0] ?? null,
      url: post.short_code ? `https://www.instagram.com/p/${post.short_code}/` : null,
      quality: post.usable === true ? 'good' : post.usable === false ? 'poor' : null,
      isVideo: post.type === 'Reels'
    }))

export type ArticleScopeFilter = 'all' | 'national' | 'local'

const SCOPE_FILTERS: { value: ArticleScopeFilter; label: string }[] = [
  { value: 'all', label: 'All' },
  { value: 'national', label: 'National' },
  { value: 'local', label: 'Local' }
]

/**
 * Reference step: articles and Instagram posts in one tabbed grid.
 *
 * The tab is the source question, so the old Source screen is gone. The grid scrolls inside a fixed
 * dialog while the toolbar, tabs and slide count stay put.
 */
export const CreatePickDialog = ({
  kind,
  scope,
  location,
  news,
  posts,
  selectedId,
  slideCount,
  imageStyle,
  showImageStyle = true,
  onSlideCountChange,
  onImageStyleChange,
  onKindChange,
  onSelect,
  onScopeChange,
  onRefreshed
}: {
  kind: ReferenceKind | null
  scope: ArticleScopeFilter
  location: string | null
  news: NewsItem[]
  posts: InstagramPost[]
  selectedId: string | null
  slideCount: number
  /** The style every slide starts from; the media tab can override it per slide later. */
  imageStyle: string
  /** Hidden when the operator chose Google Images instead of AI-generated artwork. */
  showImageStyle?: boolean
  onSlideCountChange: (count: number) => void
  onImageStyleChange: (value: string) => void
  onKindChange: (kind: ReferenceKind) => void
  onSelect: (reference: WizardReference) => void
  onScopeChange: (scope: ArticleScopeFilter) => void
  onRefreshed?: () => void
}) => {
  const { t, tText } = useLocale()
  const [refreshing, setRefreshing] = useState(false)
  const [urlInput, setUrlInput] = useState('')
  const [scrapingUrl, setScrapingUrl] = useState(false)
  const [urlError, setUrlError] = useState<string | null>(null)
  const [scrapedItem, setScrapedItem] = useState<ScrapedReference | null>(null)
  const activeKind = kind ?? 'news'
  const localMissing = activeKind === 'news' && scope === 'local' && !location
  const newsForScope = (() => {
    const matched = news.filter((item) => {
      if (scope === 'all') {
        return item.scope === 'national' || (item.scope === 'local' && Boolean(location) && item.category === location)
      }

      if (item.scope !== scope) {
        return false
      }

      return scope === 'national' || item.category === location
    })

    if (scope !== 'all') {
      return matched
    }

    const seen = new Set<string>()
    return [...matched]
      .sort((a, b) => Date.parse(b.publishedAt) - Date.parse(a.publishedAt))
      .filter((item) => {
        if (seen.has(item.url)) return false
        seen.add(item.url)
        return true
      })
  })()
  const articles = newsItems(newsForScope)
  const instagram = postItems(posts, location)
  const items = activeKind === 'news' ? articles : instagram

  const emptyTitle = activeKind === 'news'
    ? (scope === 'all' ? t('No articles yet') : t('No {scope} articles yet', { scope: tText(scope) }))
    : location ? t('No posts from {location} yet', { location }) : t('No province set for this account')
  const emptyDescription = activeKind === 'news'
    ? t('Press Refresh or switch the filter.')
    : location
      ? t('Press Refresh to search Instagram for posts about {location}.', { location })
      : t('Finish the account setup first: reference posts follow its province.')

  const refresh = async () => {
    setRefreshing(true)
    const isPost = activeKind === 'instagram'

    try {
      const result = await refreshReferenceFeed({
        kind: isPost ? 'instagram' : 'news',
        endpoint: isPost ? '/api/v1/instagram-posts/refresh' : '/api/v1/news/refresh',
        scope,
        location,
        t
      })

      if (result.warning) {
        toast.info(result.warning)
      }

      onRefreshed?.()
    } catch (caught) {
      toast.error(caught instanceof Error ? caught.message : t('The list could not be refreshed.'))
    } finally {
      setRefreshing(false)
    }
  }

  const scrapeUrl = async () => {
    const trimmed = urlInput.trim()

    if (trimmed === '') {
      setUrlError(t('Paste a post or article URL first.'))
      return
    }

    setScrapingUrl(true)
    setUrlError(null)

    try {
      const response = await fetch('/api/v1/references/scrape', {
        method: 'POST',
        credentials: 'same-origin',
        headers: apiHeaders(),
        body: JSON.stringify({ url: trimmed })
      })

      const payload = (await response.json().catch(() => null)) as {
        data?: {
          id: string
          title: string
          summary: string
          source: string
          url: string
          image_url: string | null
          published_at: string | null
          platform: string
        }
        message?: string
      } | null

      if (!response.ok || !payload?.data) {
        throw new Error(payload?.message ?? t('The link could not be scraped.'))
      }

      const scraped: ScrapedReference = {
        id: payload.data.id,
        title: payload.data.title,
        summary: payload.data.summary,
        source: payload.data.source,
        url: payload.data.url,
        imageUrl: payload.data.image_url,
        publishedAt: payload.data.published_at,
        platform: payload.data.platform
      }

      setScrapedItem(scraped)
      onSelect({ kind: 'url', id: scraped.id, scraped })
    } catch (caught) {
      const message = caught instanceof Error ? caught.message : t('The link could not be scraped.')
      setUrlError(message)
      toast.error(message)
    } finally {
      setScrapingUrl(false)
    }
  }

  return (
    <Tabs
      value={activeKind}
      onValueChange={(value) => onKindChange(value as ReferenceKind)}
      className='flex min-h-0 flex-1 flex-col gap-0'
    >
      <div className='border-border flex h-14 shrink-0 flex-wrap items-center justify-between gap-2 border-b px-4 md:px-5'>
        <TabsList variant='line' aria-label={t('Reference source')}>
          <TabsTrigger value='news' className='gap-1.5'>
            <NewspaperIcon aria-hidden='true' className='size-4' />
            {t('Articles')} <span className='text-muted-foreground text-xs tabular-nums'>({articles.length})</span>
          </TabsTrigger>
          <TabsTrigger value='instagram' className='gap-1.5'>
            <InstagramLogoIcon aria-hidden='true' className='size-4' />
            Instagram <span className='text-muted-foreground text-xs tabular-nums'>({instagram.length})</span>
          </TabsTrigger>
          <TabsTrigger value='url' className='gap-1.5'>
            <LinkSimpleIcon aria-hidden='true' className='size-4' />
            {t('Link / URL')}
          </TabsTrigger>
        </TabsList>

        <div className='ml-auto flex items-center gap-2'>
          {showImageStyle ? (
            <ImageStylePopover value={imageStyle} onChange={onImageStyleChange} align='end' />
          ) : null}

          <label htmlFor='reference-slides' className='flex items-center gap-2 text-sm'>
            <span className='text-muted-foreground text-xs font-medium'>{t('Slides')}</span>
            <Input
              id='reference-slides'
              type='number'
              inputMode='numeric'
              min={1}
              max={MAX_SLIDES}
              step={1}
              value={slideCount > 0 ? String(slideCount) : ''}
              onChange={(event) => onSlideCountChange(Number(clampSlideCount(event.target.value)))}
              className='h-8 w-14 text-center tabular-nums'
            />
          </label>

          {activeKind !== 'url' ? (
            <Button type='button' variant='ghost' size='sm' className='h-8 gap-1.5 px-2 text-sm' disabled={refreshing} onClick={() => void refresh()}>
              <ArrowsClockwiseIcon aria-hidden='true' className={cn('size-4', refreshing && 'animate-spin motion-reduce:animate-none')} />
              {refreshing ? t('Refreshing…') : t('Refresh')}
            </Button>
          ) : null}
        </div>
      </div>

      {activeKind !== 'url' ? (
      <div className='border-border flex h-11 shrink-0 flex-wrap items-center justify-between gap-2 border-b px-4 md:px-5'>
        {activeKind === 'news' ? (
          <div role='group' aria-label={t('Filter articles')} className='flex min-w-0 items-center gap-1.5'>
            <FunnelIcon aria-hidden='true' className='text-muted-foreground mr-1 size-3.5 shrink-0' />
            {SCOPE_FILTERS.map((option) => (
              <button
                key={option.value}
                type='button'
                aria-pressed={scope === option.value}
                onClick={() => onScopeChange(option.value)}
                className={cn(
                  'rounded-full px-2.5 py-1 text-xs font-medium transition-colors',
                  scope === option.value
                    ? 'bg-primary text-primary-foreground'
                    : 'bg-muted text-muted-foreground hover:text-foreground'
                )}
              >
                {tText(option.label)}
              </button>
            ))}
          </div>
        ) : (
          <span className='text-muted-foreground flex min-w-0 items-center gap-1 text-xs'>
            <MapPinIcon aria-hidden='true' className='size-3.5 shrink-0' />
            <span className='truncate'>
              {t('Follows account province · {location}', { location: location ?? t('No province set') })}
            </span>
          </span>
        )}

        {activeKind === 'news' && (scope === 'local' || (scope === 'all' && Boolean(location))) ? (
          <span className='text-muted-foreground flex min-w-0 items-center gap-1 text-xs'>
            <MapPinIcon aria-hidden='true' className='size-3.5 shrink-0' />
            <span className='truncate'>
              {scope === 'local' ? t('Local edition · {location}', { location: location ?? t('No province set') }) : t('Includes local · {location}', { location: location ?? '' })}
            </span>
          </span>
        ) : null}
      </div>
      ) : null}

      <TabsContent value={activeKind} className='min-h-0 flex-1'>
        <ScrollArea className='h-full'>
          <div className='px-4 py-3 md:px-5'>
            {activeKind === 'url' ? (
              <div className='flex flex-col gap-4'>
                <div className='flex flex-col gap-2 sm:flex-row'>
                  <div className='relative min-w-0 grow'>
                    <LinkSimpleIcon aria-hidden='true' className='text-muted-foreground pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2' />
                    <Input
                      type='url'
                      value={urlInput}
                      onChange={(event) => {
                        setUrlInput(event.target.value)
                        setUrlError(null)
                      }}
                      onKeyDown={(event) => {
                        if (event.key === 'Enter' && !scrapingUrl) {
                          event.preventDefault()
                          void scrapeUrl()
                        }
                      }}
                      placeholder={t('Paste an article or social post URL to use as reference')}
                      className='h-10 pl-9 text-sm'
                      disabled={scrapingUrl}
                      aria-label={t('Reference URL')}
                      aria-invalid={urlError !== null}
                    />
                  </div>
                  <Button type='button' className='h-10 shrink-0' disabled={scrapingUrl} onClick={() => void scrapeUrl()}>
                    {scrapingUrl ? <SpinnerGapIcon aria-hidden='true' className='animate-spin' /> : null}
                    {scrapingUrl ? t('Scraping…') : t('Scrape URL')}
                  </Button>
                </div>

                {urlError !== null ? <p role='alert' className='text-destructive text-sm'>{urlError}</p> : null}

                {scrapedItem !== null ? (
                  <div className='max-w-xs'>
                    <ReferenceCard
                      title={scrapedItem.title}
                      source={scrapedItem.source}
                      ago={scrapedItem.publishedAt ? relativeTime(scrapedItem.publishedAt) : ''}
                      imageUrl={scrapedItem.imageUrl}
                      url={scrapedItem.url}
                      quality={null}
                      active={scrapedItem.id === selectedId}
                      kind='url'
                      isVideo={false}
                      onSelect={() => onSelect({ kind: 'url', id: scrapedItem.id, scraped: scrapedItem })}
                    />
                  </div>
                ) : (
                  <SimediaEmptyState
                    icon={<LinkSimpleIcon aria-hidden='true' className='size-5' />}
                    title={t('Scrape any article or post link')}
                    description={t('Paste a public URL above and press Scrape URL to load its headline, summary, and image.')}
                  />
                )}
              </div>
            ) : items.length === 0 ? (
              <SimediaEmptyState
                icon={<NewspaperIcon aria-hidden='true' className='size-5' />}
                title={localMissing ? t('No province set for this account') : emptyTitle}
                description={localMissing ? t('Finish the account setup first: the local edition follows its province.') : emptyDescription}
              />
            ) : (
              <ul className='grid grid-cols-2 gap-3 md:grid-cols-4' aria-label={t('Available {kind}', { kind: activeKind === 'news' ? t('articles') : t('posts') })}>
                {items.map((item) => (
                  <li key={item.id} className='min-w-0'>
                    <ReferenceCard
                      title={item.title}
                      source={item.source}
                      ago={item.ago}
                      imageUrl={item.imageUrl}
                      url={item.url}
                      quality={item.quality}
                      active={item.id === selectedId}
                      kind={activeKind}
                      isVideo={item.isVideo}
                      onSelect={() => onSelect({ kind: activeKind, id: item.id })}
                    />
                  </li>
                ))}
              </ul>
            )}
          </div>
        </ScrollArea>
      </TabsContent>
    </Tabs>
  )
}

export default CreatePickDialog
