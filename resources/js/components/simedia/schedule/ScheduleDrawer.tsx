import { DotsSixVerticalIcon, XIcon } from '@phosphor-icons/react'

import ContentPreview from '@/components/simedia/content/ContentPreview'
import { Button } from '@/components/ui/button'
import { Sheet, SheetContent, SheetDescription, SheetTitle } from '@/components/ui/sheet'
import { canDrop } from '@/lib/schedule'
import { cn } from '@/lib/utils'
import type { Content, Publication } from '@/types/narvia-types'

/**
 * The drafts waiting to be placed, as a sheet from the right.
 *
 * Each card is the post itself — the account's template at 4:5 with the draft's own copy, the same
 * drawing the Content page shows — because the operator recognises a post by its design, not by a
 * thumbnail. The sheet is non-modal on purpose: it has to stay open while a card is dragged past
 * it onto a day, and a backdrop would swallow both the drag and the calendar behind it.
 */
export const ScheduleDrawer = ({
  open,
  onOpenChange,
  contents,
  publications,
  onDragStart,
  onSchedule
}: {
  open: boolean
  onOpenChange: (open: boolean) => void
  contents: Content[]
  publications: Publication[]
  onDragStart: (contentId: number) => void
  onSchedule: (contentId: number) => void
}) => (
  <Sheet open={open} onOpenChange={onOpenChange} modal={false} disablePointerDismissal>
    {/* A sheet still names itself for a screen reader even when it draws no visible header. */}
    <SheetContent
      side='right'
      showCloseButton={false}
      showOverlay={false}
      aria-describedby={undefined}
      className='w-[22rem]! gap-0! p-0! sm:max-w-none!'
      // A drop that lands on the sheet instead of a day is a cancelled drag, never a silent no-op:
      // the card is put back and the operator sees the calendar again.
      onDrop={(event) => {
        event.preventDefault()
        onDragStart(-1)
      }}
      onDragOver={(event) => event.preventDefault()}
    >
      <div className='border-border flex items-start justify-between gap-3 border-b px-4 py-3'>
        <div className='flex min-w-0 flex-col'>
          <SheetTitle className='text-sm font-medium'>Drafts</SheetTitle>
          <SheetDescription className='text-muted-foreground text-xs'>
            Drag a card onto a day, or use its Schedule button.
          </SheetDescription>
        </div>

        <div className='flex items-center gap-1'>
          <span className='text-muted-foreground text-xs tabular-nums'>{contents.length}</span>
          <Button
            type='button'
            variant='ghost'
            size='icon-sm'
            aria-label='Close drafts'
            onClick={() => onOpenChange(false)}
          >
            <XIcon aria-hidden='true' className='size-4' />
          </Button>
        </div>
      </div>

      <div className='min-h-0 flex-1 overflow-y-auto px-4 py-3'>
        {contents.length === 0 ? (
          <p className='text-muted-foreground rounded-md border border-dashed p-4 text-xs'>
            No drafts waiting. Everything is either placed or published.
          </p>
        ) : (
          <ul className='grid grid-cols-2 gap-3'>
            {contents.map((content) => {
              const verdict = canDrop(content, publications)

              return (
                <li key={content.id} className='flex min-w-0 flex-col gap-1.5'>
                  <div
                    draggable={verdict.ok}
                    onDragStart={(event) => {
                      event.dataTransfer.setData('text/plain', String(content.id))
                      event.dataTransfer.effectAllowed = 'copy'
                      // Out of the way while the card is carried, or the sheet covers the days it
                      // could land on. A cancelled drag brings it back from the page.
                      onDragStart(content.id)
                    }}
                    onDragEnd={() => onDragStart(-1)}
                    className={cn(
                      'bg-card ring-foreground/10 relative isolate aspect-[4/5] w-full overflow-hidden rounded-md ring-1',
                      verdict.ok ? 'cursor-grab active:cursor-grabbing' : 'cursor-not-allowed opacity-60 grayscale'
                    )}
                  >
                    <ContentPreview content={content} className='h-full! w-full!' />

                    <span className='bg-foreground/60 text-background absolute top-1.5 left-1.5 flex items-center rounded-full p-1'>
                      <DotsSixVerticalIcon aria-hidden='true' className='size-3' />
                    </span>
                  </div>

                  <span className='truncate text-xs font-medium'>{content.title}</span>

                  <span className='text-muted-foreground line-clamp-2 min-h-8 text-xs'>
                    {verdict.ok ? 'Drag onto a day' : verdict.reason}
                  </span>

                  <Button
                    type='button'
                    variant='outline'
                    size='sm'
                    className='w-full'
                    disabled={!verdict.ok}
                    aria-label={`Schedule ${content.title}`}
                    onClick={() => onSchedule(content.id)}
                  >
                    Schedule
                  </Button>
                </li>
              )
            })}
          </ul>
        )}
      </div>
    </SheetContent>
  </Sheet>
)

export default ScheduleDrawer
