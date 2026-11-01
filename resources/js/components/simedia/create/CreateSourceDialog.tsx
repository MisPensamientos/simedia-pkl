import { useState } from 'react'

import { InstagramLogoIcon, NewspaperIcon } from '@phosphor-icons/react'

import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { MAX_SLIDES, clampSlideCount } from '@/lib/ai-process'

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
 *
 * The slide count sits above the rows because it applies to either source, and the generated draft
 * needs it before anything is written. Typing past five is corrected as it is typed rather than
 * rejected after the fact, so the field can never show a count the draft cannot hold.
 */
export const CreateSourceDialog = ({
  onSelect,
  onBack,
  onClose
}: {
  onSelect: (kind: ReferenceKind, slideCount: number) => void
  onBack: () => void
  onClose: () => void
}) => {
  const [slides, setSlides] = useState('1')
  const slideCount = Number.parseInt(slides, 10)

  return (
    <Dialog open disablePointerDismissal onOpenChange={(open) => !open && onClose()}>
      <DialogContent className='w-[510px]! max-w-[calc(100vw-2rem)]! gap-0 p-0'>
        <div className='flex flex-col gap-1 px-5 pt-5 pb-4'>
          <DialogTitle className='font-heading text-2xl leading-8 font-semibold'>Choose a source</DialogTitle>
          <DialogDescription className='text-muted-foreground text-sm'>
            Start the draft from an article or an Instagram post.
          </DialogDescription>
        </div>

        {/* The row spans the content width so the input ends on the same right edge as the rows
            below; a narrow field in a narrow row would leave a band of empty space beside it. */}
        <div className='border-border flex w-full items-center justify-between gap-4 border-t px-5 py-3'>
          <Label htmlFor='source-slide-count' className='text-sm font-medium'>
            Slides
          </Label>
          <Input
            id='source-slide-count'
            type='number'
            inputMode='numeric'
            min={1}
            max={MAX_SLIDES}
            step={1}
            value={slides}
            onChange={(event) => setSlides(clampSlideCount(event.target.value))}
            className='h-9 w-16 text-center'
          />
        </div>

        <ul className='border-border flex flex-col border-t'>
          {SOURCES.map((source) => (
            <li key={source.value} className='border-border border-b last:border-b-0'>
              <button
                type='button'
                disabled={!slideCount}
                onClick={() => onSelect(source.value, slideCount)}
                className='focus-visible:ring-ring hover:bg-muted/60 flex w-full items-center gap-3 px-5 py-3 text-left transition-colors focus-visible:ring-2 focus-visible:outline-none focus-visible:ring-inset disabled:cursor-not-allowed disabled:opacity-55 disabled:hover:bg-transparent'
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
}

export default CreateSourceDialog
