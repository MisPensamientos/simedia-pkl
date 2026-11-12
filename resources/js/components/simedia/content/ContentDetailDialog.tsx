import { useEffect, useState } from 'react'

import { router } from '@inertiajs/react'
import { toast } from 'sonner'

import {
  ArrowLeftIcon,
  ArrowRightIcon,
  ArrowsClockwiseIcon,
  FlipHorizontalIcon,
  ImageSquareIcon,
  InstagramLogoIcon,
  PlayCircleIcon,
  XIcon
} from '@phosphor-icons/react'

import CardFlip from '@/components/kokonutui/card-flip'
import ContentPreview from '@/components/simedia/content/ContentPreview'
import SlideDots from '@/components/simedia/SlideDots'
import SlideTrack from '@/components/simedia/SlideTrack'
import { Button } from '@/components/ui/button'
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog'
import { useSlideSwipe } from '@/hooks/use-slide-swipe'
import { formatCount } from '@/lib/analytics'
import { STATE_LABEL, slideUrls } from '@/lib/content-grid'
import { relativeTime } from '@/lib/relative-time'
import { cn } from '@/lib/utils'
import type { Content, ContentAspect, InstagramAccount, Publication } from '@/types/narvia-types'

/**
 * The detail is a flip card, not a panel beside a picture.
 *
 * A post is two-sided: the side the audience sees (the template canvas, the carousel) and the side
 * the operator writes (caption, hashtags, facts, performance). The dialog still owns Escape, focus
 * trapping and returning focus to the card that opened it, but its panel is transparent: the card
 * is the only surface, and a turn never exposes a frame behind it.
 *
 * The card turns horizontally, like a coin. A press anywhere on either face turns it over; buttons
 * and links keep their own click because the card ignores presses that start on them, so the slide
 * arrows, the Instagram link and the close button still act. With more than one slide the card's
 * horizontal drag takes the gesture from the carousel, and the arrows remain its way through slides.
 *
 * `stats` is optional: the Content page opens this card for its own sake, the Analytics page
 * brings the post's performance, and only then does the back face show it.
 *
 * shortcut: error state is unreachable without the API, add it with the fetch.
 */
