import { CalendarCheckIcon, XIcon } from '@phosphor-icons/react'

import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { cn } from '@/lib/utils'
import type { ScheduleItem } from '@/types/schedule'
import type { InstagramAccount } from '@/types/narvia-types'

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
 * One compact row in a day column: a small post image, its title, the destination account, and
 * the hour. The poster itself belongs in the detail dialog, not a calendar cell.
 */
export const ScheduleCard = ({
  item,
  accounts,
  onOpen,
  onCancel,
  onTimeChange,
  compact = false
}: {
  item: ScheduleItem
  accounts: InstagramAccount[]
  onOpen?: () => void
  onCancel?: () => void
  onTimeChange?: (time: string) => void
  compact?: boolean
}) => {
  const isPublication = item.kind === 'publication'
  const time = isPublication ? timeOf(item.publication.scheduled_at_utc) : null
  const targetId = item.content.targets?.[0]?.account_id
  const account = accounts.find((entry) => String(entry.id) === String(targetId))
  const handle = account?.handle ?? 'Unassigned'
  const image =
    item.content.targets?.[0]?.rendered_media_urls?.[0] ??
    item.content.media_url ??
    null

  return (
    <div
      className={cn(
        'group relative flex min-w-0 flex-col gap-2 rounded-lg border p-2',
        isPublication ? 'border-border bg-card' : 'border-dashed border-border'
      )}
    >
      <button
        type='button'
        onClick={onOpen}
        aria-label={`Open ${item.content.title}`}
        className='focus-visible:ring-ring block min-w-0 rounded-md text-left focus-visible:ring-2 focus-visible:outline-none'
      >
        <span
          className={cn(
            'bg-muted relative block w-full overflow-hidden rounded-md',
            compact ? 'h-12' : 'h-16'
          )}
        >
          {image ? (
            <img src={image} alt='' loading='lazy' decoding='async' className='size-full object-cover' />
          ) : (
            <CalendarCheckIcon aria-hidden='true' className='text-muted-foreground absolute inset-0 m-auto size-4' />
          )}
        </span>
        <span className={cn('mt-2 block truncate font-medium', compact ? 'text-xs' : 'text-sm')}>{handle}</span>
      </button>

      {isPublication && onTimeChange ? (
        <Input
          type='time'
          value={time ?? undefined}
          aria-label={`Time for ${item.content.title}`}
          onChange={(event) => onTimeChange(event.target.value)}
          className='h-7 w-full min-w-0 px-1 tabular-nums'
        />
      ) : (
        <span className='text-muted-foreground block text-[11px]'>Not scheduled</span>
      )}

      {onCancel ? (
        <Button
          type='button'
          variant='secondary'
          size='icon-xs'
          aria-label={`Cancel the publication of ${item.content.title}`}
          onClick={onCancel}
          className='absolute top-1 right-1 z-10'
        >
          <XIcon aria-hidden='true' className='size-3' />
        </Button>
      ) : null}
    </div>
  )
}

export default ScheduleCard
