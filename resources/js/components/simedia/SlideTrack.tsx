import { Children } from 'react'
import type { ReactNode } from 'react'

import { cn } from '@/lib/utils'

/**
 * One row of slides that moves sideways, so the next slide arrives from the edge instead of
 * replacing the current one in place. The frame clips it; every slide is exactly one frame wide,
 * which is what makes `translateX(-index * 100%)` land on a slide boundary.
 *
 * The motion is a plain CSS transition, so `prefers-reduced-motion` switches it off through the
 * rule in `app.css` without any code here.
 */
export const SlideTrack = ({
  index,
  children,
  className
}: {
  index: number
  children: ReactNode
  className?: string
}) => (
  <div
    className={cn('flex h-full w-full overflow-visible transition-transform duration-300 ease-out', className)}
    style={{ transform: `translateX(-${index * 100}%)` }}
  >
    {Children.map(children, (child) => (
      <div className='flex h-full w-full min-w-full shrink-0 basis-full items-center justify-center overflow-hidden'>{child}</div>
    ))}
  </div>
)

export default SlideTrack
