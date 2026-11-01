import { useEffect, useRef, useState } from 'react'

import { Link } from '@inertiajs/react'
import {
  ArrowLeftIcon,
  ArrowRightIcon,
  CaretDownIcon,
  CopyIcon,
  DownloadSimpleIcon,
  ImageSquareIcon,
  LinkSimpleIcon
} from '@phosphor-icons/react'
import { toast } from 'sonner'

import { Button } from '@/components/ui/button'
import { relativeTime } from '@/lib/relative-time'
import { cn } from '@/lib/utils'
import { MOCK_ACCOUNTS } from '@/mock/wizard'
import type { Content, Publication, PublicationState } from '@/types/narvia-types'

const STATE_LABEL: Record<PublicationState, string> = {
  PUBLISHED: 'Published',
  PENDING: 'Pending',
  SUBMITTING: 'Sending',
  FAILED: 'Failed',
  UNKNOWN: 'Unknown',
  CANCELLED: 'Cancelled'
}

const SUMMARY_CLASS =
  'flex cursor-pointer list-none items-center justify-between gap-2 text-sm font-medium focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none [&::-webkit-details-marker]:hidden'

const DETAILS_CLASS = 'border-border group border-t pt-3'

/**
 * Media width that keeps the picture inside one screen.
 *
 * The aspect ratio decides the height from the width, so the width is what needs the ceiling: a
 * 4:5 slide is 1.25× its width, a 1:1 slide the same as it. Without this the media column fills the
 * page and the panel scrolls off.
 */
const mediaWidthCap = (aspect: Content['aspect']): string =>
  aspect === '1/1' ? 'min(calc(100dvh - 12rem), 40rem)' : 'calc(min(calc(100dvh - 12rem), 40rem) * 0.8)'

/** Arrow keys belong to the widget only when the user is not typing and no modifier is held. */
const shouldIgnoreKey = (event: { key: string; metaKey: boolean; ctrlKey: boolean; altKey: boolean; target: EventTarget | null }): boolean =>
  event.metaKey ||
  event.ctrlKey ||
  event.altKey ||
  (event.target instanceof HTMLElement &&
    Boolean(event.target.closest('input, textarea, select, [contenteditable="true"]')))

const Chevron = () => (
  <CaretDownIcon aria-hidden='true' className='size-4 transition-transform group-open:rotate-180' />
)

/**
 * The panel is 24rem — the reference's 384px — and the split starts at `lg` because the 72px icon
 * rail plus padding leaves too little for the media column at `md`.
 *
 * shortcut: the reference's prompt field is deliberately absent — copy is written in the Create wizard; add it back only if a viewer-side prompt returns.
 */
