import { useState } from 'react'

import { ArrowsClockwiseIcon, CheckIcon, DotsThreeVerticalIcon, NewspaperIcon } from '@phosphor-icons/react'

import { SimediaEmptyState } from '@/components/simedia/SimediaUi'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog'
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
}

const newsItems = (news: NewsItem[]): PickItem[] =>
  news.map((item) => ({
    id: String(item.id),
    title: item.title,
    source: item.source,
    ago: relativeTime(item.publishedAt),
    imageUrl: item.imageUrl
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
      imageUrl: post.image_urls[0] ?? null
    }))

/**
 * Reference picker, one dialog for both sources.
 *
 * Cards take the shape of a feed card — picture, headline, time since publication, then who
 * published it — because that is how the operator already recognises a story worth reusing. They
 * run in a scrolling strip so the dialog height stays fixed. "Start from scratch" is a full row,
 * not a card, because it is not a reference.
 */
export const CreatePickDialog = ({
  kind,
  scope,
  location,
  news,
  posts,
  onConfirm,
  onBack,
  onClose,
  onRefreshed
}: {
  kind: ReferenceKind
  scope: 'national' | 'local'
  /** The province the chosen account publishes from; a local edition only exists for it. */
  location: string | null
  news: NewsItem[]
  posts: InstagramPost[]
  onConfirm: (reference: WizardReference) => void
  onBack: () => void
  onClose: () => void
  /** Called after a refresh so the page can reload the new rows; the dialog stays open. */
  onRefreshed?: () => void
}) => {
  const [selectedId, setSelectedId] = useState<string | null>(null)
  const [refreshing, setRefreshing] = useState(false)
  const [refreshError, setRefreshError] = useState<string | null>(null)
  // Articles keep the national/local choice made one step earlier. Posts have no scope switch: they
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

  let emptyTitle = `No ${scope} ${noun}s yet`
  let emptyDescription = 'Choose the other scope in the previous step, or start from scratch.'

  if (localMissing) {
    emptyTitle = 'No province set for this account'
    emptyDescription = 'Finish the account setup first: the local edition follows its province.'
  } else if (kind === 'news' && scope === 'local') {
    emptyTitle = `No stories from ${location} yet`
    emptyDescription = `The local edition follows ${location}. Choose the other scope in the previous step, or start from scratch.`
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
   * scrape of the account's province. The dialog stays open on purpose: the operator is in the
   * middle of choosing, and closing it would throw away the reference they were about to pick.
   */
  const refresh = async () => {
    setRefreshing(true)
    setRefreshError(null)

    const isPost = kind === 'instagram'

    try {
      const response = await fetch(isPost ? '/api/v1/instagram-posts/refresh' : '/api/v1/news/refresh', {
        method: 'POST',
        headers: {
          Accept: 'application/json',
          'Content-Type': 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          'X-XSRF-TOKEN': decodeURIComponent(document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/)?.[1] ?? '')
        }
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

      if (isPost) {
        // A scrape that learned nothing answers its reason instead of an empty list, so the
        // operator does not read a quiet province as a broken button.
        const { data } = (await response.json()) as { data: { warnings: string[] } }

        if (data.warnings.length > 0) {
          setRefreshError(data.warnings[0])
        }
      }

      onRefreshed?.()
    } catch (caught) {
      setRefreshError(caught instanceof Error ? caught.message : 'The list could not be refreshed.')
    } finally {
      setRefreshing(false)
    }
  }

  return (
    <Dialog open disablePointerDismissal onOpenChange={(open) => !open && onClose()}>
      <DialogContent className='w-[770px]! max-w-[calc(100vw-2rem)]! max-h-[calc(100dvh-2rem)] gap-0 overflow-hidden p-0'>
        <div className='flex flex-col gap-1 px-5 pt-5 pb-4'>
          <DialogTitle className='font-heading text-2xl leading-8 font-semibold'>
            Pick {kind === 'news' ? 'an' : 'a'} {noun}
          </DialogTitle>
          <DialogDescription className='text-muted-foreground text-sm'>
            {kind === 'news'
              ? 'Choose the story this post will work from.'
              : 'Choose the post this draft will work from.'}
          </DialogDescription>
        </div>

        {items.length === 0 ? (
          <div className='border-border border-t'>
            <SimediaEmptyState
              icon={<NewspaperIcon aria-hidden='true' className='size-5' />}
              title={emptyTitle}
              description={emptyDescription}
            />
          </div>
        ) : (
          <ul
            // Scroll padding keeps the focus ring from eating the strip's left padding when Base UI
            // focuses the first card on open.
            className='no-scrollbar border-border flex scroll-pl-5 snap-x snap-mandatory gap-3 overflow-x-auto border-t px-5 py-4'
            aria-label={`Available ${noun}s`}
          >
            {items.map((item) => {
              const active = item.id === selectedId

              return (
                <li key={item.id} className='w-[208px] shrink-0 snap-start'>
                  <button
                    type='button'
                    aria-pressed={active}
                    onClick={() => setSelectedId(item.id)}
                    className={cn(
                      'focus-visible:ring-ring bg-card group flex h-full w-full flex-col overflow-hidden rounded-lg border text-left transition-colors focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:outline-none',
                      active ? 'border-ring' : 'border-border hover:border-ring/60'
                    )}
                  >
                    <span className='relative block'>
                      {item.imageUrl ? (
                        <img
                          src={item.imageUrl}
                          alt=''
                          decoding='async'
                          className='aspect-[4/3] w-full object-cover transition-opacity group-hover:opacity-95'
                        />
                      ) : (
                        <span className='bg-muted block aspect-[4/3] w-full' />
                      )}

                      {active ? (
                        <span className='bg-primary text-primary-foreground absolute top-1.5 right-1.5 flex size-5 items-center justify-center rounded-full'>
                          <CheckIcon aria-hidden='true' className='size-3' weight='bold' />
                        </span>
                      ) : null}
                    </span>

                    {/* Feed shape: headline, then the time and publisher pinned to the foot, so
                        cards with two-line and three-line headlines still line up. */}
                    <span className='flex flex-1 flex-col px-3 py-2.5'>
                      {/* Three lines are reserved even for a one-line headline: the time and the
                          publisher then sit on the same baseline in every card. */}
                      <span className='text-foreground line-clamp-3 min-h-[3.75rem] text-sm leading-5 font-medium'>
                        {item.title}
                      </span>

                      <span className='mt-auto flex flex-col gap-1.5'>
                        <span className='text-muted-foreground text-xs'>{item.ago}</span>

                        <span className='flex items-center gap-1.5'>
                          <span
                            aria-hidden='true'
                            className='bg-muted text-muted-foreground flex size-4 shrink-0 items-center justify-center rounded-full text-[9px] leading-none font-semibold'
                          >
                            {item.source.replace(/^@/, '').charAt(0).toUpperCase()}
                          </span>
                          <span className='text-foreground min-w-0 flex-1 truncate text-xs font-medium'>{item.source}</span>
                          <DotsThreeVerticalIcon aria-hidden='true' className='text-muted-foreground size-4 shrink-0' />
                        </span>
                      </span>
                    </span>
                  </button>
                </li>
              )
            })}
          </ul>
        )}

        {refreshError ? (
          <p role='alert' className='text-destructive border-border border-t px-5 py-2 text-xs'>
            {refreshError}
          </p>
        ) : null}

        <div className='border-border flex items-center justify-between border-t px-5 py-3'>
          <div className='flex items-center gap-1'>
            <Button type='button' variant='ghost' size='sm' className='h-8 px-2 text-sm' onClick={onBack}>
              Prev
            </Button>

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

          <div className='flex items-center gap-2'>
            <Button
              type='button'
              variant='ghost'
              size='sm'
              className='h-8 px-2 text-sm'
              onClick={() => onConfirm(null)}
            >
              Start from scratch
            </Button>

            <Button
              type='button'
              size='sm'
              className='h-8 px-3 text-sm font-semibold'
              disabled={!selectedId}
              onClick={() => selectedId && onConfirm({ kind, id: selectedId })}
            >
              Next
            </Button>
          </div>
        </div>
      </DialogContent>
    </Dialog>
  )
}

export default CreatePickDialog
