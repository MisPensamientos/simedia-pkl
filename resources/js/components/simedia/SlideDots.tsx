import { cn } from '@/lib/utils'

/**
 * Where the viewer is in a carousel, drawn as dots instead of a `1 / 3` counter.
 *
 * The dots take the caller's text colour and sit on the dark pill above the picture, so they read
 * the same over any photo. The inactive dots stay at 60% rather than fading away: a dot you cannot
 * see tells you nothing about how many slides are left.
 *
 * The dots are decorative — the position is announced by the `aria-live` text beside them, because
 * a shade difference alone says nothing to a screen reader.
 */
export const SlideDots = ({
  count,
  index,
  onSelect,
  className
}: {
  count: number
  index: number
  /** When supplied, each dot becomes a button that jumps directly to that slide. */
  onSelect?: (index: number) => void
  className?: string
}) => {
  if (count < 2) {
    return null
  }

  if (onSelect) {
    return (
      <span className={cn('inline-flex items-center gap-1', className)}>
        {Array.from({ length: count }, (_, dot) => (
          <button
            key={dot}
            type='button'
            aria-label={`Go to slide ${dot + 1}`}
            aria-current={dot === index ? 'true' : undefined}
            onClick={(event) => {
              event.stopPropagation()
              onSelect(dot)
            }}
            className='focus-visible:ring-ring flex size-4 cursor-pointer items-center justify-center rounded-full focus-visible:ring-2 focus-visible:outline-none'
          >
            <span
              aria-hidden='true'
              className={cn(
                'size-2 rounded-full bg-current transition-[opacity,transform] duration-150',
                dot === index ? 'scale-110 opacity-100' : 'opacity-60 hover:opacity-90'
              )}
            />
          </button>
        ))}
      </span>
    )
  }

  return (
    <span aria-hidden='true' className={cn('inline-flex items-center gap-1.5', className)}>
      {Array.from({ length: count }, (_, dot) => (
        <span
          key={dot}
          className={cn(
            'size-2 rounded-full bg-current transition-opacity',
            dot === index ? 'opacity-100' : 'opacity-60'
          )}
        />
      ))}
    </span>
  )
}

export default SlideDots