export const ContentDetail = ({
  content,
  publication
}: {
  content: Content
  publication: Publication | null
}) => {
  const [active, setActive] = useState(0)
  const mediaRef = useRef<HTMLDivElement>(null)
  const tabRefs = useRef<(HTMLButtonElement | null)[]>([])

  const slides = content.targets?.[0]?.media_urls ?? (content.media_url ? [content.media_url] : [])
  // Inertia keeps this component mounted across ids, so a stale index must never outrun the new slides.
  const activeIndex = Math.min(active, Math.max(slides.length - 1, 0))
  const current = slides[activeIndex] ?? null
  const many = slides.length > 1

  const version =
    content.versions?.find((entry) => entry.id === content.selected_version_id) ?? content.versions?.[0]
  const caption = version?.caption?.trim() ?? ''
  const accountId = content.targets?.[0]?.account_id ?? publication?.account_id
  const handle = MOCK_ACCOUNTS.find((account) => account.id === accountId)?.handle ?? 'Unassigned'
  const stateLabel = publication ? STATE_LABEL[publication.state] : 'Draft'

  useEffect(() => {
    setActive(0)
  }, [content.id])

  // Listeners sit on the media panel, not `window`, so arrow keys only move slides while it has focus.
  useEffect(() => {
    const node = mediaRef.current

    if (!node) {
      return
    }

    const onKeyDown = (event: KeyboardEvent) => {
      if (shouldIgnoreKey(event)) {
        return
      }

      if (event.key === 'ArrowLeft') {
        event.preventDefault()
        setActive((value) => Math.max(0, value - 1))
      }

      if (event.key === 'ArrowRight') {
        event.preventDefault()
        setActive((value) => Math.max(0, Math.min(slides.length - 1, value + 1)))
      }
    }

    node.addEventListener('keydown', onKeyDown)

    return () => node.removeEventListener('keydown', onKeyDown)
  }, [slides.length])

  // A tab list owns its arrow keys: move focus and selection together, wrapping at both ends.
  const selectTab = (index: number) => {
    const next = (index + slides.length) % slides.length

    setActive(next)
    tabRefs.current[next]?.focus()
  }

  const copyCaption = async () => {
    if (!caption) {
      return
    }

    try {
      await navigator.clipboard.writeText(caption)
      toast.success('Caption copied')
    } catch {
      toast.error('Could not copy the caption')
    }
  }

  const copyLink = async () => {
    try {
      await navigator.clipboard.writeText(window.location.href)
      toast.success('Link copied')
    } catch {
      toast.error('Could not copy the link')
    }
  }

  return (
    <div className='border-border grid gap-6 lg:grid-cols-[minmax(0,1fr)_24rem] lg:gap-0'>
      <div className='flex min-w-0 flex-col gap-3'>
        {/* The rail, the media and the counter share one capped column, so the thumbs stay flush
            with the picture's left edge however wide the page gets. */}
        <div className='mx-auto flex w-full flex-col gap-3' style={{ maxWidth: mediaWidthCap(content.aspect) }}>
          {many && (
            <div
              role='tablist'
              aria-label='Slides'
              className='no-scrollbar flex gap-2 overflow-x-auto lg:flex-col'
              onKeyDown={(event) => {
                if (shouldIgnoreKey(event)) {
                  return
                }

                const delta =
                  event.key === 'ArrowLeft' || event.key === 'ArrowUp'
                    ? -1
                    : event.key === 'ArrowRight' || event.key === 'ArrowDown'
                      ? 1
                      : 0

                if (delta !== 0) {
                  event.preventDefault()
                  selectTab(activeIndex + delta)
                }
              }}
            >
              {slides.map((url, index) => (
                <button
                  key={`${url}-${index}`}
                  ref={(node) => {
                    tabRefs.current[index] = node
                  }}
                  type='button'
                  role='tab'
                  aria-label={`Slide ${index + 1}`}
                  aria-selected={index === activeIndex}
                  aria-controls='content-slide'
                  id={`slide-tab-${index}`}
                  tabIndex={index === activeIndex ? 0 : -1}
                  onClick={() => setActive(index)}
                  className={cn(
                    'size-14 shrink-0 overflow-hidden rounded-md ring-offset-background focus-visible:ring-2 focus-visible:ring-ring',
                    index === activeIndex ? 'ring-2 ring-ring ring-offset-2' : 'opacity-70 hover:opacity-100'
                  )}
                >
                  <img src={url} alt='' className='h-full w-full object-cover' />
                </button>
              ))}
            </div>
          )}

          <div
            ref={mediaRef}
            id='content-slide'
            role={many ? 'tabpanel' : undefined}
            aria-labelledby={many ? `slide-tab-${activeIndex}` : undefined}
            tabIndex={many ? 0 : undefined}
            className='bg-muted relative w-full overflow-hidden rounded-xl focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none'
            style={{ aspectRatio: content.aspect.replace('/', ' / ') }}
          >
            {current ? (
              <img src={current} alt={content.title} className='h-full w-full object-contain' />
            ) : (
              <div className='absolute inset-0 flex flex-col items-center justify-center gap-2'>
                <ImageSquareIcon aria-hidden='true' className='text-muted-foreground size-6' />
                <span className='text-muted-foreground text-sm'>No media</span>
              </div>
            )}

            {many && (
              <>
                <button
                  type='button'
                  aria-label='Previous slide'
                  disabled={activeIndex === 0}
                  onClick={() => setActive((value) => Math.max(0, value - 1))}
                  className='group absolute inset-y-0 left-0 z-10 flex w-12 items-center justify-center disabled:opacity-30 focus-visible:outline-none'
                >
                  <span className='bg-background/90 flex size-11 items-center justify-center rounded-full shadow-sm group-focus-visible:ring-2 group-focus-visible:ring-ring'>
                    <ArrowLeftIcon aria-hidden='true' className='size-4' />
                  </span>
                </button>

                <button
                  type='button'
                  aria-label='Next slide'
                  disabled={activeIndex === slides.length - 1}
                  onClick={() =>
                    setActive((value) => Math.max(0, Math.min(slides.length - 1, value + 1)))
                  }
                  className='group absolute inset-y-0 right-0 z-10 flex w-12 items-center justify-center disabled:opacity-30 focus-visible:outline-none'
                >
                  <span className='bg-background/90 flex size-11 items-center justify-center rounded-full shadow-sm group-focus-visible:ring-2 group-focus-visible:ring-ring'>
                    <ArrowRightIcon aria-hidden='true' className='size-4' />
                  </span>
                </button>
              </>
            )}
          </div>

          {many && (
            <p
              aria-live='polite'
              aria-atomic='true'
              className='text-muted-foreground text-center text-xs tabular-nums'
            >
              {activeIndex + 1} / {slides.length}
            </p>
          )}
        </div>
      </div>

      <div className='bg-card border-border flex min-w-0 flex-col gap-4 lg:border-l lg:p-5'>
        <div className='flex flex-col gap-1'>
          <p className='text-sm font-semibold'>{handle}</p>
          <p className='text-muted-foreground text-xs'>
            {content.content_type} · {publication?.mode ?? 'Draft'}
          </p>
          <p className='flex items-center gap-1.5 text-xs'>
            <span
              className={cn(
                'size-1.5 rounded-full',
                publication?.state === 'PUBLISHED' ? 'bg-brand' : 'bg-muted-foreground'
              )}
            />
            {stateLabel}
          </p>
        </div>

        <details open className={DETAILS_CLASS}>
          <summary className={SUMMARY_CLASS}>
            Caption
            <Chevron />
          </summary>

          <div className='flex flex-col gap-2 pt-2'>
            <p className='text-sm whitespace-pre-line'>{caption || 'No caption yet'}</p>

            {version?.hashtags?.length ? (
              <p className='text-muted-foreground text-xs'>{version.hashtags.join(' ')}</p>
            ) : null}

            <div>
              <Button type='button' variant='ghost' size='sm' disabled={!caption} onClick={copyCaption}>
                <CopyIcon aria-hidden='true' />
                Copy
              </Button>
            </div>
          </div>
        </details>

        <details className={DETAILS_CLASS}>
          <summary className={SUMMARY_CLASS}>
            References
            <Chevron />
          </summary>

          <div className='pt-2'>
            {content.news_source ? (
              <p className='text-muted-foreground text-sm'>{content.news_source}</p>
            ) : (
              <div className='border-border text-muted-foreground flex items-center justify-center gap-2 rounded-lg border border-dashed px-3 py-6 text-sm'>
                <LinkSimpleIcon aria-hidden='true' className='size-4' />
                No references used
              </div>
            )}
          </div>
        </details>

        <details className={DETAILS_CLASS}>
          <summary className={SUMMARY_CLASS}>
            Details
            <Chevron />
          </summary>

          <dl className='grid grid-cols-[auto_minmax(0,1fr)] gap-x-3 gap-y-1.5 pt-2 text-xs'>
            <dt className='text-muted-foreground'>Content type</dt>
            <dd>{content.content_type}</dd>

            <dt className='text-muted-foreground'>Aspect</dt>
            <dd>{content.aspect.replace('/', ':')}</dd>

            <dt className='text-muted-foreground'>Status</dt>
            <dd>{content.status}</dd>

            <dt className='text-muted-foreground'>Versions</dt>
            <dd className='tabular-nums'>{content.versions?.length ?? 0}</dd>

            <dt className='text-muted-foreground'>Updated</dt>
            <dd>{content.updated_at ? relativeTime(content.updated_at) : 'Unknown'}</dd>
          </dl>
        </details>

        <div className='border-border mt-auto flex flex-wrap items-center gap-2 border-t pt-4'>
          {/* A draft opens the wizard; a live post opens Instagram; a pending one has no honest action. */}
          {publication === null ? (
            <Button size='sm' nativeButton={false} render={<Link href='/simedia/content/create' />}>
              Edit draft
            </Button>
          ) : publication.publication_url ? (
            <Button
              size='sm'
              nativeButton={false}
              render={
                <a href={publication.publication_url} target='_blank' rel='noopener noreferrer' />
              }
            >
              Open in Instagram
            </Button>
          ) : (
            <span className='text-muted-foreground text-xs'>Link not available yet</span>
          )}

          {current && (
            <Button
              size='icon-sm'
              variant='ghost'
              nativeButton={false}
              aria-label='Download image'
              render={<a href={current} download={`simedia-${content.id}-${activeIndex + 1}.svg`} />}
            >
              <DownloadSimpleIcon aria-hidden='true' />
            </Button>
          )}

          <Button type='button' size='icon-sm' variant='ghost' aria-label='Copy link' onClick={copyLink}>
            <CopyIcon aria-hidden='true' />
          </Button>
        </div>
      </div>
    </div>
  )
}

export default ContentDetail
