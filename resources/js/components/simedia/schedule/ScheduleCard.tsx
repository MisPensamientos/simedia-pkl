import { CalendarCheckIcon, XIcon } from '@phosphor-icons/react'

import { Button } from '@/components/ui/button'
import { cn } from '@/lib/utils'
import type { ScheduleItem } from '@/types/schedule'

const timeOf = (iso: string | null): string =>
  iso === null ? 'Draft' : new Date(iso).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })

/**
 * One card in a day column.
 *
 * The thumbnail is the smallest thing that still says which draft this is; the two text lines
 * answer "what" and "when". A placed publication carries a Cancel action because that is the one
 * thing an operator does to a scheduled post.
 */
export const ScheduleCard = ({
  item,
  onOpen,
  onCancel
}: {
  item: ScheduleItem
  onOpen?: () => void
  onCancel?: () => void
}) => {
  const isPublication = item.kind === 'publication'
  const time = isPublication ? timeOf(item.publication.scheduled_at_utc) : 'Draft'

  return (
    <div
      className={cn(
        'border-border bg-card flex items-center gap-2 rounded-md border p-1.5',
        isPublication && 'border-brand/40'
      )}
    >
      <button type='button' onClick={onOpen} className='flex min-w-0 flex-1 items-center gap-2 text-left'>
        <span className='bg-muted size-10 shrink-0 overflow-hidden rounded-sm'>
          {item.content.media_url ? (
            <img src={item.content.media_url} alt='' className='size-full object-cover' />
          ) : (
            <span className='flex size-full items-center justify-center'>
              <CalendarCheckIcon aria-hidden='true' className='text-muted-foreground size-4' />
            </span>
          )}
        </span>

        <span className='flex min-w-0 flex-col'>
          <span className='truncate text-sm font-medium'>{item.content.title}</span>
          <span className='text-muted-foreground text-xs tabular-nums'>{time}</span>
        </span>
      </button>

      {isPublication && onCancel ? (
        <Button
          type='button'
          variant='ghost'
          size='icon-sm'
          aria-label={`Cancel the publication of ${item.content.title}`}
          onClick={onCancel}
        >
          <XIcon aria-hidden='true' className='size-3.5' />
        </Button>
      ) : null}
    </div>
  )
}

export default ScheduleCard
