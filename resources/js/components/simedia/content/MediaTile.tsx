import {
  CardsIcon,
  ChatCircleIcon,
  CheckIcon,
  EyeIcon,
  HeartIcon,
  ImageSquareIcon,
  PencilSimpleIcon,
  PlayCircleIcon,
  TrashIcon
} from '@phosphor-icons/react'
import { useEffect, useState, type MouseEvent, type ReactNode } from 'react'

import { Button } from '@/components/ui/button'
import { ContentStatusIcon } from '@/components/simedia/content/ContentStatusIcon'
import { Skeleton } from '@/components/ui/skeleton'
import { platforms, type Platform } from '@/configs/platforms'
import { formatCount } from '@/lib/analytics'
import { cn } from '@/lib/utils'
import { displayMediaUrl } from '@/lib/media-preview'

/**
 * The picture is the card: no footer, no title line under the frame. The facts live in one chip and
 * a hover scrim.
 *
 * The scrim is a dark token surface over the picture, shown on hover and keyboard focus — the
 * reference's black gradient, expressed as a token because raw colours are forbidden. It is never
 * permanent on a touch device: there is no hover there, and a darkened picture is a worse picture.
 *
 * `stats` is optional and changes the card's job. The Content card answers "what is this and where
 * is it" — status and account. A tile carrying counts answers "how did it do", so the status pill is
 * dropped and the counts take the centre of the picture.
 *
 * shortcut: error state is unreachable without the API, add it with the fetch.
 */
