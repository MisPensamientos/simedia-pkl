import { CheckIcon, SpinnerIcon } from '@phosphor-icons/react'

import { AI_PROCESS_STAGES, aiProcessProgress } from '@/lib/ai-process'
import { cn } from '@/lib/utils'

/** The wizard's stage view, reused inside the Sentiment detail without its dialog chrome. */
export const GenerationProgress = ({ phase }: { phase: 'writing' | 'drawing' | null }) => {
  const current = phase === 'drawing' ? 3 : 2

  return (
    <div role='status' aria-live='polite' className='border-border flex flex-col gap-3 rounded-lg border p-4'>
      <div className='flex items-center justify-between gap-3'>
        <p className='text-sm font-medium'>Generating with AI</p>
        <span className='text-muted-foreground text-xs tabular-nums'>
          {current} of {AI_PROCESS_STAGES.length}
        </span>
      </div>

      <div
        role='progressbar'
        aria-valuemin={0}
        aria-valuemax={AI_PROCESS_STAGES.length}
        aria-valuenow={current}
        aria-label='Draft generation progress'
        className='bg-muted h-1.5 overflow-hidden rounded-full'
      >
        <div
          className='bg-primary h-full rounded-full transition-[width] duration-500 ease-out motion-reduce:transition-none'
          style={{ width: `${aiProcessProgress(current)}%` }}
        />
      </div>

      <ol className='flex flex-col gap-1.5'>
        {AI_PROCESS_STAGES.map((stage, index) => {
          const complete = index < current
          const active = index === current

          return (
            <li key={stage.id} className='flex items-center gap-2 text-xs'>
              <span
                className={cn(
                  'flex size-5 shrink-0 items-center justify-center rounded-full border',
                  complete && 'border-primary bg-primary text-primary-foreground',
                  active && 'border-primary text-primary',
                  !complete && !active && 'border-border text-muted-foreground'
                )}
              >
                {complete ? (
                  <CheckIcon aria-hidden='true' className='size-3' weight='bold' />
                ) : active ? (
                  <SpinnerIcon aria-hidden='true' className='size-3 animate-spin motion-reduce:animate-none' />
                ) : (
                  <span className='text-[10px]'>{index + 1}</span>
                )}
              </span>
              <span className={cn(!complete && !active && 'text-muted-foreground')}>{stage.label}</span>
            </li>
          )
        })}
      </ol>
    </div>
  )
}
