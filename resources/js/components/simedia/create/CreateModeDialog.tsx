import { PencilSimpleLineIcon, SparkleIcon } from '@phosphor-icons/react'

import { Input } from '@/components/ui/input'
import { MAX_SLIDES, clampSlideCount } from '@/lib/ai-process'
import { cn } from '@/lib/utils'

export type CreateMode = 'manual' | 'ai'

const MODES: { value: CreateMode; label: string; description: string; icon: typeof PencilSimpleLineIcon; available: boolean }[] = [
  {
    value: 'manual',
    label: 'Manual',
    description: 'Write your own post',
    icon: PencilSimpleLineIcon,
    available: true
  },
  {
    value: 'ai',
    label: 'Generate with AI',
    description: 'Describe the post and let AI draft it',
    icon: SparkleIcon,
    available: true
  }
]

/**
 * Mode step of the setup.
 *
 * Rows, not cards: at two options a list is faster to scan than a grid of tiles, and no icon needs
 * a box around it. The slide count belongs to the generated draft, so it sits in the AI row and is
 * only rendered once that row is chosen — manual work never sees a field it does not use.
 */
export const CreateModeDialog = ({
  selected,
  slideCount,
  onSelect,
  onSlideCountChange
}: {
  selected: CreateMode | null
  slideCount: number
  onSelect: (mode: CreateMode) => void
  onSlideCountChange: (count: number) => void
}) => (
  <ul className='border-border my-auto flex flex-col'>
    {MODES.map((mode) => {
      const active = selected === mode.value
      const showsCount = mode.value === 'ai' && active

      return (
        <li key={mode.value} className='border-border border-b last:border-b-0'>
          <div
            className={cn(
              'flex w-full items-center gap-3 px-5 py-3 transition-colors',
              mode.available ? (active ? 'bg-muted' : 'hover:bg-muted/60') : 'opacity-55'
            )}
          >
            <button
              type='button'
              disabled={!mode.available}
              aria-pressed={active}
              onClick={() => onSelect(mode.value)}
              className={cn(
                'focus-visible:ring-ring flex min-w-0 flex-1 items-center gap-3 text-left focus-visible:ring-2 focus-visible:outline-none focus-visible:ring-inset',
                !mode.available && 'cursor-not-allowed'
              )}
            >
              <mode.icon aria-hidden='true' className='text-muted-foreground size-4 shrink-0' />

              <span className='flex min-w-0 flex-1 flex-col'>
                <span className='text-foreground text-sm font-medium'>{mode.label}</span>
                <span className='text-muted-foreground text-xs'>{mode.description}</span>
              </span>
            </button>

            {showsCount ? (
              <label className='flex shrink-0 items-center gap-2 text-sm'>
                <span className='text-muted-foreground sr-only'>Slides</span>
                <Input
                  type='number'
                  inputMode='numeric'
                  min={1}
                  max={MAX_SLIDES}
                  step={1}
                  value={slideCount > 0 ? String(slideCount) : ''}
                  onChange={(event) => onSlideCountChange(Number(clampSlideCount(event.target.value)))}
                  aria-label='Slides'
                  className='h-8 w-14 text-center'
                />
                <span className='text-muted-foreground text-xs'>slides</span>
              </label>
            ) : null}

            {active ? (
              <span
                aria-hidden='true'
                className='border-primary bg-primary flex size-4 shrink-0 items-center justify-center rounded-full border'
              >
                <span className='bg-primary-foreground size-1.5 rounded-full' />
              </span>
            ) : null}

            {!mode.available ? (
              <span className='text-muted-foreground shrink-0 text-[11px]'>Soon</span>
            ) : null}
          </div>
        </li>
      )
    })}
  </ul>
)

export default CreateModeDialog
