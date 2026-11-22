import { CheckIcon } from '@phosphor-icons/react'

import { cn } from '@/lib/utils'

/** One numbered step in the Batch workflow. */
export const BatchStepCard = ({
  step,
  title,
  description,
  complete = false,
  action,
  children
}: {
  step: number
  title: string
  description: string
  complete?: boolean
  action?: React.ReactNode
  children: React.ReactNode
}) => (
  <section className='border-border bg-card flex flex-col gap-4 rounded-xl border p-4 sm:p-5'>
    <div className='flex items-start justify-between gap-3'>
      <div className='flex min-w-0 items-start gap-3'>
        <span
          aria-hidden='true'
          className={cn(
            'flex size-8 shrink-0 items-center justify-center rounded-full text-sm font-semibold',
            complete ? 'bg-primary text-primary-foreground' : 'bg-muted text-muted-foreground'
          )}
        >
          {complete ? <CheckIcon className='size-4' weight='bold' /> : step}
        </span>
        <div className='flex min-w-0 flex-col gap-0.5'>
          <h2 className='text-sm font-medium'>{title}</h2>
          <p className='text-muted-foreground text-xs leading-5'>{description}</p>
        </div>
      </div>
      {action}
    </div>
    {children}
  </section>
)

export default BatchStepCard
