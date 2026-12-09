import { useState } from 'react'

import {
  ArrowsClockwiseIcon,
  CaretDownIcon,
  FunnelIcon,
  InstagramLogoIcon,
  LinkSimpleIcon,
  MapPinIcon,
  NewspaperIcon,
  SpinnerGapIcon,
  TrayIcon,
  XIcon
} from '@phosphor-icons/react'
import { toast } from 'sonner'

import { apiHeaders } from '@/lib/http'
import { refreshReferenceFeed } from '@/lib/reference-refresh'

import { AccountAvatar } from '@/components/simedia/accounts/AccountAvatar'
import { ImageStylePopover } from '@/components/simedia/create/ImageStylePicker'
import { ReferenceCard } from '@/components/simedia/reference/ReferenceCard'
import { SimediaEmptyState } from '@/components/simedia/SimediaUi'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover'
import { ScrollArea } from '@/components/ui/scroll-area'
import { useLocale } from '@/components/LocaleProvider'
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs'
import { MAX_SLIDES, clampSlideCount } from '@/lib/ai-process'
import { relativeTime } from '@/lib/relative-time'
import { cn } from '@/lib/utils'
import type { InstagramAccount, InstagramPost, NewsItem } from '@/types/narvia-types'
import type { ReferenceKind, ScrapedReference, WizardReference } from '@/types/wizard'

export const CONTENT_BANK_ACCOUNT_ID = '__content_bank__'

export type DraftAssignment = {
  accountId: string
  reference: NonNullable<WizardReference>
}

export const referenceKey = (ref: NonNullable<WizardReference>): string => `${ref.kind}:${ref.id}`

export const assignmentKey = (accountId: string, ref: NonNullable<WizardReference>): string =>
  `${accountId}::${referenceKey(ref)}`

export const MAX_BATCH_POSTS = 20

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
    source: item.scope === 'local' && item.category ? `${item.category} · ${item.source}` : item.source,
    ago: relativeTime(item.publishedAt),
    imageUrl: item.imageUrl,
    url: item.url,
    quality: null,
    isVideo: false
  }))

const postItems = (posts: InstagramPost[], location: string | null, allowAll = false): PickItem[] => {
  if (!allowAll && !location) {
    return []
  }

  return posts
    .filter((post) => allowAll || post.location === location)
    // A Reels row without a video URL can only seed a cover image; do not offer it as a Reel.
    .filter((post) => post.type !== 'Reels' || Boolean(post.video_url))
    .map((post) => ({
      id: String(post.id),
      title: post.headline,
      source: `${post.location ? `${post.location} · ` : ''}${post.type === 'Reels' ? 'Reels · ' : ''}${post.handle ?? 'Instagram'} · ${post.likes + post.comments} ${typeof window !== 'undefined' && window.localStorage.getItem('simedia.locale') === 'id' ? 'interaksi' : 'interactions'}`,
      ago: post.published_at === null ? '' : relativeTime(post.published_at),
      imageUrl: post.preview_urls[0] ?? post.image_urls[0] ?? null,
      url: post.short_code ? `https://www.instagram.com/p/${post.short_code}/` : null,
      quality: post.usable === true ? 'good' : post.usable === false ? 'poor' : null,
      isVideo: post.type === 'Reels'
    }))
}

export type ArticleScopeFilter = 'all' | 'national' | 'local'

const SCOPE_FILTERS: { value: ArticleScopeFilter; label: string }[] = [
  { value: 'all', label: 'All' },
  { value: 'national', label: 'National' },
  { value: 'local', label: 'Local' }
]

/**
 * Reference step: articles, Instagram posts, and scraped links with per-account location targeting
 * and a live summary popover of all selected account-reference pairs.
 */