export const MediaTile = ({
  title,
  imageUrl,
  preview,
  stateLabel,
  time,
  meta,
  platform,
  slideCount,
  isReel = false,
  stats,
  onOpen,
  onEdit,
  onDelete,
  selectable = false,
  selected = false,
  dimmed = false,
  onSelect,
  aspectClass = 'aspect-[4/5]',
  bare = false
}: {
  title: string
  imageUrl: string | null
  /**
   * The rendered post, when the caller can draw it: a saved content shows its template rather than
   * its source photo. Falls back to `imageUrl` for analytics tiles, which carry a picture only.
   */
  preview?: ReactNode
  stateLabel: string
  time: string
  meta: string
  /** Only the grid sends one: on the draft strip `meta` is the draft's title, not an account. */
  platform?: Platform['value']
  /** Slides in the post; a badge marks the card as a carousel when there is more than one. */
  slideCount?: number
  /** A Reel is a video; the tile says so instead of pretending it is a still. */
  isReel?: boolean
  stats?: { likes: number; comments: number; views: number }
  onOpen: () => void
  /** Drafts only: opened beside the picture so the card itself still opens the detail. */
  onEdit?: () => void
  onDelete?: () => void
  /** Bulk selection: a circular check in the corner, inset scale, and a ring while chosen. */
  selectable?: boolean
  selected?: boolean
  /** Softly dims unselected tiles once at least one draft is selected so chosen cards stand out. */
  dimmed?: boolean
  onSelect?: (event: MouseEvent<HTMLButtonElement>) => void
  /** Grid ratios vary per post; the default keeps every other surface at 4:5. */
  aspectClass?: string
  /** Masonry tiles have no card chrome: no radius, ring, or gap. */
  bare?: boolean
}) => {
  const [imageLoaded, setImageLoaded] = useState(false)
  const imageSource = displayMediaUrl(imageUrl)
  const PlatformIcon = platforms.find((entry) => entry.value === platform)?.icon
  const isCarousel = (slideCount ?? 0) > 1
  const hasActions = Boolean(onEdit || onDelete)

  useEffect(() => {
    setImageLoaded(false)
  }, [imageSource])

  return (
    // The actions cannot live inside the card: the card is already a button, and a button inside a
    // button is invalid. They sit beside it, sharing the hover state through the outer group.
    <div
      className={cn(
        'group relative w-full transition-[opacity,box-shadow] duration-150',
        aspectClass,
        (!bare || selectable) && 'rounded-xl',
        selectable && 'bg-muted/30',
        selected && 'ring-primary ring-2 shadow-sm',
        dimmed && 'opacity-75 hover:opacity-100'
      )}
    >
      <button
        type='button'
        // While selecting, the card is a target, not a door: the whole picture toggles the choice
        // instead of opening the detail, so the checkbox is a marker rather than the only hit area.
        aria-haspopup={selectable ? undefined : 'dialog'}
        aria-pressed={selectable ? selected : undefined}
        aria-label={[
          title,
          stats ? '' : stateLabel,
          stats ? '' : time,
          stats ? '' : meta,
          isCarousel ? `${slideCount} slides` : '',
          isReel ? 'Reel' : '',
          stats ? `${stats.views} views, ${stats.likes} likes, ${stats.comments} comments` : ''
        ]
          .filter(Boolean)
          .join(', ')}
        onClick={selectable ? onSelect : onOpen}
        className={cn(
          'bg-card focus-visible:ring-ring relative isolate block h-full w-full overflow-hidden text-left transition-transform duration-150 focus-visible:ring-2 focus-visible:outline-none motion-reduce:transform-none',
          bare && !selectable ? 'rounded-none ring-0' : 'ring-foreground/10 rounded-xl ring-1',
          selectable && 'cursor-pointer',
          selected && 'scale-[0.96] rounded-lg ring-0'
        )}
      >
      {preview ? (
        preview
      ) : imageSource ? (
        <>
          {!imageLoaded ? <Skeleton className='absolute inset-0 z-0 h-full w-full rounded-none' /> : null}
          <img
            src={imageSource}
            alt=''
            loading='lazy'
            decoding='async'
            onLoad={() => setImageLoaded(true)}
            onError={() => setImageLoaded(true)}
            className={cn(
              'relative h-full w-full object-cover transition-[opacity,transform] duration-200 group-hover:scale-[1.02] motion-reduce:transform-none',
              imageLoaded ? 'opacity-100' : 'opacity-0',
              selectable && 'cursor-pointer'
            )}
          />
        </>
      ) : (
        <span className='bg-muted text-muted-foreground flex h-full w-full items-center justify-center'>
          <ImageSquareIcon aria-hidden='true' className='size-6' />
        </span>
      )}

      <span
        aria-hidden='true'
        className='bg-scrim pointer-events-none absolute inset-0 z-10 opacity-0 transition-opacity duration-150 group-hover:opacity-100 group-focus-visible:opacity-100 motion-reduce:transition-none'
      />

      {selected ? (
        <span
          aria-hidden='true'
          className='bg-primary/12 pointer-events-none absolute inset-0 z-10 transition-opacity duration-150'
        />
      ) : null}

      {!stats && !selectable && (
        <span className='absolute inset-x-0 top-0 z-20 flex items-start justify-between gap-2 p-2'>
          <span className='bg-background/85 text-foreground inline-flex rounded-full p-1 shadow-sm backdrop-blur'>
            <ContentStatusIcon state={stateLabel} className='size-6' />
          </span>
        </span>
      )}

      {/* A carousel is marked on the picture itself, always visible: the count is a fact about the
          post, not something a reader should have to hover to discover. */}
      {isCarousel ? (
        <span className='bg-background/90 text-foreground absolute top-2 right-2 z-20 flex size-6 items-center justify-center rounded-md shadow-sm'>
          <CardsIcon aria-hidden='true' className='size-3.5' weight='fill' />
        </span>
      ) : null}

      {isReel ? (
        <span className='bg-background/90 text-foreground absolute right-2 bottom-2 z-20 flex items-center gap-1 rounded-full px-2 py-1 text-xs shadow-sm'>
          <PlayCircleIcon aria-hidden='true' className='size-3.5' weight='fill' />
          Reel
        </span>
      ) : null}

      {stats ? (
        <span className='pointer-events-none absolute inset-0 z-20 flex items-center justify-center p-2'>
          {/* A phone column is 138px wide at 320px, narrower than three counts in one row. The chip
              therefore wraps and tightens below `sm` instead of hanging out of the frame, where
              `overflow-hidden` used to cut the third number off. */}
          <span className='bg-background/90 text-foreground flex max-w-full flex-wrap items-center justify-center gap-x-2 gap-y-1 rounded-lg px-2 py-1.5 text-xs font-medium shadow-sm opacity-0 transition-opacity duration-150 group-hover:opacity-100 group-focus-visible:opacity-100 motion-reduce:transition-none pointer-coarse:opacity-100 sm:gap-x-3 sm:px-3'>
            <span className='flex items-center gap-1 tabular-nums sm:gap-1.5'>
              <EyeIcon aria-hidden='true' className='size-3.5 shrink-0 sm:size-4' weight='fill' />
              {formatCount(stats.views)}
            </span>

            <span className='flex items-center gap-1 tabular-nums sm:gap-1.5'>
              <HeartIcon aria-hidden='true' className='size-3.5 shrink-0 sm:size-4' weight='fill' />
              {formatCount(stats.likes)}
            </span>

            <span className='flex items-center gap-1 tabular-nums sm:gap-1.5'>
              <ChatCircleIcon aria-hidden='true' className='size-3.5 shrink-0 sm:size-4' weight='fill' />
              {formatCount(stats.comments)}
            </span>
          </span>
        </span>
      ) : (
        !hasActions && !selectable && (
          <span className='pointer-events-none absolute inset-0 z-20 flex items-center justify-center p-2'>
            <span className='bg-background/90 text-foreground flex max-w-full items-center gap-1.5 rounded-lg px-2 py-1.5 text-xs font-medium shadow-sm opacity-0 transition-opacity duration-150 group-hover:opacity-100 group-focus-visible:opacity-100 motion-reduce:transition-none pointer-coarse:opacity-100 sm:gap-2 sm:px-3'>
              {PlatformIcon ? <PlatformIcon aria-hidden='true' className='size-4 shrink-0' /> : null}
              <span className='truncate'>{meta}</span>
            </span>
          </span>
        )
      )}
      </button>

      {/* The checkbox is a marker, not the only hit area: the whole card selects while this mode is
          on. It sits outside the card button because a button inside a button is not valid HTML. */}
      {selectable ? (
        <span
          aria-hidden='true'
          className={cn(
            'pointer-events-none absolute top-2.5 left-2.5 z-30 flex size-6 items-center justify-center rounded-full shadow-sm transition-all duration-150',
            selected
              ? 'bg-primary text-primary-foreground scale-100 shadow-md'
              : 'border-2 border-white/90 bg-black/35 text-transparent backdrop-blur-xs group-hover:scale-110 group-hover:border-white group-hover:bg-black/50'
          )}
        >
          <CheckIcon className={cn('size-3.5 transition-transform duration-150', selected ? 'scale-100' : 'scale-50 opacity-0')} weight='bold' />
        </span>
      ) : null}

      {/* A draft's two next moves take the centre on hover, in place of the title: the title is
          already the card's accessible name, and repeating it would crowd the buttons out. They sit
          outside the card button because a button inside a button is not valid HTML. */}
      {hasActions ? (
        <span className='pointer-events-none absolute inset-0 z-30 flex items-center justify-center gap-2 opacity-0 transition-opacity duration-150 group-hover:opacity-100 group-focus-within:opacity-100 motion-reduce:transition-none pointer-coarse:opacity-100'>
          {onEdit ? (
            <Button
              type='button'
              variant='secondary'
              size='icon-lg'
              aria-label={`Edit ${title}`}
              onClick={onEdit}
              className='pointer-events-auto rounded-full shadow-sm'
            >
              <PencilSimpleIcon aria-hidden='true' className='size-4' />
            </Button>
          ) : null}

          {onDelete ? (
            <Button
              type='button'
              variant='secondary'
              size='icon-lg'
              aria-label={`Delete ${title}`}
              onClick={onDelete}
              className='text-destructive hover:text-destructive pointer-events-auto rounded-full shadow-sm'
            >
              <TrashIcon aria-hidden='true' className='size-4' />
            </Button>
          ) : null}
        </span>
      ) : null}
    </div>
  )
}

export default MediaTile
