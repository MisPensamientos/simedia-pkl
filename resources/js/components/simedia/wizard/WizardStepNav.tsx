import { CheckIcon } from '@phosphor-icons/react'

import { WIZARD_STEPS } from '@/lib/wizard'
import { cn } from '@/lib/utils'
import type { WizardStep } from '@/types/wizard'

/**
 * Three-step navigation.
 *
 * The connector line sits behind the circles, the number inside them, and the label below. The
 * active step carries `aria-current="step"`; a step that is not yet reachable is disabled rather
 * than hidden, so the whole path stays visible from the first screen.
 */
export const WizardStepNav = ({
  current,
  completed,
  reachable,
  onSelect
}: {
  current: WizardStep
  completed: boolean[]
  reachable: number
  onSelect: (step: WizardStep) => void
}) => (
  <nav aria-label='Content creation steps'>
    <div className='relative isolate'>
      <div
        aria-hidden='true'
        className='bg-border pointer-events-none absolute top-3.5 z-0 h-px -translate-y-1/2 rounded-full'
        style={{ left: `${50 / WIZARD_STEPS.length}%`, right: `${50 / WIZARD_STEPS.length}%` }}
      >
        <div
          className='bg-primary h-full rounded-full transition-[width] duration-300 ease-out'
          style={{ width: `${WIZARD_STEPS.length > 1 ? (current / (WIZARD_STEPS.length - 1)) * 100 : 0}%` }}
        />
      </div>

      <ol
        className='relative z-10 grid min-w-0 gap-2 md:gap-10'
        style={{ gridTemplateColumns: `repeat(${WIZARD_STEPS.length}, minmax(0, 1fr))` }}
      >
        {WIZARD_STEPS.map((label, index) => {
          const isActive = index === current
          const isComplete = Boolean(completed[index])
          const isReachable = index <= reachable
          const isMuted = !isReachable && !isActive && !isComplete

          return (
            <li key={label} className='min-w-0'>
              <button
                type='button'
                disabled={!isReachable}
                onClick={() => onSelect(index as WizardStep)}
                aria-current={isActive ? 'step' : undefined}
                className={cn(
                  'group focus-visible:ring-ring flex w-full min-w-0 flex-col items-center gap-2 rounded-md focus-visible:ring-2 focus-visible:outline-none',
                  isMuted && 'cursor-not-allowed opacity-60'
                )}
              >
                <span
                  className={cn(
                    'flex size-7 shrink-0 items-center justify-center rounded-full border text-xs font-medium transition-all duration-300',
                    isActive && 'border-primary bg-primary text-primary-foreground',
                    !isActive && isComplete && 'border-primary/30 bg-background text-primary',
                    !isActive && !isComplete && 'border-border bg-background text-muted-foreground',
                    isReachable && !isActive && 'group-hover:border-primary/55 group-hover:bg-background'
                  )}
                >
                  {isComplete && !isActive ? <CheckIcon aria-hidden='true' className='size-3.5' /> : index + 1}
                </span>
                <span
                  className={cn(
                    'w-full truncate text-[10px] leading-none transition-colors sm:text-[11px] md:text-xs',
                    isActive || isComplete ? 'text-foreground font-medium' : 'text-muted-foreground'
                  )}
                >
                  <span className='sm:hidden'>{label === 'Publication' ? 'Publish' : label}</span>
                  <span className='hidden sm:inline'>{label}</span>
                </span>
              </button>
            </li>
          )
        })}
      </ol>
    </div>
  </nav>
)

export default WizardStepNav
