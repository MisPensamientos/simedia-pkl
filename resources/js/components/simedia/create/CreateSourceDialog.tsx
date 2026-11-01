import { InstagramLogoIcon, NewspaperIcon } from '@phosphor-icons/react'

import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog'

export type ReferenceKind = 'news' | 'instagram'

const SOURCES: { value: ReferenceKind; label: string; description: string; icon: typeof NewspaperIcon }[] = [
  {
    value: 'news',
    label: 'From an article',
    description: 'Start from a published story',
    icon: NewspaperIcon
  },
  {
    value: 'instagram',
    label: 'From Instagram',
    description: 'Reuse one of your own posts',
    icon: InstagramLogoIcon
  }
]

/**
 * Source picker, shown after the mode step when the draft is generated.
 *
 * The same rows as the mode picker: two choices fit one list, and a row that leads somewhere else
 * carries no selection of its own, so it leaves as soon as it is chosen.
 */
export const CreateSourceDialog = ({
  onSelect,
  onBack,
  onClose
}: {
  onSelect: (kind: ReferenceKind) => void
  onBack: () => void
  onClose: () => void
}) => (
  <Dialog open onOpenChange={(open) => !open && onClose()}>
    <DialogContent className='w-[510px]! max-w-[calc(100vw-2rem)]! gap-0 p-0'>
      <div className='flex flex-col gap-1 px-5 pt-5 pb-4'>
        <DialogTitle className='font-heading text-2xl leading-8 font-semibold'>Choose a source</DialogTitle>
        <DialogDescription className='text-muted-foreground text-sm'>
          Start the draft from an article or an Instagram post.
        </DialogDescription>
      </div>

      <ul className='border-border flex flex-col border-t'>
        {SOURCES.map((source) => (
          <li key={source.value} className='border-border border-b last:border-b-0'>
            <button
              type='button'
              onClick={() => onSelect(source.value)}
              className='focus-visible:ring-ring hover:bg-muted/60 flex w-full items-center gap-3 px-5 py-3 text-left transition-colors focus-visible:ring-2 focus-visible:outline-none focus-visible:ring-inset'
            >
              <source.icon aria-hidden='true' className='text-muted-foreground size-4 shrink-0' />

              <span className='flex min-w-0 flex-1 flex-col'>
                <span className='text-foreground text-sm font-medium'>{source.label}</span>
                <span className='text-muted-foreground text-xs'>{source.description}</span>
              </span>

              <span aria-hidden='true' className='text-muted-foreground text-sm'>
                →
              </span>
            </button>
          </li>
        ))}
      </ul>

      <div className='border-border flex items-center justify-between border-t px-5 py-3'>
        <Button type='button' variant='ghost' size='sm' className='h-8 px-2 text-sm' onClick={onBack}>
          Prev
        </Button>
      </div>
    </DialogContent>
  </Dialog>
)

export default CreateSourceDialog