export const ContentDetailDialog = ({
  content,
  publication,
  account,
  stats,
  onOpenChange
}: {
  content: Content | null
  publication: Publication | null
  account: InstagramAccount | null
  stats?: { likes: number; comments: number; views: number }
  onOpenChange: (open: boolean) => void
}) => {
  const [active, setActive] = useState(0)
  const [flipped, setFlipped] = useState(false)
  const [retrying, setRetrying] = useState(false)

  const slides = content ? slideUrls(content) : []
  const many = slides.length > 1
  // Inertia keeps this component mounted across ids, so a stale index must never outrun the new slides.
  const index = Math.min(active, Math.max(slides.length - 1, 0))
  const swipe = useSlideSwipe({ count: slides.length, index, onChange: setActive })

  // A new post starts face up on its cover: the detail is for looking at the post first.
  useEffect(() => {
    setActive(0)
    setFlipped(false)
  }, [content?.id])

  // Arrow keys move slides while the card is face up, but never while the reader is typing.
  useEffect(() => {
    if (!content || !many || flipped) {
      return
    }

    const onKeyDown = (event: KeyboardEvent) => {
      if (event.target instanceof HTMLElement && event.target.closest('input, textarea, select, [contenteditable="true"]')) {
        return
      }

      // A modified arrow is the browser's Back/Forward, not ours.
      if (event.metaKey || event.ctrlKey || event.altKey) {
        return
      }

      if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') {
        return
      }

      event.preventDefault()
      setActive((value) =>
        event.key === 'ArrowLeft' ? Math.max(0, value - 1) : Math.min(slides.length - 1, value + 1)
      )
    }

    window.addEventListener('keydown', onKeyDown)

    return () => window.removeEventListener('keydown', onKeyDown)
  }, [content, many, flipped, slides.length])

  if (!content) {
    return null
  }

  const version =
    content.versions?.find((entry) => entry.id === content.selected_version_id) ?? content.versions?.[0]
  const caption = version?.caption?.trim() ?? ''
  const opening = version?.supporting_text?.trim() ?? ''
  const handle = account?.handle ?? 'Unassigned'
  const stateLabel = publication ? STATE_LABEL[publication.state] : 'Draft'
  const size = cardSize(content.aspect)

  const retryPublication = async () => {
    setRetrying(true)

    try {
      const response = await fetch('/api/v1/contents/publish', {
        method: 'POST',
        headers: {
          Accept: 'application/json',
          'Content-Type': 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          // `(?:^|;\s*)` anchors the name so the logout cookie `XSRF-TOKEN-DELETED` is not read instead.
          'X-XSRF-TOKEN': decodeURIComponent(document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/)?.[1] ?? '')
        },
        body: JSON.stringify({ ids: [content.id] })
      })

      if (!response.ok) {
        const payload = (await response.json().catch(() => null)) as { message?: string } | null

        throw new Error(payload?.message ?? `The publication could not be retried (HTTP ${response.status}).`)
      }

      toast.success('Publication queued again.')
      router.reload()
    } catch (error) {
      toast.error(error instanceof Error ? error.message : 'The publication could not be retried.')
    } finally {
      setRetrying(false)
    }
  }

  const front = (
    <div className='relative flex h-full w-full flex-col'>
      <div
        ref={swipe.viewportRef}
        role={many ? 'group' : undefined}
        aria-roledescription={many ? 'carousel' : undefined}
        aria-label={many ? content.title : undefined}
        onTouchStart={swipe.onTouchStart}
        onTouchEnd={swipe.onTouchEnd}
        className='bg-muted relative min-h-0 w-full flex-1 overflow-hidden'
      >
        {slides.length > 0 ? (
          // The track, not a single image: the next slide slides in from the edge, and the
          // motion is what says there is more to see.
          <SlideTrack index={index}>
            {slides.map((slide, slideIndex) => (
              <div key={`${slide}-${slideIndex}`} className='h-full w-full'>
                {/* The post, not its source photo: the content's own template with its own copy. */}
                <ContentPreview content={content} slideIndex={slideIndex} className='h-full! w-full!' />
              </div>
            ))}
          </SlideTrack>
        ) : (
          <div className='text-muted-foreground flex h-full w-full items-center justify-center'>
            <div className='flex flex-col items-center gap-2'>
              <ImageSquareIcon aria-hidden='true' className='size-8' />
              <span className='text-xs'>No media</span>
            </div>
          </div>
        )}

        {content.content_type === 'Reels' ? (
          <span className='bg-background/90 text-foreground absolute right-3 bottom-3 z-20 flex items-center gap-1 rounded-full px-2 py-1 text-xs shadow-sm'>
            <PlayCircleIcon aria-hidden='true' className='size-3.5' weight='fill' />
            Reel
          </span>
        ) : null}

        {many && (
          <>
            <button
              type='button'
              aria-label='Previous slide'
              disabled={index === 0}
              onClick={() => setActive((value) => Math.max(0, value - 1))}
              className='group absolute inset-y-0 left-0 z-20 flex w-16 items-center justify-start pl-3 focus-visible:outline-none disabled:cursor-default'
            >
              <span
                className={cn(
                  'bg-background/80 flex size-11 items-center justify-center rounded-full shadow-sm backdrop-blur group-focus-visible:ring-2 group-focus-visible:ring-ring',
                  index === 0 && 'opacity-40'
                )}
              >
                <ArrowLeftIcon aria-hidden='true' className='size-4' />
              </span>
            </button>

            <button
              type='button'
              aria-label='Next slide'
              disabled={index === slides.length - 1}
              onClick={() => setActive((value) => Math.min(slides.length - 1, value + 1))}
              className='group absolute inset-y-0 right-0 z-20 flex w-16 items-center justify-end pr-3 focus-visible:outline-none disabled:cursor-default'
            >
              <span
                className={cn(
                  'bg-background/80 flex size-11 items-center justify-center rounded-full shadow-sm backdrop-blur group-focus-visible:ring-2 group-focus-visible:ring-ring',
                  index === slides.length - 1 && 'opacity-40'
                )}
              >
                <ArrowRightIcon aria-hidden='true' className='size-4' />
              </span>
            </button>

            <div
              aria-live='polite'
              aria-atomic='true'
              className='bg-foreground/60 text-background absolute bottom-3 left-1/2 flex -translate-x-1/2 items-center rounded-full px-2.5 py-2 backdrop-blur'
            >
              <span className='sr-only'>
                Slide {index + 1} of {slides.length}
              </span>
              <SlideDots count={slides.length} index={index} className='px-0.5' />
            </div>
          </>
        )}
      </div>

      {/* The face says it can be turned: the card has no folded corner to invite a thumb. The
          hint is part of the card's click area, so pressing it turns the card like the rest. */}
      <div className='text-muted-foreground flex items-center justify-between gap-2 px-4 py-2.5'>
        <FlippedAccount account={account} handle={handle} />

        <span className='flex items-center gap-1.5 text-xs'>
          Flip for details
          <FlipHorizontalIcon aria-hidden='true' className='size-3.5' />
        </span>
      </div>
    </div>
  )

  const back = (
    <div className='flex h-full w-full flex-col'>
      {/* `pr-14` keeps the header text clear of the dialog's close button, which floats over this corner. */}
      <div className='flex items-center gap-3 border-b py-3 pr-14 pl-4'>
        <div className='flex min-w-0 flex-1 flex-col'>
          <p className='truncate text-sm font-semibold'>{handle}</p>
          {account?.location ? <p className='text-muted-foreground truncate text-xs'>{account.location}</p> : null}
        </div>

        {/* Analytics lists published posts only, so the badge would repeat "Published" on
            every card there; the Content page still needs it to tell a draft from a post. */}
        {!stats && (
          <p className='flex shrink-0 items-center gap-1.5 text-xs'>
            <span
              className={cn(
                'size-1.5 rounded-full',
                publication?.state === 'PUBLISHED' ? 'bg-brand' : 'bg-muted-foreground'
              )}
            />
            {stateLabel}
          </p>
        )}
      </div>

      {/* The message area, like the left half of a postcard: it scrolls on its own, so a long
          caption never grows the card. */}
      <div className='flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto px-5 py-5'>
        <p className='font-heading text-xl leading-snug font-medium break-words'>{content.title}</p>

        {opening ? (
          <p className='border-brand/40 text-foreground border-l-2 pl-3 text-sm leading-relaxed break-words'>
            {opening}
          </p>
        ) : null}

        {caption ? (
          <p className='text-sm leading-relaxed break-words whitespace-pre-line'>{caption}</p>
        ) : (
          <p className='text-muted-foreground text-sm'>No caption yet</p>
        )}

        {version?.hashtags?.length ? (
          <p className='text-muted-foreground text-xs leading-relaxed break-words'>
            {version.hashtags.join(' ')}
          </p>
        ) : null}

        {!content.draft_ready && (
          <p className='text-muted-foreground text-xs'>
            This draft is not complete. Add media and details before publishing.
          </p>
        )}
      </div>

      {/* The address block: what the post is, pinned to the card's bottom edge so a short caption
          does not leave the card half empty. */}
      <div className='bg-muted/60 shrink-0 border-t px-5 py-4'>
        {stats && (
          <dl className='mb-4 grid grid-cols-3 gap-2'>
            {[
              { label: 'Views', value: stats.views },
              { label: 'Likes', value: stats.likes },
              { label: 'Comments', value: stats.comments }
            ].map((metric) => (
              <div key={metric.label} className='flex flex-col gap-0.5'>
                <dt className='text-muted-foreground text-xs'>{metric.label}</dt>
                <dd className='font-heading text-lg font-medium tabular-nums'>
                  {formatCount(metric.value)}
                </dd>
              </div>
            ))}
          </dl>
        )}

        <dl className='grid grid-cols-[auto_minmax(0,1fr)] gap-x-3 gap-y-1 text-xs'>
          <dt className='text-muted-foreground'>Ratio</dt>
          <dd>{content.aspect.replace('/', ':')}</dd>

          <dt className='text-muted-foreground'>Updated</dt>
          <dd className='tabular-nums'>{content.updated_at ? relativeTime(content.updated_at) : 'Unknown'}</dd>

          <dt className='text-muted-foreground'>Slides</dt>
          <dd className='tabular-nums'>{slides.length}</dd>

          {content.news_source ? (
            <>
              <dt className='text-muted-foreground'>Source</dt>
              <dd className='truncate'>{content.news_source}</dd>
            </>
          ) : null}
        </dl>

        {publication?.state === 'FAILED' && content.status === 'Draft' ? (
          <div className='mt-4'>
            <Button size='sm' className='w-full gap-1.5' disabled={retrying} onClick={() => void retryPublication()}>
              <ArrowsClockwiseIcon
                aria-hidden='true'
                className={cn('size-4', retrying && 'animate-spin motion-reduce:animate-none')}
              />
              {retrying ? 'Retrying…' : 'Retry publication'}
            </Button>
          </div>
        ) : null}

        {publication?.publication_url && (
          <div className='mt-4'>
            <Button
              size='sm'
              nativeButton={false}
              render={<a href={publication.publication_url} target='_blank' rel='noopener noreferrer' />}
            >
              <InstagramLogoIcon aria-hidden='true' />
              Open in Instagram
            </Button>
          </div>
        )}
      </div>
    </div>
  )

  return (
    <Dialog open onOpenChange={onOpenChange}>
      <DialogContent
        showCloseButton={false}
        // The panel keeps the position, focus and Escape, but paints nothing: a turn narrows the
        // card by projection, and any panel background or ring would show as a grey frame behind it.
        className='gap-0 bg-transparent p-0 ring-0 sm:max-w-none'
        // Wide enough for the post at its real ratio, short enough to leave the grid visible.
        style={{ width: size.width, maxWidth: 'calc(100vw - 2rem)' }}
      >
        {/* Both faces hide their own copy from assistive tech while turned away, so the dialog's
            accessible name lives here, outside the card, and never turns with it. */}
        <DialogTitle className='sr-only'>{content.title}</DialogTitle>
        <DialogDescription className='sr-only'>
          {stateLabel} post for {handle}.
        </DialogDescription>
        <DialogClose
          render={
            <Button
              type='button'
              size='icon-sm'
              variant='secondary'
              className='bg-background/90 hover:bg-background absolute top-3 right-3 z-30 shadow-sm backdrop-blur'
            />
          }
        >
          <XIcon aria-hidden='true' />
          <span className='sr-only'>Close</span>
        </DialogClose>

        <CardFlip
          front={front}
          back={back}
          axis='y'
          flipped={flipped}
          onFlippedChange={setFlipped}
          label={`${content.title}, ${stateLabel}`}
          className='aspect-auto! w-full rounded-xl'
          style={{ height: size.height }}
        />
      </DialogContent>
    </Dialog>
  )
}

