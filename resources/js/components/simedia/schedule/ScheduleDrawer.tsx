import { DotsSixVerticalIcon } from '@phosphor-icons/react'

import { Button } from '@/components/ui/button'
import { canDrop } from '@/lib/schedule'
import { cn } from '@/lib/utils'
import type { Content, Publication } from '@/types/narvia-types'

/**
 * The queue of drafts waiting to be placed.
 *
 * A card is a drag source and a button: a mouse drags it onto a day, a keyboard opens the same
 * picker from its `Schedule` button. A draft that cannot go out keeps its place and states why, so
 * the operator is not left wondering why one card refuses to move.
 */
export const ScheduleDrawer = ({
  contents,
  publications,
  onDragStart,
  onOpen,
  onSchedule
}: {
  contents: Content[]
  publications: Publication[]
  onDragStart: (contentId: number) => void
  onOpen: (contentId: number) => void
  onSchedule: (contentId: number) => void
}) => (
  <aside className='border-border flex w-full shrink-0 flex-col gap-2 rounded-lg border p-3 lg:w-72'>
    <div className='flex items-baseline justify-between gap-2'>
      <h2 className='text-sm font-medium'>Drafts</h2>
      <span className='text-muted-foreground text-xs tabular-nums'>{contents.length}</span>
    </div>

    {contents.length === 0 ? (
      <p className='text-muted-foreground rounded-md border border-dashed p-4 text-xs'>
        No drafts waiting. Everything is either placed or published.
      </p>
    ) : (
      <ul className='flex flex-col gap-1.5'>
        {contents.map((content) => {
          const verdict = canDrop(content, publications)

          return (
            <li
              key={content.id}
              draggable={verdict.ok}
              onDragStart={(event) => {
                event.dataTransfer.setData('text/plain', String(content.id))
                event.dataTransfer.effectAllowed = 'copy'
                onDragStart(content.id)
              }}
              className={cn(
                'border-border bg-card flex items-center gap-2 rounded-md border p-1.5',
                verdict.ok ? 'cursor-grab' : 'opacity-60'
              )}
            >
              <DotsSixVerticalIcon aria-hidden='true' className='text-muted-foreground size-4 shrink-0' />

              <button
                type='button'
                onClick={() => onOpen(content.id)}
                className='flex min-w-0 flex-1 flex-col text-left'
              >
                <span className='truncate text-sm font-medium'>{content.title}</span>
                <span className='text-muted-foreground truncate text-xs'>
                  {verdict.ok ? 'Drag onto a day' : verdict.reason}
                </span>
              </button>

              <Button
                type='button'
                variant='outline'
                size='sm'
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
  </aside>
)

export default ScheduleDrawer
