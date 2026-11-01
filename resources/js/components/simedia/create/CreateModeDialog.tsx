import { NewspaperIcon, PencilSimpleLineIcon, ShareNetworkIcon } from '@phosphor-icons/react'

import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog'
import { cn } from '@/lib/utils'

export type CreateMode = 'manual' | 'news' | 'social'

const MODES: { value: CreateMode; label: string; description: string; icon: typeof PencilSimpleLineIcon; available: boolean }[] = [
  {
    value: 'manual',
    label: 'Manual',
    description: 'Write your own post',
    icon: PencilSimpleLineIcon,
    available: true
  },
  {
    value: 'news',
    label: 'From a news article',
    description: 'Start from a published story',
    icon: NewspaperIcon,
    available: false
  },
  {
    value: 'social',
    label: 'From social media',
    description: 'Reuse an existing post',
    icon: ShareNetworkIcon,
    available: false
  }
]

/**
 * Mode picker, shown before the account step.
 *
 * Rows, not cards: at three options a list is faster to scan than a grid of tiles, and no icon
 * needs a box around it. A row that is not available says so in words rather than being a dead
 * button without explanation.
 */
export const CreateModeDialog = ({
  onSelect,
  onClose
}: {
  onSelect: (mode: CreateMode) => void
  onClose: () => void
}) => (
  <Dialog open onOpenChange={(open) => !open && onClose()}>
    <DialogContent className='w-[420px]! max-w-[calc(100vw-2rem)]! gap-0 p-0'>
      <div className='flex flex-col gap-1 px-5 pt-5 pb-4'>
        <DialogTitle className='font-heading text-2xl leading-8 font-semibold'>Create content</DialogTitle>
        <DialogDescription className='text-muted-foreground text-sm'>
          Start from scratch, or from a news article.
        </DialogDescription>
      </div>

      <ul className='border-border flex flex-col border-t'>
        {MODES.map((mode) => (
          <li key={mode.value} className='border-border border-b last:border-b-0'>
            <button
              type='button'
              disabled={!mode.available}
              onClick={() => onSelect(mode.value)}
              className={cn(
                'focus-visible:ring-ring flex w-full items-center gap-3 px-5 py-3 text-left transition-colors focus-visible:ring-2 focus-visible:outline-none focus-visible:ring-inset',
                mode.available ? 'hover:bg-muted/60' : 'cursor-not-allowed opacity-55'
              )}
            >
              <mode.icon aria-hidden='true' className='text-muted-foreground size-4 shrink-0' />

              <span className='flex min-w-0 flex-1 flex-col'>
                <span className='text-foreground text-sm font-medium'>{mode.label}</span>
                <span className='text-muted-foreground text-xs'>{mode.description}</span>
              </span>

              {mode.available ? (
                <span aria-hidden='true' className='text-muted-foreground text-sm'>
                  →
                </span>
              ) : (
                <span className='text-muted-foreground shrink-0 text-[11px]'>Soon</span>
              )}
            </button>
          </li>
        ))}
      </ul>
    </DialogContent>
  </Dialog>
)

export default CreateModeDialog