/** The account row on the face: identity the reader checks before turning the card. */
const FlippedAccount = ({ account, handle }: { account: InstagramAccount | null; handle: string }) => (
  <div className='flex min-w-0 items-center gap-2'>
    {account?.profile_picture_url ? (
      <img
        src={account.profile_picture_url}
        alt=''
        width={24}
        height={24}
        decoding='async'
        className='size-6 shrink-0 rounded-full object-cover'
      />
    ) : (
      <span
        aria-hidden='true'
        className='bg-muted text-muted-foreground flex size-6 shrink-0 items-center justify-center rounded-full text-[10px] font-bold'
      >
        {handle.slice(0, 1).toUpperCase()}
      </span>
    )}

    <p className='truncate text-xs font-medium'>{handle}</p>
  </div>
)

const CARD_MAX_HEIGHT = 'min(640px, calc(100dvh - 8rem))'
const CARD_FOOTER = 44

/**
 * The card is the post's own ratio, and its width is the only free dimension.
 *
 * The available height is the height cap minus the account footer. Multiplying that by the
 * aspect gives the widest canvas that still fits; the viewport and the design maximum cap it.
 * Height then comes back from that width, so the canvas can never be stretched by a fixed box.
 */
const cardSize = (aspect: ContentAspect): { width: string; height: string } => {
  const maxWidth = aspect === '1/1' ? 560 : 520
  const ratio = aspect === '1/1' ? 1 : aspect === '9/16' ? 9 / 16 : 4 / 5
  const width = `min(${maxWidth}px, calc((${CARD_MAX_HEIGHT} - ${CARD_FOOTER}px) * ${ratio}), calc(100vw - 2rem))`
  const height = `calc(${width} * ${(1 / ratio).toFixed(4)} + ${CARD_FOOTER}px)`

  return { width, height }
}

export default ContentDetailDialog
