import {
  ArrowSquareOutIcon,
  CheckCircleIcon,
  CheckIcon,
  WarningCircleIcon
} from '@phosphor-icons/react'

import { cn } from '@/lib/utils'

export type ReferenceQuality = 'good' | 'poor' | null
export type ReferenceKind = 'news' | 'instagram'

/** The shared reference poster: used by Create and Batch. */
export const ReferenceCard = ({
  title,
  source,
  ago,
  imageUrl,
  url,
  quality,
  active,
  kind,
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
  onSelect: () => void
}) => {
  const meta = [source, ago].filter(Boolean).join(' · ')

  return (
    <div className='relative min-w-0'>
      <button
        type='button'
        aria-pressed={active}
        onClick={onSelect}
        className={cn(
          'focus-visible:ring-ring group relative block aspect-[3/4] w-full overflow-hidden rounded-lg text-left focus-visible:ring-2 focus-visible:outline-none',
          active ? 'ring-primary ring-2 ring-inset' : 'ring-foreground/10 ring-1 ring-inset'
        )}
      >
        {imageUrl ? (
          <img
            src={imageUrl}
            alt=''
            decoding='async'
            loading='lazy'
            className='absolute inset-0 size-full object-cover transition-transform duration-200 group-hover:scale-[1.02] motion-reduce:transition-none'
          />
        ) : (
          <span className='bg-muted absolute inset-0 block' />
        )}

        <span
          aria-hidden='true'
          className='absolute inset-x-0 bottom-0 h-1/2 bg-[linear-gradient(to_top,var(--scrim),transparent)]'
        />

        <span className='absolute inset-x-0 bottom-0 flex flex-col gap-0.5 p-3'>
          {quality ? (
            <span className='mb-0.5 flex items-center gap-1.5 text-xs font-medium text-white'>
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
              {quality === 'good' ? 'Good reference' : 'Not recommended'}
            </span>
          ) : null}

          <span className='line-clamp-3 text-sm leading-5 font-semibold text-white'>{title}</span>
          {meta ? <span className='truncate text-xs text-white/75'>{meta}</span> : null}
        </span>

        {active ? (
          <span className='bg-primary text-primary-foreground absolute top-2 right-2 flex size-6 items-center justify-center rounded-full'>
            <CheckIcon aria-hidden='true' className='size-3.5' weight='bold' />
          </span>
        ) : null}
      </button>

      {url ? (
        <a
          href={url}
          target='_blank'
          rel='noopener noreferrer'
          aria-label={kind === 'news' ? 'Open article in a new tab' : 'Open post on Instagram'}
          className='bg-background text-foreground focus-visible:ring-ring absolute top-2 left-2 z-20 flex size-7 items-center justify-center rounded-md shadow-sm transition-colors hover:bg-muted focus-visible:ring-2 focus-visible:outline-none'
        >
          <ArrowSquareOutIcon aria-hidden='true' className='size-4' />
        </a>
      ) : null}
    </div>
  )
}

export default ReferenceCard
