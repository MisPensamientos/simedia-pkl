import { useState } from 'react'

import { ArrowsClockwiseIcon, FunnelIcon, InstagramLogoIcon, MapPinIcon, NewspaperIcon } from '@phosphor-icons/react'
import { toast } from 'sonner'

import { ImageStylePopover } from '@/components/simedia/create/ImageStylePicker'
import { ReferenceCard } from '@/components/simedia/reference/ReferenceCard'
import { SimediaEmptyState } from '@/components/simedia/SimediaUi'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { ScrollArea } from '@/components/ui/scroll-area'
import { useLocale } from '@/components/LocaleProvider'
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs'
import { MAX_SLIDES, clampSlideCount } from '@/lib/ai-process'
import { apiHeaders } from '@/lib/http'
import { relativeTime } from '@/lib/relative-time'
import { cn } from '@/lib/utils'
import type { InstagramPost, NewsItem } from '@/types/narvia-types'
import type { ReferenceKind, WizardReference } from '@/types/wizard'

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
  onSlideCountChange: (count: number) => void
  onImageStyleChange: (value: string) => void
  onKindChange: (kind: ReferenceKind) => void
  onSelect: (reference: WizardReference) => void
  onScopeChange: (scope: ArticleScopeFilter) => void
  onRefreshed?: () => void
}) => {
  const { t, tText } = useLocale()
  const [refreshing, setRefreshing] = useState(false)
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
      const response = await fetch(isPost ? '/api/v1/instagram-posts/refresh' : '/api/v1/news/refresh', {
        method: 'POST',
        headers: apiHeaders(),
        body: isPost
          ? JSON.stringify({ force: true, ...(location ? { location, async: true } : {}) })
          : scope === 'local' && location
            ? JSON.stringify({ location })
            : scope === 'national'
              ? JSON.stringify({ scope: 'national' })
              : undefined
      })

      if (!response.ok) {
        const payload = (await response.json().catch(() => null)) as {
          message?: string
          errors?: Record<string, string[]>
        } | null

        throw new Error(
          response.status === 429
            ? t('Refreshed too often. Wait a minute and try again.')
            : (Object.values(payload?.errors ?? {})[0]?.[0] ??
              payload?.message ??
              `The list could not be refreshed (HTTP ${response.status}).`)
        )
      }

      if (isPost && response.status === 202) {
        const queued = (await response.json()) as { data: { status_url: string } }
        const deadline = Date.now() + 120_000

        while (Date.now() < deadline) {
          await new Promise((resolve) => window.setTimeout(resolve, 1_500))
          const statusResponse = await fetch(queued.data.status_url, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
          })

          if (!statusResponse.ok) {
            throw new Error(`The refresh status could not be read (HTTP ${statusResponse.status}).`)
          }

          const { data: status } = (await statusResponse.json()) as {
            data: { status: string; warning: string | null }
          }

          if (status.status === 'done') {
            if (status.warning) {
              toast.info(status.warning)
            }

            onRefreshed?.()

            return
          }

          if (status.status === 'failed') {
            throw new Error(status.warning ?? t('The refresh failed.'))
          }
        }

        throw new Error(t('The refresh is still running. Start the queue worker and try again.'))
      }

      const { data } = (await response.json()) as { data: { warnings?: string[] } }
      const warnings = data.warnings ?? []

      if (warnings.length > 0) {
        toast.info(warnings[0])
      }

      onRefreshed?.()
    } catch (caught) {
      toast.error(caught instanceof Error ? caught.message : t('The list could not be refreshed.'))
    } finally {
      setRefreshing(false)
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
        </TabsList>

        <div className='ml-auto flex items-center gap-2'>
          <ImageStylePopover value={imageStyle} onChange={onImageStyleChange} align='end' />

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

          <Button type='button' variant='ghost' size='sm' className='h-8 gap-1.5 px-2 text-sm' disabled={refreshing} onClick={() => void refresh()}>
            <ArrowsClockwiseIcon aria-hidden='true' className={cn('size-4', refreshing && 'animate-spin motion-reduce:animate-none')} />
            {refreshing ? t('Refreshing…') : t('Refresh')}
          </Button>
        </div>
      </div>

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

      <TabsContent value={activeKind} className='min-h-0 flex-1'>
        <ScrollArea className='h-full'>
          <div className='px-4 py-3 md:px-5'>
            {items.length === 0 ? (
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