export const CreatePickDialog = ({
  kind,
  scope,
  selectedAccounts,
  contentBank = false,
  news,
  posts,
  assignments,
  slideCount,
  imageStyle,
  showImageStyle = true,
  onSlideCountChange,
  onImageStyleChange,
  onKindChange,
  onToggleAssignment,
  onRemoveAssignment,
  onClearAssignments,
  onScopeChange,
  onRefreshed
}: {
  kind: ReferenceKind | null
  scope: ArticleScopeFilter
  selectedAccounts: InstagramAccount[]
  contentBank?: boolean
  news: NewsItem[]
  posts: InstagramPost[]
  assignments: DraftAssignment[]
  slideCount: number
  /** The style every slide starts from; the media tab can override it per slide later. */
  imageStyle: string
  /** Hidden when the operator chose Google Images instead of AI-generated artwork. */
  showImageStyle?: boolean
  onSlideCountChange: (count: number) => void
  onImageStyleChange: (value: string) => void
  onKindChange: (kind: ReferenceKind) => void
  onToggleAssignment: (accountIds: string[], reference: NonNullable<WizardReference>) => void
  onRemoveAssignment: (accountId: string, reference: NonNullable<WizardReference>) => void
  onClearAssignments: () => void
  onScopeChange: (scope: ArticleScopeFilter) => void
  onRefreshed?: () => void
}) => {
  const { t, tText } = useLocale()
  const [refreshing, setRefreshing] = useState(false)
  const [urlInput, setUrlInput] = useState('')
  const [scrapingUrl, setScrapingUrl] = useState(false)
  const [urlError, setUrlError] = useState<string | null>(null)
  const [scrapedItems, setScrapedItems] = useState<ScrapedReference[]>(() => {
    const seen = new Set<string>()
    const initial: ScrapedReference[] = []

    for (const entry of assignments) {
      if (entry.reference.kind === 'url' && !seen.has(entry.reference.scraped.id)) {
        seen.add(entry.reference.scraped.id)
        initial.push(entry.reference.scraped)
      }
    }

    return initial
  })
  const [targetChoice, setTargetChoice] = useState<string | 'all'>(() =>
    selectedAccounts.length > 1 ? 'all' : (selectedAccounts[0]?.id ?? 'all')
  )

  const activeKind = kind ?? 'news'
  const isLocationScoped = !contentBank && (activeKind === 'instagram' || (activeKind === 'news' && scope === 'local'))
  const allowAllTarget = !contentBank && selectedAccounts.length > 1 && !isLocationScoped

  const effectiveTargetId: string | 'all' = (() => {
    if (contentBank) {
      return CONTENT_BANK_ACCOUNT_ID
    }

    if (selectedAccounts.length === 0) {
      return 'all'
    }

    if (selectedAccounts.length === 1) {
      return selectedAccounts[0].id
    }

    if (targetChoice === 'all') {
      return allowAllTarget ? 'all' : selectedAccounts[0].id
    }

    return selectedAccounts.some((account) => account.id === targetChoice)
      ? targetChoice
      : allowAllTarget
        ? 'all'
        : selectedAccounts[0].id
  })()

  const focusedAccount =
    contentBank
      ? null
      : effectiveTargetId === 'all'
        ? (selectedAccounts[0] ?? null)
        : (selectedAccounts.find((account) => account.id === effectiveTargetId) ?? selectedAccounts[0] ?? null)
  const targetAccountIds =
    contentBank
      ? [CONTENT_BANK_ACCOUNT_ID]
      : effectiveTargetId === 'all'
        ? selectedAccounts.map((account) => account.id)
        : [effectiveTargetId]

  const allLocations = [
    ...new Set(
      selectedAccounts
        .map((account) => account.location?.trim())
        .filter((loc): loc is string => Boolean(loc))
    )
  ]
  const focusedLocation = focusedAccount?.location?.trim() || null
  const locationSet = new Set(effectiveTargetId === 'all' ? allLocations : focusedLocation ? [focusedLocation] : [])
  const localMissing = !contentBank && activeKind === 'news' && scope === 'local' && !focusedLocation

  const assignmentSet = new Set(assignments.map((entry) => assignmentKey(entry.accountId, entry.reference)))

  const isReferenceActive = (ref: NonNullable<WizardReference>): boolean =>
    targetAccountIds.length > 0 && targetAccountIds.every((id) => assignmentSet.has(assignmentKey(id, ref)))

  const toggleWithLimit = (ref: NonNullable<WizardReference>) => {
    const alreadyAll = isReferenceActive(ref)

    if (!alreadyAll) {
      const additions = targetAccountIds.filter((id) => !assignmentSet.has(assignmentKey(id, ref))).length

      if (assignments.length + additions > MAX_BATCH_POSTS) {
        toast.error(t('Maximum {max} posts per batch.', { max: MAX_BATCH_POSTS }))

        return
      }
    }

    onToggleAssignment(targetAccountIds, ref)
  }

  const newsForScope = (() => {
    const matched = news.filter((item) => {
      if (contentBank) {
        return scope === 'all' || item.scope === scope
      }

      if (scope === 'all') {
        return item.scope === 'national' || (item.scope === 'local' && item.category !== null && locationSet.has(item.category))
      }

      if (item.scope !== scope) {
        return false
      }

      return scope === 'national' || (item.category !== null && locationSet.has(item.category))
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
  const instagram = postItems(posts, focusedLocation, contentBank)
  const items = activeKind === 'news' ? articles : instagram

  const emptyTitle = activeKind === 'news'
    ? (scope === 'all' ? t('No articles yet') : t('No {scope} articles yet', { scope: tText(scope) }))
    : contentBank
      ? t('No Instagram posts yet')
      : focusedLocation
        ? t('No posts from {location} yet', { location: focusedLocation })
        : t('No province set for this account')
  const emptyDescription = activeKind === 'news'
    ? t('Press Refresh or switch the filter.')
    : contentBank
      ? t('Switch to Articles or paste a Link / URL to generate Content Bank drafts.')
      : focusedLocation
        ? t('Press Refresh to search Instagram for posts about {location}.', { location: focusedLocation })
        : t('Finish the account setup first: reference posts follow its province.')

  const describeReference = (ref: NonNullable<WizardReference>): { title: string; badge: string } => {
    if (ref.kind === 'url') {
      return { title: ref.scraped.title, badge: t('Link / URL') }
    }

    if (ref.kind === 'news') {
      const found = news.find((item) => String(item.id) === ref.id)

      return {
        title: found?.title ?? `#${ref.id}`,
        badge: found?.scope === 'local' ? (found.category ?? t('Local')) : t('National')
      }
    }

    const found = posts.find((post) => String(post.id) === ref.id)

    return {
      title: found?.headline ?? `#${ref.id}`,
      badge: found?.location ? `IG · ${found.location}` : 'Instagram'
    }
  }

  const refresh = async () => {
    setRefreshing(true)
    const isPost = activeKind === 'instagram'

    try {
      const result = await refreshReferenceFeed({
        kind: isPost ? 'instagram' : 'news',
        endpoint: isPost ? '/api/v1/instagram-posts/refresh' : '/api/v1/news/refresh',
        scope,
        location: focusedLocation,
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
          image_urls?: string[]
          video_url?: string | null
          media_items?: { type: 'image' | 'video'; url: string; cover_url: string | null }[]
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

      setScrapedItems((current) =>
        current.some((entry) => entry.id === scraped.id) ? current : [scraped, ...current]
      )
      setUrlInput('')

      const ref: NonNullable<WizardReference> = { kind: 'url', id: scraped.id, scraped }
      if (!isReferenceActive(ref)) {
        toggleWithLimit(ref)
      }
    } catch (caught) {
      const message = caught instanceof Error ? caught.message : t('The link could not be scraped.')
      setUrlError(message)
      toast.error(message)
    } finally {
      setScrapingUrl(false)
    }
  }

  const selectedSummaryControl = assignments.length > 0 ? (
    <div className='flex items-center gap-1.5'>
      <Popover>
        <PopoverTrigger
          render={
            <button
              type='button'
              className='bg-primary/10 text-primary hover:bg-primary/15 inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-medium tabular-nums transition-colors'
            />
          }
        >
          <span>{t('{count} selected', { count: assignments.length })}</span>
          <CaretDownIcon aria-hidden='true' className='size-3' weight='bold' />
        </PopoverTrigger>
        <PopoverContent align='end' className='w-80 p-0'>
          <div className='border-border flex items-center justify-between border-b px-3 py-2'>
            <span className='text-foreground text-xs font-semibold'>
              {t('Selected sources ({count})', { count: assignments.length })}
            </span>
            <Button
              type='button'
              variant='ghost'
              size='sm'
              className='text-muted-foreground h-6 px-1.5 text-xs'
              onClick={onClearAssignments}
            >
              {t('Clear')}
            </Button>
          </div>
          <ScrollArea className='[&_[data-slot=scroll-area-viewport]]:max-h-72'>
            <div className='flex flex-col divide-y divide-border pr-2.5'>
              {(() => {
                const bankItems = assignments.filter((entry) => entry.accountId === CONTENT_BANK_ACCOUNT_ID)

                if (bankItems.length === 0) {
                  return null
                }

                return (
                  <div className='flex flex-col gap-1.5 p-3'>
                    <div className='flex items-center gap-2'>
                      <span
                        aria-hidden='true'
                        className='bg-muted text-foreground flex size-5 shrink-0 items-center justify-center rounded-full'
                      >
                        <TrayIcon className='size-3' />
                      </span>
                      <span className='text-foreground min-w-0 flex-1 truncate text-xs font-semibold'>
                        {t('Content Bank (No account)')}
                      </span>
                    </div>
                    <ul className='flex flex-col gap-1'>
                      {bankItems.map((entry) => {
                        const info = describeReference(entry.reference)

                        return (
                          <li
                            key={assignmentKey(entry.accountId, entry.reference)}
                            className='bg-muted/50 flex items-start gap-2 rounded-md px-2 py-1.5'
                          >
                            <div className='flex min-w-0 flex-1 flex-col gap-0.5'>
                              <span className='text-muted-foreground text-[10px] font-medium uppercase tracking-wide'>
                                {info.badge}
                              </span>
                              <span className='text-foreground line-clamp-2 text-xs leading-snug'>
                                {info.title}
                              </span>
                            </div>
                            <button
                              type='button'
                              aria-label={t('Remove')}
                              className='text-muted-foreground hover:text-destructive shrink-0 rounded p-0.5 transition-colors'
                              onClick={() => onRemoveAssignment(entry.accountId, entry.reference)}
                            >
                              <XIcon aria-hidden='true' className='size-3.5' />
                            </button>
                          </li>
                        )
                      })}
                    </ul>
                  </div>
                )
              })()}

              {selectedAccounts.map((account) => {
                const accountItems = assignments.filter((entry) => entry.accountId === account.id)

                if (accountItems.length === 0) {
                  return null
                }

                return (
                  <div key={account.id} className='flex flex-col gap-1.5 p-3'>
                    <div className='flex items-center gap-2'>
                      <AccountAvatar src={account.profile_picture_url} className='size-5 shrink-0' />
                      <span className='text-foreground min-w-0 flex-1 truncate text-xs font-semibold'>
                        {account.handle}
                      </span>
                      {account.location ? (
                        <span className='text-muted-foreground shrink-0 text-[11px]'>{account.location}</span>
                      ) : null}
                    </div>
                    <ul className='flex flex-col gap-1'>
                      {accountItems.map((entry) => {
                        const info = describeReference(entry.reference)

                        return (
                          <li
                            key={assignmentKey(entry.accountId, entry.reference)}
                            className='bg-muted/50 flex items-start gap-2 rounded-md px-2 py-1.5'
                          >
                            <div className='flex min-w-0 flex-1 flex-col gap-0.5'>
                              <span className='text-muted-foreground text-[10px] font-medium uppercase tracking-wide'>
                                {info.badge}
                              </span>
                              <span className='text-foreground line-clamp-2 text-xs leading-snug'>
                                {info.title}
                              </span>
                            </div>
                            <button
                              type='button'
                              aria-label={t('Remove')}
                              className='text-muted-foreground hover:text-destructive shrink-0 rounded p-0.5 transition-colors'
                              onClick={() => onRemoveAssignment(entry.accountId, entry.reference)}
                            >
                              <XIcon aria-hidden='true' className='size-3.5' />
                            </button>
                          </li>
                        )
                      })}
                    </ul>
                  </div>
                )
              })}
            </div>
          </ScrollArea>
        </PopoverContent>
      </Popover>

      <Button type='button' variant='ghost' size='sm' className='text-muted-foreground h-6 px-1.5 text-xs' onClick={onClearAssignments}>
        {t('Clear')}
      </Button>
    </div>
  ) : null

  const showAccountStrip = !contentBank && (selectedAccounts.length > 1 || isLocationScoped)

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
        <div className='border-border flex min-h-11 shrink-0 flex-wrap items-center justify-between gap-2 border-b px-4 py-1.5 md:px-5'>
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
              {contentBank ? (
                <>
                  <TrayIcon aria-hidden='true' className='size-3.5 shrink-0' />
                  <span className='truncate'>{t('Content Bank · All provinces')}</span>
                </>
              ) : (
                <>
                  <MapPinIcon aria-hidden='true' className='size-3.5 shrink-0' />
                  <span className='truncate'>
                    {t('Follows account province · {location}', { location: focusedLocation ?? t('No province set') })}
                  </span>
                </>
              )}
            </span>
          )}

          <div className='ml-auto flex items-center gap-2'>
            {activeKind === 'news' && contentBank ? (
              <span className='text-muted-foreground hidden min-w-0 items-center gap-1 text-xs sm:flex'>
                <TrayIcon aria-hidden='true' className='size-3.5 shrink-0' />
                <span className='max-w-52 truncate'>{t('Content Bank · No account')}</span>
              </span>
            ) : activeKind === 'news' && (scope === 'local' || (scope === 'all' && Boolean(focusedLocation))) ? (
              <span className='text-muted-foreground hidden min-w-0 items-center gap-1 text-xs sm:flex'>
                <MapPinIcon aria-hidden='true' className='size-3.5 shrink-0' />
                <span className='max-w-52 truncate'>
                  {scope === 'local'
                    ? t('Local edition · {location}', { location: focusedLocation ?? t('No province set') })
                    : t('Includes local · {location}', {
                        location: effectiveTargetId === 'all' ? allLocations.join(', ') : (focusedLocation ?? '')
                      })}
                </span>
              </span>
            ) : null}

            {selectedSummaryControl}
          </div>
        </div>
      ) : selectedSummaryControl ? (
        <div className='border-border flex min-h-10 shrink-0 items-center justify-end border-b px-4 py-1 md:px-5'>
          {selectedSummaryControl}
        </div>
      ) : null}

      {showAccountStrip && selectedAccounts.length > 0 ? (
        <div className='border-border bg-muted/25 flex shrink-0 items-center gap-2 border-b px-4 py-1.5 md:px-5'>
          <span className='text-muted-foreground shrink-0 text-xs font-medium'>
            {t('Picking for:')}
          </span>
          <ScrollArea orientation='horizontal' className='min-w-0 flex-1'>
            <div className='flex w-max items-center gap-1.5 pb-1.5'>
              {allowAllTarget ? (
                <button
                  type='button'
                  aria-pressed={effectiveTargetId === 'all'}
                  onClick={() => setTargetChoice('all')}
                  className={cn(
                    'inline-flex shrink-0 items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs font-medium transition-colors',
                    effectiveTargetId === 'all'
                      ? 'border-primary bg-primary text-primary-foreground'
                      : 'border-border bg-background text-muted-foreground hover:text-foreground'
                  )}
                >
                  <span>{t('All accounts')}</span>
                  <span className='opacity-75 tabular-nums'>({selectedAccounts.length})</span>
                </button>
              ) : null}

              {selectedAccounts.map((account) => {
                const active = effectiveTargetId === account.id
                const count = assignments.filter((entry) => entry.accountId === account.id).length

                return (
                  <button
                    key={account.id}
                    type='button'
                    aria-pressed={active}
                    onClick={() => setTargetChoice(account.id)}
                    className={cn(
                      'inline-flex shrink-0 items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs font-medium transition-colors',
                      active
                        ? 'border-primary bg-primary text-primary-foreground'
                        : 'border-border bg-background text-muted-foreground hover:text-foreground'
                    )}
                  >
                    <AccountAvatar src={account.profile_picture_url} className='size-4' />
                    <span className='max-w-36 truncate'>{account.handle}</span>
                    {account.location ? (
                      <span className={cn('text-[11px]', active ? 'opacity-80' : 'text-muted-foreground')}>
                        · {account.location}
                      </span>
                    ) : null}
                    {count > 0 ? (
                      <span
                        className={cn(
                          'rounded-full px-1.5 text-[10px] font-semibold tabular-nums',
                          active ? 'bg-primary-foreground/20 text-primary-foreground' : 'bg-primary/10 text-primary'
                        )}
                      >
                        {count}
                      </span>
                    ) : null}
                  </button>
                )
              })}
            </div>
          </ScrollArea>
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

                {scrapedItems.length > 0 ? (
                  <ul className='grid grid-cols-2 gap-3 md:grid-cols-4'>
                    {scrapedItems.map((scraped) => {
                      const ref: NonNullable<WizardReference> = { kind: 'url', id: scraped.id, scraped }

                      return (
                        <li key={scraped.id} className='min-w-0'>
                          <ReferenceCard
                            title={scraped.title}
                            source={scraped.source}
                            ago={scraped.publishedAt ? relativeTime(scraped.publishedAt) : ''}
                            imageUrl={scraped.imageUrl}
                            url={scraped.url}
                            quality={null}
                            active={isReferenceActive(ref)}
                            kind='url'
                            isVideo={Boolean(scraped.videoUrl)}
                            onSelect={() => toggleWithLimit(ref)}
                          />
                        </li>
                      )
                    })}
                  </ul>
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
                {items.map((item) => {
                  const ref: NonNullable<WizardReference> = { kind: activeKind, id: item.id }

                  return (
                    <li key={item.id} className='min-w-0'>
                      <ReferenceCard
                        title={item.title}
                        source={item.source}
                        ago={item.ago}
                        imageUrl={item.imageUrl}
                        url={item.url}
                        quality={item.quality}
                        active={isReferenceActive(ref)}
                        kind={activeKind}
                        isVideo={item.isVideo}
                        onSelect={() => toggleWithLimit(ref)}
                      />
                    </li>
                  )
                })}
              </ul>
            )}
          </div>
        </ScrollArea>
      </TabsContent>
    </Tabs>
  )
}

export default CreatePickDialog
