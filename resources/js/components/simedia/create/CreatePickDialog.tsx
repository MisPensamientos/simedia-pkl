import { useEffect, useRef, useState } from 'react'

import {
  ArrowSquareOutIcon,
  ArrowsClockwiseIcon,
  CaretLeftIcon,
  CaretRightIcon,
  CheckCircleIcon,
  CheckIcon,
  InfoIcon,
  MapPinIcon,
  NewspaperIcon,
  WarningCircleIcon
} from '@phosphor-icons/react'

import { SimediaEmptyState } from '@/components/simedia/SimediaUi'
import { Button } from '@/components/ui/button'
import { relativeTime } from '@/lib/relative-time'
import { cn } from '@/lib/utils'
import type { InstagramPost, NewsItem } from '@/types/narvia-types'
import type { WizardReference } from '@/types/wizard'
import type { ReferenceKind } from '@/components/simedia/create/CreateSourceDialog'

type PickItem = {
  id: string
  title: string
  /** Who published it: the newsroom or the account handle. */
  source: string
  /** Time since publication, in words. */
  ago: string
  imageUrl: string | null
  /** The publisher's page, opened in a new tab; null when the row has no public link. */
  url: string | null
  /** Classifier verdict for a reference post; news carries none. */
  quality: 'good' | 'poor' | null
}

const newsItems = (news: NewsItem[]): PickItem[] =>
  news.map((item) => ({
    id: String(item.id),
    title: item.title,
    source: item.source,
    ago: relativeTime(item.publishedAt),
    imageUrl: item.imageUrl,
    url: item.url,
    quality: null
  }))

/**
 * Reference posts, narrowed to the account's own province.
 *
 * There is no national list: a post only means something for the place it was scraped from. A post
 * with no handle still shows its engagement, so the card is never blank.
 */
const postItems = (posts: InstagramPost[], location: string | null): PickItem[] =>
  posts
    .filter((post) => location !== null && post.location === location)
    .map((post) => ({
      id: String(post.id),
      title: post.headline,
      source: `${post.handle ?? 'Instagram'} · ${post.likes + post.comments} interactions`,
      ago: post.published_at === null ? '' : relativeTime(post.published_at),
      imageUrl: post.preview_urls[0] ?? post.image_urls[0] ?? null,
      url: post.short_code ? `https://www.instagram.com/p/${post.short_code}/` : null,
      quality: post.usable === true ? 'good' : post.usable === false ? 'poor' : null
    }))

const SCOPES: { value: 'national' | 'local'; label: string }[] = [
  { value: 'national', label: 'Nasional' },
  { value: 'local', label: 'Lokal' }
]

/**
 * How far the mask stays fully opaque before it starts fading, in px.
 *
 * Wider than the desktop gutter (20px) plus the phone one (16px), so the first card always starts
 * on opaque mask even with a pixel of DPR drift. Otherwise its clipped edge shows as a hard line.
 */
const FADE_GATE = 32

/** How long the soft part of the ramp is, in px. */
const FADE_RAMP = 64

/**
 * The strip's edge fade, as a mask value.
 *
 * A side that has nothing left past it gets no ramp at all, so a finished strip reads as finished.
 * The opaque gate in front of each ramp is what keeps a clipped card from showing through: the card
 * edge sits within the gutter, well inside the gate, so even a one-pixel drift is masked.
 */
const edgeMask = (atStart: boolean, atEnd: boolean): string => {
  const inner = FADE_GATE + FADE_RAMP
  const stops: string[] = ['black 0']

  if (!atStart) {
    stops.push('transparent 0', `black ${FADE_GATE}px`)
  }

  stops.push(`black calc(100% - ${inner}px)`)

  if (!atEnd) {
    stops.push(`black calc(100% - ${FADE_GATE}px)`, 'transparent 100%')
  }

  return `linear-gradient(to right, ${stops.join(', ')})`
}

/**
 * Reference step of the setup.
 *
 * Cards are posters: the picture is the card, and the headline sits on a dark scrim over its
 * bottom, the way the reference flow shows a story. They run in a scrolling strip so the dialog
 * height stays fixed, with small chevrons and a wheel that both move it. "Start from scratch" is a
 * full row, not a card, because it is not a reference.
 */
