import { CalendarCheckIcon, XIcon } from '@phosphor-icons/react'

import ContentPreview from '@/components/simedia/content/ContentPreview'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { cn } from '@/lib/utils'
import type { ScheduleItem } from '@/types/schedule'

const pad = (value: number): string => String(value).padStart(2, '0')

/** `HH:mm` in the operator's own time zone; the server stores UTC and the getters read local. */
const timeOf = (iso: string | null): string => {
  if (iso === null) {
    return '09:00'
  }

  const at = new Date(iso)

  return `${pad(at.getHours())}:${pad(at.getMinutes())}`
}

/**
 * One card in a day column, drawn as the post it will be.
 *
 * The picture is the card, the way a draft looks on the Content page: same template, same frame.
 * The hour sits under it, still editable in place. A draft has no hour yet and says so instead.
 */
export const ScheduleCard = ({
  item,
  onOpen,
  onCancel,
  onTimeChange,
  compact = false
}: {
  item: ScheduleItem
  onOpen?: () => void
  onCancel?: () => void
  onTimeChange?: (time: string) => void
  /** A smaller poster for a dense grid: the hour stays, the card takes less room. */
  compact?: boolean
}) => {
  const isPublication = item.kind === 'publication'
  const time = isPublication ? timeOf(item.publication.scheduled_at_utc) : null

  return (
    <div className={cn('group relative', isPublication && 'border-foreground/40 rounded-lg border')}>
      <button
        type='button'
        onClick={onOpen}
        aria-label={`Open ${item.content.title}`}
        className='bg-card ring-foreground/10 focus-visible:ring-ring relative isolate block aspect-[4/5] w-full overflow-hidden rounded-lg text-left ring-1 focus-visible:ring-2 focus-visible:outline-none'
      >
        <ContentPreview content={item.content} className='h-full! w-full!' />

        {item.content.media_url === null && item.content.versions?.length === 0 ? (
          <span className='bg-muted text-muted-foreground absolute inset-0 flex items-center justify-center'>
            <CalendarCheckIcon aria-hidden='true' className='size-5' />
          </span>
        ) : null}

        {onCancel ? (
          <span
            role='presentation'
            className='absolute top-1 right-1 z-10 flex'
            onClick={(event) => event.stopPropagation()}
          >
            <Button
              type='button'
              variant='secondary'
              size='icon-xs'
              aria-label={`Cancel the publication of ${item.content.title}`}
              onClick={onCancel}
            >
              <XIcon aria-hidden='true' className='size-3' />
            </Button>
          </span>
        ) : null}
      </button>

      <div className='flex flex-col items-center gap-0.5 px-0.5 pt-1'>
        {isPublication && onTimeChange ? (
          <Input
            type='time'
            value={time ?? undefined}
            aria-label={`Time for ${item.content.title}`}
            onChange={(event) => onTimeChange(event.target.value)}
            className={cn(
              'w-full min-w-0 px-1 text-center tabular-nums',
              compact ? 'h-5 text-[10px]' : 'h-6 text-[11px]'
            )}
          />
        ) : (
          <span className={cn('text-muted-foreground', compact ? 'text-[10px]' : 'text-[11px]')}>
            Not scheduled
          </span>
        )}
      </div>
    </div>
  )
}

export default ScheduleCard
