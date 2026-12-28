import { cn } from '@/lib/utils'

/**
 * Geometric "S" icon mark formed by two offset slide bars inside a rounded square.
 * Uses `currentColor` and CSS background variable so light and dark themes stay razor-sharp.
 */
export const SimediaMark = ({ className }: { className?: string }) => (
  <svg
    viewBox='0 0 64 64'
    fill='none'
    xmlns='http://www.w3.org/2000/svg'
    aria-hidden='true'
    className={cn('size-8 shrink-0', className)}
  >
    <rect x='2' y='2' width='60' height='60' rx='14' className='fill-foreground' />
    <rect x='22' y='18' width='28' height='11' rx='3' className='fill-background' />
    <rect x='14' y='35' width='28' height='11' rx='3' className='fill-background' />
  </svg>
)

/**
 * Full horizontal lockup: geometric mark + lowercase geometric grotesk "simedia" wordmark.
 */
export const SimediaLogo = ({
  className,
  markClassName,
  textClassName
}: {
  className?: string
  markClassName?: string
  textClassName?: string
}) => (
  <span className={cn('inline-flex items-center gap-2.5 select-none', className)}>
    <SimediaMark className={markClassName} />
    <span className={cn('font-heading text-2xl leading-none font-bold tracking-tight lowercase', textClassName)}>
      simedia
    </span>
  </span>
)

export default SimediaLogo
