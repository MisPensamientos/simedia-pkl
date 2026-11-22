import { ArrowSquareOutIcon, CheckCircleIcon, CheckIcon, VideoCameraIcon, WarningCircleIcon } from '@phosphor-icons/react'

import { cn } from '@/lib/utils'

import type { ReferenceKind } from '@/types/wizard'

export type ReferenceQuality = 'good' | 'poor' | null

/**
 * The shared reference card for Create.
 *
 * The picture is a 4:3 cover, not the card background: the title and source sit on the card's own
 * surface, so a bright photograph cannot wash the label out. The external link is a sibling of the
 * select button, never a link inside a button.
 */
export const ReferenceCard = ({
  title,
  source,
  ago,
  imageUrl,
  url,
  quality,
  active,
  kind,
  isVideo = false,
  onSelect
}: {
  title: string
  source: string
  ago: string
  imageUrl: string | null
  url: string | null
  quality: ReferenceQuality
  active: boolean
  kind: ReferenceKind
  isVideo?: boolean
  onSelect: () => void
}) => {
  const meta = [source, ago].filter(Boolean).join(' · ')

  return (
    <div className='relative h-full min-w-0'>
      <button
        type='button'
        aria-pressed={active}
        aria-label={`${title}. ${meta}`}
        onClick={onSelect}
        className={cn(
          'group focus-visible:ring-ring bg-card flex h-full w-full flex-col overflow-hidden rounded-xl border text-left transition-[border-color,transform] duration-200 focus-visible:ring-2 focus-visible:outline-none motion-safe:hover:-translate-y-0.5',
          active ? 'border-primary ring-primary ring-2 ring-inset' : 'border-border hover:border-foreground/30'
        )}
      >
        <span className='bg-muted relative aspect-[4/3] block w-full shrink-0 overflow-hidden'>
          {imageUrl === null ? (
            <span className='text-muted-foreground flex size-full items-center justify-center text-xs'>No image</span>
          ) : (
            <img
              src={imageUrl}
              alt=''
              decoding='async'
              loading='lazy'
              className='size-full object-cover transition-transform duration-300 group-hover:scale-[1.02] motion-reduce:transition-none'
            />
          )}

          {active ? (
            <span className='bg-primary text-primary-foreground absolute top-2 right-2 flex size-6 items-center justify-center rounded-full'>
              <CheckIcon aria-hidden='true' className='size-3.5' weight='bold' />
            </span>
          ) : null}

          {isVideo ? (
            <span
              aria-label='Reels video'
              className='bg-foreground/80 text-background absolute right-2 bottom-2 inline-flex items-center gap-1 rounded-md px-1.5 py-0.5 text-[10px] font-semibold backdrop-blur-xs'
            >
              <VideoCameraIcon aria-hidden='true' className='size-3' weight='fill' />
              Reels
            </span>
          ) : null}
        </span>

        <span className='flex grow flex-col gap-1 p-3'>
          {quality ? (
            <span className='flex items-center gap-1.5 text-xs font-medium'>
              <span
                className={cn(
                  'flex size-4 items-center justify-center rounded-full',
                  quality === 'good' ? 'bg-brand text-brand-foreground' : 'bg-destructive text-destructive-foreground'
                )}
              >
                {quality === 'good' ? (
                  <CheckCircleIcon aria-hidden='true' className='size-3' weight='fill' />
                ) : (
                  <WarningCircleIcon aria-hidden='true' className='size-3' weight='fill' />
                )}
              </span>
              <span className={quality === 'good' ? 'text-brand' : 'text-destructive'}>
                {quality === 'good' ? 'Good reference' : 'Not recommended'}
              </span>
            </span>
          ) : null}

          <span className='text-foreground line-clamp-2 text-sm leading-5 font-medium'>{title}</span>
          {meta ? <span className='text-muted-foreground truncate text-xs'>{meta}</span> : null}
        </span>
      </button>

      {url ? (
        <a
          href={url}
          target='_blank'
          rel='noopener noreferrer'
          aria-label={kind === 'news' ? 'Open article in a new tab' : 'Open post on Instagram'}
          className='bg-background text-foreground focus-visible:ring-ring hover:bg-muted absolute top-2 left-2 z-20 flex size-7 items-center justify-center rounded-md border border-border shadow-sm transition-colors focus-visible:ring-2 focus-visible:outline-none'
        >
          <ArrowSquareOutIcon aria-hidden='true' className='size-4' />
        </a>
      ) : null}
    </div>
  )
}
