import { CalendarCheckIcon, XIcon } from '@phosphor-icons/react'

import { ContentStatusIcon } from '@/components/simedia/content/ContentStatusIcon'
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

const stateLabel = (state: string | null): string | null =>
  state === 'PENDING'
    ? 'Pending'
    : state === 'SUBMITTING'
      ? 'Sending'
      : state === 'PUBLISHED'
        ? 'Published'
        : state === 'FAILED'
          ? 'Failed'
          : state === 'UNKNOWN'
            ? 'Unknown'
            : state === 'CANCELLED'
              ? 'Cancelled'
              : null

/** One row in a day column, or the fuller card used by List. */
export const ScheduleCard = ({
  item,
  accounts,
  variant = 'week',
  onOpen,
  onCancel,
  onTimeChange,
  compact = false
}: {
  item: ScheduleItem
  accounts: InstagramAccount[]
  variant?: 'week' | 'list'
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
  const state = isPublication ? item.publication.state : null
  const status = stateLabel(state)
  const canCancel = isPublication && state === 'PENDING'
  const cancel = canCancel && onCancel ? (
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
  ) : null
  const timeField = isPublication && onTimeChange ? (
    <Input
      type='time'
      value={time ?? undefined}
      aria-label={`Time for ${item.content.title}`}
      onChange={(event) => onTimeChange(event.target.value)}
      className='h-7 w-full min-w-0 px-1 tabular-nums'
    />
  ) : (
    <span className='text-muted-foreground text-[11px]'>Not scheduled</span>
  )

  if (variant === 'list') {
    return (
      <div className='group border-border bg-card relative flex w-full min-w-0 max-w-[11rem] flex-col gap-2 rounded-lg border p-2'>
        <button
          type='button'
          onClick={onOpen}
          aria-label={`Open ${item.content.title}`}
          className='focus-visible:ring-ring relative block w-full overflow-hidden rounded-md focus-visible:ring-2 focus-visible:outline-none'
        >
          <span className='bg-muted aspect-[4/5] block w-full'>
            {image ? (
              <img src={image} alt='' loading='lazy' decoding='async' className='size-full object-cover' />
            ) : (
              <CalendarCheckIcon aria-hidden='true' className='text-muted-foreground absolute inset-0 m-auto size-5' />
            )}
          </span>
          {status ? (
            <span className='bg-background/90 text-foreground absolute top-1.5 left-1.5 flex items-center gap-1 rounded-full px-2 py-1 text-[11px]'>
              <ContentStatusIcon state={status} className='size-5' />
              {status}
            </span>
          ) : null}
        </button>

        <button
          type='button'
          onClick={onOpen}
          className={cn(
            'focus-visible:ring-ring min-w-0 text-left focus-visible:ring-2 focus-visible:outline-none',
            canCancel && 'pr-5'
          )}
        >
          <span title={handle} className='line-clamp-2 block text-xs leading-4 font-medium break-all'>{handle}</span>
        </button>

        {timeField}
        {cancel}
      </div>
    )
  }

  return (
    <div
      className={cn(
        'group relative flex min-w-0 flex-col gap-2 rounded-lg border p-2',
        isPublication ? 'border-border bg-card' : 'border-dashed border-border'
      )}
    >
      <div className='flex min-w-0 items-center gap-2'>
        <button
          type='button'
          onClick={onOpen}
          aria-label={`Open ${item.content.title}`}
          className='focus-visible:ring-ring shrink-0 rounded-md focus-visible:ring-2 focus-visible:outline-none'
        >
          <span
            className={cn(
              'bg-muted relative block overflow-hidden rounded-md',
              compact ? 'h-10 w-8' : 'h-[45px] w-9'
            )}
          >
            {image ? (
              <img src={image} alt='' loading='lazy' decoding='async' className='size-full object-cover' />
            ) : (
              <CalendarCheckIcon aria-hidden='true' className='text-muted-foreground absolute inset-0 m-auto size-4' />
            )}
          </span>
        </button>

        <button
          type='button'
          onClick={onOpen}
          className={cn(
            'focus-visible:ring-ring min-w-0 flex-1 text-left focus-visible:ring-2 focus-visible:outline-none',
            canCancel && 'pr-5'
          )}
        >
          <span title={handle} className='line-clamp-2 block text-xs leading-4 font-medium break-all'>{handle}</span>
          {status ? (
            <span className='bg-background/90 text-foreground mt-0.5 inline-flex items-center gap-1 rounded-full px-2 py-1 text-[11px]'>
              <ContentStatusIcon state={status} className='size-5' />
              {status}
            </span>
          ) : null}
        </button>
      </div>

      {timeField}
      {cancel}
    </div>
  )
}

export default ScheduleCard
