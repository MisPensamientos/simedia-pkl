import { useState } from 'react'
import { CaretDownIcon } from '@phosphor-icons/react'

import { Button } from '@/components/ui/button'
import { useLocale } from '@/components/LocaleProvider'
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover'
import { ScrollArea } from '@/components/ui/scroll-area'
import { Skeleton } from '@/components/ui/skeleton'
import { imageStyleLabel, useImageStyles, type ImageStyleOption } from '@/hooks/use-image-styles'
import { cn } from '@/lib/utils'

/**
 * Fallback swatch per family, built from theme tokens.
 *
 * Shown behind each preview thumbnail while it loads, or if a newly added server style does not
 * yet have a static preview asset under `/images/styles/{value}.webp`.
 */
const FAMILY_SWATCH: Record<string, string> = {
  Photographic: 'bg-gradient-to-br from-chart-4 via-muted to-chart-1',
  Cinematic: 'bg-gradient-to-br from-foreground via-chart-3 to-chart-1',
  Illustrated: 'bg-gradient-to-br from-chart-2 via-chart-3 to-chart-4',
  Stylised: 'bg-gradient-to-br from-chart-5 via-chart-1 to-chart-2'
}

const FAMILY_ORDER = ['Photographic', 'Cinematic', 'Illustrated', 'Stylised']

const swatchFor = (group: string): string => FAMILY_SWATCH[group] ?? 'bg-muted'

const stylePreviewSrc = (value: string): string => `/images/styles/${value}.webp`

const StyleThumb = ({
  value,
  group,
  className
}: {
  value: string
  group: string
  className?: string
}) => {
  const [failedSrc, setFailedSrc] = useState<string | null>(null)
  const src = stylePreviewSrc(value)
  const failed = failedSrc === src

  return (
    <span aria-hidden='true' className={cn('relative block overflow-hidden', swatchFor(group), className)}>
      {!failed && (
        <img
          src={src}
          alt=''
          loading='lazy'
          decoding='async'
          onError={() => setFailedSrc(src)}
          className='size-full object-cover'
        />
      )}
    </span>
  )
}

/**
 * The style catalogue, grouped by family.
 *
 * Selection is a radio in behaviour, not in markup: each card is a button that reports the chosen
 * value, and the caller owns it. The grid stays inside whatever surface opened it — the reference
 * step or the media tab.
 */
export const ImageStylePicker = ({
  value,
  onChange,
  options,
  status,
  disabled = false,
  className
}: {
  value: string | null
  onChange: (value: string) => void
  /** Passed in when the caller already holds the catalogue, so two pickers share one fetch. */
  options?: ImageStyleOption[]
  status?: 'loading' | 'ready' | 'fallback'
  disabled?: boolean
  className?: string
}) => {
  const { t } = useLocale()
  const loaded = useImageStyles()
  const list = options ?? loaded.options
  const state = status ?? loaded.status

  if (state === 'loading') {
    return (
      <div className={cn('grid grid-cols-2 gap-2 sm:grid-cols-4', className)} aria-label={t('Loading image styles')}>
        {[0, 1, 2, 3, 4, 5, 6, 7].map((index) => (
          <Skeleton key={index} className='h-[124px] w-full rounded-md' />
        ))}
      </div>
    )
  }

  const families = FAMILY_ORDER.map((family) => ({
    family,
    items: list.filter((option) => option.group === family)
  })).filter((entry) => entry.items.length > 0)

  return (
    <div className={cn('flex flex-col gap-3', className)}>
      {state === 'fallback' && (
        <p className='text-muted-foreground text-[11px] leading-4'>
          The full catalogue could not be loaded. These styles are still available.
        </p>
      )}

      {families.map(({ family, items }) => (
        <div key={family} className='flex flex-col gap-1.5'>
          <span className='text-muted-foreground text-[11px] font-semibold'>{family}</span>

          <div className='grid grid-cols-2 gap-2 sm:grid-cols-4'>
            {items.map((option) => {
              const selected = option.value === value

              return (
                <button
                  key={option.value}
                  type='button'
                  aria-pressed={selected}
                  disabled={disabled}
                  onClick={() => onChange(option.value)}
                  title={option.description}
                  className={cn(
                    'focus-visible:ring-ring/50 flex flex-col gap-1.5 rounded-md border p-1.5 text-left transition-colors focus-visible:ring-2 focus-visible:outline-none',
                    selected ? 'border-primary bg-primary/5' : 'border-border hover:border-foreground/30',
                    disabled && 'cursor-not-allowed opacity-60'
                  )}
                >
                  <StyleThumb value={option.value} group={option.group} className='aspect-[4/3] w-full rounded-sm' />
                  <span className='text-xs leading-4 font-medium'>{option.label}</span>
                  <span className='text-muted-foreground line-clamp-2 text-[10px] leading-3'>{option.description}</span>
                </button>
              )
            })}
          </div>
        </div>
      ))}
    </div>
  )
}

/** The compact form: one button that names the current style and opens the grid. */
export const ImageStylePopover = ({
  value,
  onChange,
  disabled = false,
  align = 'start',
  label = 'Image style',
  className
}: {
  value: string | null
  onChange: (value: string) => void
  disabled?: boolean
  align?: 'start' | 'center' | 'end'
  label?: string
  className?: string
}) => {
  const { options } = useImageStyles()
  const current = options.find((option) => option.value === value) ?? options[0]

  return (
    <Popover>
      <PopoverTrigger
        render={
          <Button
            type='button'
            variant='outline'
            size='sm'
            disabled={disabled}
            aria-label={`${label}: ${imageStyleLabel(options, value)}`}
            className={cn('h-8 gap-1.5 px-2 text-sm font-normal', className)}
          />
        }
      >
        <StyleThumb
          value={current?.value ?? 'photo'}
          group={current?.group ?? ''}
          className='size-4 shrink-0 rounded-sm'
        />
        <span className='max-w-[8rem] truncate'>{imageStyleLabel(options, value)}</span>
        <CaretDownIcon aria-hidden='true' className='text-muted-foreground size-3.5' />
      </PopoverTrigger>

      <PopoverContent align={align} className='w-[min(92vw,32rem)] p-0'>
        <ScrollArea className='h-[min(70vh,28rem)]'>
          <div className='p-3 pr-4'>
            <ImageStylePicker value={value} onChange={onChange} options={options} />
          </div>
        </ScrollArea>
      </PopoverContent>
    </Popover>
  )
}

export default ImageStylePicker