export const CreatePickDialog = ({
  kind,
  scope,
  location,
  news,
  posts,
  selectedId,
  onSelect,
  onScopeChange,
  onRefreshed
}: {
  kind: ReferenceKind
  scope: 'national' | 'local'
  /** The province the chosen account publishes from; a local edition only exists for it. */
  location: string | null
  news: NewsItem[]
  posts: InstagramPost[]
  /** The reference the setup already holds, so coming back to this step shows the current pick. */
  selectedId: string | null
  onSelect: (reference: WizardReference) => void
  /** Reported when the operator flips the scope radio; the page clears the pick it replaces. */
  onScopeChange: (scope: 'national' | 'local') => void
  /** Called after a refresh so the page can reload the new rows; the step stays open. */
  onRefreshed?: () => void
}) => {
  const [refreshing, setRefreshing] = useState(false)
  const [refreshError, setRefreshError] = useState<string | null>(null)
  const [refreshNotice, setRefreshNotice] = useState<string | null>(null)
  const [atStart, setAtStart] = useState(true)
  const [atEnd, setAtEnd] = useState(false)
  const strip = useRef<HTMLUListElement | null>(null)

  // Native scrolling, the same as the draft strip on the Content page: a horizontal wheel or a
  // swipe moves it, a vertical wheel leaves it to the dialog. A listener that took every wheel
  // tick and wrote `scrollLeft` itself made the strip feel stuck, so there is none.
  const syncEdges = (element: HTMLUListElement) => {
    const max = element.scrollWidth - element.clientWidth

    setAtStart(element.scrollLeft <= 1)
    setAtEnd(element.scrollLeft >= max - 1)
  }

  /** One card per press: the strip's own snap point decides where it lands. */
  const nudge = (direction: 1 | -1) => {
    const element = strip.current
    const card = element?.querySelector('li')

    if (!element || !card) {
      return
    }

    element.scrollBy({ left: direction * (card.offsetWidth + 12), behavior: 'smooth' })
  }


  // Articles keep the national/local choice the radio above makes. Posts have no scope radio: they
  // follow the account's province alone, because that is the place the refresh searched.
  const localMissing = kind === 'news' && scope === 'local' && !location
  const newsForScope = news.filter((item) => {
    if (item.scope !== scope) {
      return false
    }

    return scope === 'national' || item.category === location
  })
  const items = kind === 'news' ? newsItems(newsForScope) : postItems(posts, location)

  const noun = kind === 'news' ? 'article' : 'post'

  // A scope flip can leave fewer cards than before, so the edge flags are re-read after the list
  // changes rather than only on scroll.
  useEffect(() => {
    const element = strip.current

    if (!element) {
      return
    }

    const max = element.scrollWidth - element.clientWidth

    setAtStart(element.scrollLeft <= 1)
    setAtEnd(element.scrollLeft >= max - 1)
  }, [items.length])


  let emptyTitle = `No ${scope} ${noun}s yet`
  let emptyDescription = 'Switch the scope above, press Refresh, or start from scratch.'

  if (localMissing) {
    emptyTitle = 'No province set for this account'
    emptyDescription = 'Finish the account setup first: the local edition follows its province.'
  } else if (kind === 'news' && scope === 'local') {
    emptyTitle = `No stories from ${location} yet`
    emptyDescription = `The local edition follows ${location}. Switch the scope above, press Refresh, or start from scratch.`
  } else if (kind === 'instagram') {
    emptyTitle = location ? `No posts from ${location} yet` : 'No province set for this account'
    emptyDescription = location
      ? `Press Refresh to search Instagram for posts about ${location}.`
      : 'Finish the account setup first: reference posts follow its province.'
  }

  /**
   * Ask the server for fresh rows, then let the page reload the list underneath.
   *
   * Each source has its own endpoint: articles come from the publisher feeds, posts from the Apify
   * scrape of the account's province. The section stays open on purpose: the operator is in the
   * middle of choosing, and closing it would throw away the reference they were about to pick.
   */
  const refresh = async () => {
    setRefreshing(true)
    setRefreshError(null)
    setRefreshNotice(null)

    const isPost = kind === 'instagram'

    try {
      const response = await fetch(isPost ? '/api/v1/instagram-posts/refresh' : '/api/v1/news/refresh', {
        method: 'POST',
        headers: {
          Accept: 'application/json',
          'Content-Type': 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          'X-XSRF-TOKEN': decodeURIComponent(document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/)?.[1] ?? '')
        },
        // Pressing this button is the operator asking for fresh rows, so the server is told to spend
        // the Apify call even inside the freshness window. Opening the step costs nothing; only this
        // press does. The province narrows the work to the account being picked from.
        body: isPost
          ? JSON.stringify({
              force: true,
              ...(location ? { location, async: true } : {})
            })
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
            ? 'Refreshed too often. Wait a minute and try again.'
            : (Object.values(payload?.errors ?? {})[0]?.[0] ??
              payload?.message ??
              `The list could not be refreshed (HTTP ${response.status}).`)
        )
      }

      if (isPost && response.status === 202) {
        const queued = (await response.json()) as { data: { status_url: string } }
        const deadline = Date.now() + 60_000

        while (Date.now() < deadline) {
          await new Promise((resolve) => window.setTimeout(resolve, 1_500))

          const statusResponse = await fetch(queued.data.status_url, {
            headers: {
              Accept: 'application/json',
              'X-Requested-With': 'XMLHttpRequest'
            }
          })

          if (!statusResponse.ok) {
            throw new Error(`The refresh status could not be read (HTTP ${statusResponse.status}).`)
          }

          const { data: status } = (await statusResponse.json()) as {
            data: { status: string; warning: string | null }
          }

          if (status.status === 'done') {
            if (status.warning) {
              setRefreshNotice(status.warning)
            }

            onRefreshed?.()

            return
          }

          if (status.status === 'failed') {
            throw new Error(status.warning ?? 'The refresh failed.')
          }
        }

        throw new Error('The refresh is still running. Start the queue worker and try again.')
      }

      // Both sources answer the reason a refresh changed nothing; the notice is informational,
      // not a failed request.
      const { data } = (await response.json()) as { data: { warnings?: string[] } }

      const warnings = data.warnings ?? []

      if (warnings.length > 0) {
        setRefreshNotice(warnings[0])
      }

      onRefreshed?.()
    } catch (caught) {
      setRefreshError(caught instanceof Error ? caught.message : 'The list could not be refreshed.')
    } finally {
      setRefreshing(false)
    }
  }

  return (
    <div className='flex min-h-0 flex-1 flex-col'>
      <div className='border-border flex flex-wrap items-center justify-between gap-x-2 gap-y-1 border-b px-4 py-2 md:px-5'>
        {/* The scope lives here, beside the rows it filters. Flipping it only re-reads what the page
            already holds; only Refresh asks the server for new rows. */}
        {kind === 'news' ? (
          <fieldset className='flex min-w-0 items-center gap-3 text-sm md:gap-4'>
            <legend className='sr-only'>Scope</legend>
            {SCOPES.map((option) => (
              <label key={option.value} className='flex min-h-11 items-center gap-2 md:min-h-0'>
                <input
                  type='radio'
                  name='reference-scope'
                  value={option.value}
                  checked={scope === option.value}
                  onChange={() => onScopeChange(option.value)}
                  className='accent-primary size-4'
                />
                <span className={scope === option.value ? 'text-foreground' : 'text-muted-foreground'}>
                  {option.label}
                </span>
              </label>
            ))}
          </fieldset>
        ) : (
          <span className='text-muted-foreground min-w-0 truncate text-xs'>Follows the account province</span>
        )}

        {kind === 'news' && scope === 'local' ? (
          <span className='text-muted-foreground flex min-w-0 items-center gap-1 text-xs'>
            <MapPinIcon aria-hidden='true' className='size-3.5 shrink-0' />
            <span className='truncate'>Local edition · {location ?? 'No province set'}</span>
          </span>
        ) : null}

        <div className='ml-auto flex items-center gap-2'>
          <span className='text-muted-foreground hidden text-xs sm:inline'>
            {items.length} {noun}
            {items.length === 1 ? '' : 's'}
          </span>

          {/* There is no schedule for the news refresh, so this is the only way to ask for it.
              It reads the publishers now and re-renders the caller's list from the new rows. */}
          <Button
            type='button'
            variant='ghost'
            size='sm'
            className='h-8 gap-1.5 px-2 text-sm'
            disabled={refreshing}
            onClick={() => void refresh()}
          >
            <ArrowsClockwiseIcon
              aria-hidden='true'
              className={cn('size-4', refreshing && 'animate-spin motion-reduce:animate-none')}
            />
            {refreshing ? 'Refreshing…' : 'Refresh'}
          </Button>
        </div>
      </div>

      {items.length === 0 ? (
        <SimediaEmptyState
          icon={<NewspaperIcon aria-hidden='true' className='size-5' />}
          title={emptyTitle}
          description={emptyDescription}
        />
      ) : (
        // A phone gets a two-column grid that flows down the page: a horizontal strip hides most of
        // the list behind a gesture on a screen that has vertical room to spare. Desktop keeps the
        // strip, where the dialog is a fixed height and sideways is the only direction left. One
        // markup serves both — the `md:` rules restore the strip's flex row, widths and snap points.
        //
        // The horizontal gutter belongs to this wrapper, never to the scroll container: padding
        // inside one scrolls away with the cards, so the first card ended up flush against the clip
        // and a clipped edge showed through the fade.
        <div className='relative flex min-h-0 flex-1 flex-col px-4 py-3 md:block md:shrink-0 md:px-5 md:py-0'>
          <ul
            ref={(element) => {
              strip.current = element

              if (element) {
                syncEdges(element)
              }
            }}
            onScroll={(event) => syncEdges(event.currentTarget)}
            style={
              {
                // The mask is the strip's edge cue; on a phone the grid has no sideways edge to
                // fade, so the `md:` arbitrary property is what turns it on.
                '--strip-mask': edgeMask(atStart, atEnd)
              } as React.CSSProperties
            }
            // `scroll-pl-5` matches the wrapper's gutter so a snapped or focused card stops inside
            // it rather than under the edge. Scroll padding does not scroll, so it stays correct.
            className='no-scrollbar grid min-h-0 flex-1 grid-cols-2 content-start gap-3 overflow-y-auto md:flex md:snap-x md:snap-mandatory md:touch-pan-x md:flex-row md:gap-3 md:overflow-x-auto md:overflow-y-hidden md:scroll-pl-5 md:py-4 md:[mask-image:var(--strip-mask)] md:[-webkit-mask-image:var(--strip-mask)]'
            aria-label={`Available ${noun}s`}
          >
            {items.map((item) => {
              const active = item.id === selectedId
              const meta = [item.source, item.ago].filter(Boolean).join(' · ')

              return (
                <li key={item.id} className='relative min-w-0 md:w-[208px] md:shrink-0 md:snap-start'>
                  <button
                    type='button'
                    aria-pressed={active}
                    onClick={() => onSelect({ kind, id: item.id })}
                    className={cn(
                      // The selection ring is drawn *inside* the card, as an inset ring on a
                      // pseudo-element. `ring-2 ring-offset-2` drew it outside the card's box, so a
                      // selected card clipped at the strip's edge showed its ring as a hard line
                      // over the fade.
                      'focus-visible:ring-ring group relative block aspect-[3/4] w-full overflow-hidden rounded-lg text-left focus-visible:ring-2 focus-visible:outline-none',
                      active
                        ? 'ring-primary ring-2 ring-inset'
                        : 'ring-foreground/10 ring-1 ring-inset'
                    )}
                  >
                    {item.imageUrl ? (
                      <img
                        src={item.imageUrl}
                        alt=''
                        decoding='async'
                        className='absolute inset-0 size-full object-cover transition-transform duration-200 group-hover:scale-[1.02] motion-reduce:transition-none'
                      />
                    ) : (
                      <span className='bg-muted absolute inset-0 block' />
                    )}

                    {/* The poster scrim: white type over an arbitrary photo needs its own dark
                        ground, and it must not follow the app theme the way app chrome does. */}
                    <span
                      aria-hidden='true'
                      className='absolute inset-x-0 bottom-0 h-1/2 bg-[linear-gradient(to_top,var(--scrim),transparent)]'
                    />

                    <span className='absolute inset-x-0 bottom-0 flex flex-col gap-0.5 p-3'>
                      {item.quality ? (
                        <span className='mb-0.5 flex items-center gap-1.5 text-xs font-medium text-white'>
                          <span
                            className={cn(
                              'flex size-4 items-center justify-center rounded-full',
                              item.quality === 'good'
                                ? 'bg-brand text-brand-foreground'
                                : 'bg-destructive text-destructive-foreground'
                            )}
                          >
                            {item.quality === 'good' ? (
                              <CheckCircleIcon aria-hidden='true' className='size-3' weight='fill' />
                            ) : (
                              <WarningCircleIcon aria-hidden='true' className='size-3' weight='fill' />
                            )}
                          </span>
                          {item.quality === 'good' ? 'Good reference' : 'Not recommended'}
                        </span>
                      ) : null}

                      <span className='line-clamp-3 text-sm leading-5 font-semibold text-white'>{item.title}</span>
                      {meta ? (
                        <span className='truncate text-xs text-white/75'>{meta}</span>
                      ) : null}
                    </span>

                    {active ? (
                      <span className='bg-primary text-primary-foreground absolute top-2 right-2 flex size-6 items-center justify-center rounded-full'>
                        <CheckIcon aria-hidden='true' className='size-3.5' weight='bold' />
                      </span>
                    ) : null}
                  </button>

                  {item.url ? (
                    <a
                      href={item.url}
                      target='_blank'
                      rel='noopener noreferrer'
                      aria-label={kind === 'news' ? 'Open article in a new tab' : 'Open post on Instagram'}
                      className='bg-background text-foreground focus-visible:ring-ring absolute top-2 left-2 z-20 flex size-7 items-center justify-center rounded-md shadow-sm transition-colors hover:bg-muted focus-visible:ring-2 focus-visible:outline-none'
                    >
                      <ArrowSquareOutIcon aria-hidden='true' className='size-4' />
                    </a>
                  ) : null}
                </li>
              )
            })}
          </ul>

          {/* Small chevrons at the strip's edges, the same affordance the slide carousels use.
              They float over the cards rather than take a column, so the strip keeps its width.

              The ink is the surface's opposite, not white: an edge fades *towards* the dialog
              surface, so a white chevron on a white fade disappeared. Only one side is ever
              faded into view, so one colour serves both.

              They sit outside the masked box, so they never fade with the strip, and they are
              desktop-only: the phone layout is a grid that scrolls down, with no sideways edge. */}
          <button
            type='button'
            aria-label={`Previous ${noun}s`}
            disabled={atStart}
            onClick={() => nudge(-1)}
            className='text-foreground absolute top-1/2 left-1 z-20 hidden size-8 -translate-y-1/2 items-center justify-center rounded-full transition-opacity disabled:pointer-events-none disabled:opacity-0 md:flex'
          >
            <CaretLeftIcon aria-hidden='true' className='size-6' weight='bold' />
          </button>

          <button
            type='button'
            aria-label={`More ${noun}s`}
            disabled={atEnd}
            onClick={() => nudge(1)}
            className='text-foreground absolute top-1/2 right-1 z-20 hidden size-8 -translate-y-1/2 items-center justify-center rounded-full transition-opacity disabled:pointer-events-none disabled:opacity-0 md:flex'
          >
            <CaretRightIcon aria-hidden='true' className='size-6' weight='bold' />
          </button>
        </div>
      )}

      {refreshNotice ? (
        <p
          role='status'
          className='text-muted-foreground border-border flex items-start gap-1.5 border-t px-5 py-2 text-xs'
        >
          <InfoIcon aria-hidden='true' className='mt-0.5 size-3.5 shrink-0' />
          <span>{refreshNotice}</span>
        </p>
      ) : null}

      {refreshError ? (
        <p role='alert' className='text-destructive border-border shrink-0 border-t px-5 py-2 text-xs'>
          {refreshError}
        </p>
      ) : null}
    </div>
  )
}

export default CreatePickDialog
