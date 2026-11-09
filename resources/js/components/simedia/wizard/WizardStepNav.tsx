import { CheckIcon } from '@phosphor-icons/react'

import { WIZARD_STEPS } from '@/lib/wizard'
import { cn } from '@/lib/utils'
import type { WizardStep } from '@/types/wizard'

/**
 * Step navigation, shared by the wizard and the Create setup.
 *
 * The connector line sits behind the circles, the number inside them, and the label below. The
 * active step carries `aria-current="step"`; a step that is not yet reachable is disabled rather
 * than hidden, so the whole path stays visible from the first screen.
 *
 * `steps` defaults to the wizard's three; the setup passes its own shorter path when a manual draft
 * never needs a source or a reference.
 */
export const WizardStepNav = ({
  current,
  completed,
  reachable,
  onSelect,
  steps = WIZARD_STEPS,
  ariaLabel = 'Content creation steps'
}: {
  current: WizardStep
  completed: boolean[]
  reachable: number
  onSelect: (step: WizardStep) => void
  steps?: readonly string[]
  ariaLabel?: string
}) => (
  <nav aria-label={ariaLabel}>
    <div className='relative isolate'>
      <div
        aria-hidden='true'
        className='bg-border pointer-events-none absolute top-3.5 z-0 h-px -translate-y-1/2 rounded-full'
        style={{ left: `${50 / steps.length}%`, right: `${50 / steps.length}%` }}
      >
        <div
          className='bg-primary h-full rounded-full transition-[width] duration-300 ease-out'
          style={{ width: `${steps.length > 1 ? (current / (steps.length - 1)) * 100 : 0}%` }}
        />
      </div>

      <ol
        className='relative z-10 grid min-w-0 gap-2 md:gap-10'
        style={{ gridTemplateColumns: `repeat(${steps.length}, minmax(0, 1fr))` }}
      >
        {steps.map((label, index) => {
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
                {/* Only the step being answered names itself. Seven names do not fit one row, and a
                    truncated name ("A", "F") says less than no name at all.

                    The label is sized by its text, not by the column. A full-width span in a 22px
                    column let a 35px word paint from the column's left edge, pushing the name about
                    7px right of its dot; centring it on the dot is what makes the two read as one. */}
                <span
                  aria-hidden='true'
                  className={cn(
                    'text-center text-[10px] leading-tight whitespace-nowrap transition-colors sm:text-[11px] md:text-xs',
                    isActive ? 'text-foreground font-medium' : 'invisible'
                  )}
                >
                  {label}
                </span>
                <span className='sr-only'>{`Step ${index + 1}: ${label}`}</span>
              </button>
            </li>
          )
        })}
      </ol>
    </div>
  </nav>
)

export default WizardStepNav
