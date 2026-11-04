import { useEffect, useState } from 'react'
import type { CSSProperties } from 'react'

import { ArrowLeftIcon, ArrowRightIcon, ImageSquareIcon, XIcon } from '@phosphor-icons/react'

import ContentPreview from '@/components/simedia/content/ContentPreview'
import { Button } from '@/components/ui/button'
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog'
import SlideDots from '@/components/simedia/SlideDots'
import SlideTrack from '@/components/simedia/SlideTrack'
import { useSlideSwipe } from '@/hooks/use-slide-swipe'
import { formatCount } from '@/lib/analytics'
import { STATE_LABEL, slideUrls } from '@/lib/content-grid'
import { relativeTime } from '@/lib/relative-time'
import { cn } from '@/lib/utils'
import type { Content, InstagramAccount, Publication } from '@/types/narvia-types'

/**
 * The detail is a dialog, not a page: a tile is the whole card, so the detail overlays the grid it
 * came from and closes back onto it without a route change.
 *
 * The panel is 24rem — the reference's 384px — because that is the width its lines were measured at,
 * and the media column takes what is left. The frame carries the content's own aspect ratio, so the
 * `object-cover` crop matches the frame exactly and loses nothing.
 *
 * `stats` is optional: the Content page opens this dialog for its own sake, the Analytics page
 * brings the post's performance, and only then does the dialog show it.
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

  const slides = content ? slideUrls(content) : []
  const many = slides.length > 1
  // Inertia keeps this component mounted across ids, so a stale index must never outrun the new slides.
  const index = Math.min(active, Math.max(slides.length - 1, 0))
  const swipe = useSlideSwipe({ count: slides.length, index, onChange: setActive })

  useEffect(() => {
    setActive(0)
  }, [content?.id])

  // Arrow keys move slides while the dialog is open, but never while the user is typing.
  useEffect(() => {
    if (!content || !many) {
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
  }, [content, many, slides.length])

  if (!content) {
    return null
  }

  const version =
    content.versions?.find((entry) => entry.id === content.selected_version_id) ?? content.versions?.[0]
  const caption = version?.caption?.trim() ?? ''
  const handle = account?.handle ?? 'Unassigned'
  const stateLabel = publication ? STATE_LABEL[publication.state] : 'Draft'

  const mediaHeight =
    content.aspect === '1/1'
      ? 'min(720px, calc(100dvh - 3rem), calc(100vw - 2rem - 24rem))'
      : 'min(720px, calc(100dvh - 3rem), calc((100vw - 2rem - 24rem) * 1.25))'

  const mediaWidth =
    content.aspect === '1/1'
      ? 'calc(var(--media-detail-height) + 24rem)'
      : 'calc(var(--media-detail-height) * 0.8 + 24rem)'

  const dialogStyle = {
    '--media-detail-height': mediaHeight,
    '--media-detail-width': mediaWidth
  } as CSSProperties

  return (
    <Dialog open onOpenChange={onOpenChange}>
      <DialogContent
        showCloseButton={false}
        style={dialogStyle}
        className='max-md:top-0 max-md:left-0 max-md:h-dvh max-md:max-h-dvh max-md:w-full max-md:max-w-none max-md:translate-x-0 max-md:translate-y-0 max-md:items-start max-md:rounded-none gap-0 overflow-y-auto p-0 sm:max-w-none md:w-[var(--media-detail-width)] md:max-w-[calc(100vw-2rem)] md:overflow-hidden'
      >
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

        <div className='grid min-h-0 max-md:h-auto max-md:self-start md:h-[var(--media-detail-height)] md:grid-cols-[minmax(0,1fr)_24rem] md:overflow-hidden'>
          <div
            ref={swipe.viewportRef}
            role={many ? 'group' : undefined}
            aria-roledescription={many ? 'carousel' : undefined}
            aria-label={many ? content.title : undefined}
            onTouchStart={swipe.onTouchStart}
            onTouchEnd={swipe.onTouchEnd}
            className='bg-muted relative w-full overflow-hidden md:h-full'
            style={{ aspectRatio: content.aspect.replace('/', ' / ') }}
          >
            {slides.length > 0 ? (
              // The track, not a single image: the next slide slides in from the edge, and the
              // motion is what says there is more to see.
              <SlideTrack index={index}>
                {slides.map((slide, slideIndex) => (
                  <div key={`${slide}-${slideIndex}`} className='h-full w-full'>
                    {/* The post, not its source photo: the content's own template with its own copy. */}
                    <ContentPreview
                      content={content}
                      slideIndex={slideIndex}
                      className='h-full! w-full!'
                    />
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

          <div className='bg-popover flex min-h-0 w-full flex-col md:w-[24rem]'>
            <div className='flex items-center gap-3 border-b px-4 py-3 pr-14'>
              {account?.profile_picture_url ? (
                <img
                  src={account.profile_picture_url}
                  alt=''
                  width={32}
                  height={32}
                  decoding='async'
                  className='size-8 shrink-0 rounded-full object-cover'
                />
              ) : (
                <span
                  aria-hidden='true'
                  className='bg-muted text-muted-foreground flex size-8 shrink-0 items-center justify-center rounded-full text-xs font-bold'
                >
                  {handle.slice(0, 1).toUpperCase()}
                </span>
              )}

              <div className='flex min-w-0 flex-1 flex-col'>
                <p className='truncate text-sm font-semibold'>{handle}</p>
                {account?.location ? (
                  <p className='text-muted-foreground truncate text-xs'>{account.location}</p>
                ) : null}
              </div>

              {/* Analytics lists published posts only, so the badge would repeat "Published" on
                  every card there; the Content page still needs it to tell a draft from a post. */}
              {!stats && (
                <p className='flex items-center gap-1.5 text-xs'>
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

            <div className='flex flex-col gap-4 px-4 py-4 md:min-h-0 md:flex-1 md:overflow-y-auto'>
              <DialogTitle className='text-base leading-snug break-words'>{content.title}</DialogTitle>
              <DialogDescription className='sr-only'>Detail for {content.title}.</DialogDescription>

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

              <dl className='grid grid-cols-[auto_minmax(0,1fr)] gap-x-3 gap-y-1.5 text-xs'>
                <dt className='text-muted-foreground'>Ratio</dt>
                <dd>{content.aspect.replace('/', ':')}</dd>

                <dt className='text-muted-foreground'>Updated</dt>
                <dd className='tabular-nums'>
                  {content.updated_at ? relativeTime(content.updated_at) : 'Unknown'}
                </dd>

                <dt className='text-muted-foreground'>Slides</dt>
                <dd className='tabular-nums'>{slides.length}</dd>
              </dl>

              {stats && (
                <dl className='grid grid-cols-3 gap-2 border-t pt-4'>
                  {[
                    { label: 'Views', value: stats.views },
                    { label: 'Likes', value: stats.likes },
                    { label: 'Comments', value: stats.comments }
                  ].map((metric) => (
                    <div key={metric.label} className='flex flex-col gap-1'>
                      <dt className='text-muted-foreground text-xs'>{metric.label}</dt>
                      <dd className='font-heading text-lg font-medium tabular-nums'>
                        {formatCount(metric.value)}
                      </dd>
                    </div>
                  ))}
                </dl>
              )}

              {!content.draft_ready && (
                <p className='text-muted-foreground text-xs'>
                  This draft is not complete. Add media and details before publishing.
                </p>
              )}
            </div>

            {publication?.publication_url && (
              <div className='flex flex-wrap items-center gap-2 border-t px-4 py-3'>
                <Button
                  size='sm'
                  nativeButton={false}
                  render={
                    <a href={publication.publication_url} target='_blank' rel='noopener noreferrer' />
                  }
                >
                  Open in Instagram
                </Button>
              </div>
            )}
          </div>
        </div>
      </DialogContent>
    </Dialog>
  )
}

export default ContentDetailDialog
