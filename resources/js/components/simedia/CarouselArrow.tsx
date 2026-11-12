import { CaretLeftIcon, CaretRightIcon } from '@phosphor-icons/react'

import { cn } from '@/lib/utils'

/**
 * One arrow shape for every carousel: an inverse-surface circle with a bold caret.
 *
 * `overlay` keeps the full-height hit area beside a picture; `compact` floats the circle itself
 * over a strip or canvas. Both use the same circle and ink, so a carousel arrow never changes
 * character between the Content page, the wizard, and the reference picker.
 */
export const CarouselArrow = ({
  direction,
  label,
  onClick,
  disabled = false,
  variant = 'overlay',
  className
}: {
  direction: 'left' | 'right'
  label: string
  onClick: () => void
  disabled?: boolean
  variant?: 'overlay' | 'compact'
  className?: string
}) => {
  const Icon = direction === 'left' ? CaretLeftIcon : CaretRightIcon

  return (
    <button
      type='button'
      aria-label={label}
      disabled={disabled}
      onClick={onClick}
      className={cn(
        'group focus-visible:outline-none disabled:cursor-default',
        variant === 'overlay'
          ? cn(
              'absolute inset-y-0 z-[5] flex w-16 items-center',
              direction === 'left' ? 'left-0 justify-start pl-3' : 'right-0 justify-end pr-3'
            )
          : cn('absolute top-1/2 z-[5] -translate-y-1/2', direction === 'left' ? 'left-1' : 'right-1'),
        className
      )}
    >
      <span
        className={cn(
          'bg-foreground text-background flex items-center justify-center rounded-full shadow-sm transition-colors group-hover:bg-foreground/90 group-focus-visible:ring-2 group-focus-visible:ring-ring',
          variant === 'compact' ? 'size-9' : 'size-10',
          disabled && 'opacity-40'
        )}
      >
        <Icon aria-hidden='true' weight='bold' className={variant === 'compact' ? 'size-4' : 'size-5'} />
      </span>
    </button>
  )
}

export default CarouselArrow
