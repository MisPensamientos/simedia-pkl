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
  className
}: {
  count: number
  index: number
  className?: string
}) => {
  if (count < 2) {
    return null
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
