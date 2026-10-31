import type { ReactNode } from 'react'

import { CircleDashedIcon, WarningIcon } from '@phosphor-icons/react'

import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert'
import { cn } from '@/lib/utils'

export const SimediaPageHeader = ({
  title,
  description,
  actions
}: {
  title: string
  description: string
  actions?: ReactNode
}) => (
  <div className='flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between'>
    <div className='flex max-w-2xl flex-col gap-1.5'>
      <h1 className='font-heading text-2xl leading-8 font-medium sm:text-[1.75rem] sm:leading-9'>{title}</h1>
      <p className='text-muted-foreground text-sm text-balance'>{description}</p>
    </div>
    {actions && <div className='flex shrink-0 items-center gap-2'>{actions}</div>}
  </div>
)

export const SimediaSection = ({
  title,
  children,
  className,
  action
}: {
  title?: string
  children: ReactNode
  className?: string
  action?: ReactNode
}) => (
  <section className={cn('flex flex-col gap-3', className)}>
    {title && (
      <div className='flex items-center justify-between gap-3'>
        <h2 className='font-heading text-lg font-medium'>{title}</h2>
        {action}
      </div>
    )}
    {children}
  </section>
)

export const SimediaErrorBanner = ({
  children,
  title = 'Something went wrong'
}: {
  children: ReactNode
  title?: string
}) => (
  <Alert variant='destructive'>
    <WarningIcon />
    <AlertTitle>{title}</AlertTitle>
    <AlertDescription>{children}</AlertDescription>
  </Alert>
)

/**
 * Pairs a piece of content with the badge that describes it.
 *
 * The badge never shrinks, so a long title cannot squash it; `min-w-0` on the content side lets the
 * content wrap instead of pushing the badge off the row.
 */
export const SimediaBadgeRow = ({
  children,
  badge,
  align = 'start',
  className
}: {
  children: ReactNode
  badge: ReactNode
  align?: 'start' | 'center'
  className?: string
}) => (
  <div
    className={cn('flex flex-wrap justify-between gap-2', align === 'center' ? 'items-center' : 'items-start', className)}
  >
    <div className='flex min-w-0 grow flex-col gap-1'>{children}</div>
    <div className='flex shrink-0 items-center gap-2'>{badge}</div>
  </div>
)

export const SimediaEmptyState = ({
  icon,
  title,
  description,
  action
}: {
  icon?: ReactNode
  title: string
  description: string
  action?: ReactNode
}) => (
  <div className='flex flex-col items-center justify-center gap-3 px-6 py-12 text-center'>
    <div className='bg-muted text-muted-foreground flex size-10 items-center justify-center rounded-full'>
      {icon ?? <CircleDashedIcon className='size-5' />}
    </div>
    <div className='flex flex-col gap-1'>
      <p className='text-sm font-medium'>{title}</p>
      <p className='text-muted-foreground max-w-md text-sm text-balance'>{description}</p>
    </div>
    {action}
  </div>
)
