import { CalendarCheckIcon, ClockIcon, XIcon } from '@phosphor-icons/react'

import { ContentStatusIcon } from '@/components/simedia/content/ContentStatusIcon'
import { useLocale } from '@/components/LocaleProvider'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover'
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

/** One row in a day column, a full poster card in List, or a spacious row in the Day Sheet. */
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
  variant?: 'week' | 'list' | 'sheet'
  onOpen?: () => void
  onCancel?: () => void
  onTimeChange?: (time: string) => void
  compact?: boolean
}) => {
  const { t, tText } = useLocale()
  const isPublication = item.kind === 'publication'
  const time = isPublication ? timeOf(item.publication.scheduled_at_utc) : null
  const targetId = item.content.targets?.[0]?.account_id
  const account = accounts.find((entry) => String(entry.id) === String(targetId))
  const handle = account?.handle ?? t('Unassigned')
  const image =
    item.content.targets?.[0]?.rendered_media_urls?.[0] ??
    item.content.media_url ??
    null
  const state = isPublication ? item.publication.state : null
  const status = stateLabel(state)
  const canCancel = isPublication && state === 'PENDING'
  const canEditTime = isPublication && state === 'PENDING' && Boolean(onTimeChange)

  const cancel = canCancel && onCancel ? (
    <Button
      type='button'
      variant='secondary'
      size='icon-xs'
      aria-label={`Cancel the publication of ${item.content.title}`}
      onClick={(event) => {
        event.stopPropagation()
        onCancel()
      }}
      className={cn(
        'absolute top-1 right-1 z-10',
        variant === 'week' && 'opacity-0 transition-opacity group-hover:opacity-100 group-focus-within:opacity-100 pointer-coarse:opacity-100'
      )}
    >
      <XIcon aria-hidden='true' className='size-3' />
    </Button>
  ) : null

  const timeField = canEditTime && onTimeChange ? (
    <Input
      type='time'
      value={time ?? undefined}
      aria-label={`Time for ${item.content.title}`}
      onChange={(event) => onTimeChange(event.target.value)}
      className='h-7 w-full min-w-0 px-1.5 text-xs tabular-nums'
    />
  ) : isPublication ? (
    <span className='text-muted-foreground inline-flex items-center gap-1 text-xs tabular-nums'>
      <ClockIcon aria-hidden='true' className='size-3' />
      {time}
    </span>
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
          className='focus-visible:ring-ring relative block w-full cursor-pointer overflow-hidden rounded-md focus-visible:ring-2 focus-visible:outline-none'
        >
          <span className='bg-muted aspect-[4/5] block w-full'>
            {image ? (
              <img src={image} alt='' loading='lazy' decoding='async' className='size-full object-cover' />
            ) : (
              <CalendarCheckIcon aria-hidden='true' className='text-muted-foreground absolute inset-0 m-auto size-5' />
            )}
          </span>
          {status ? (
            <span className='bg-background/90 text-foreground absolute top-1.5 left-1.5 flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px]'>
              <ContentStatusIcon state={status} className='size-3.5' />
              {tText(status)}
            </span>
          ) : null}
        </button>

        <button
          type='button'
          onClick={onOpen}
          className={cn(
            'focus-visible:ring-ring min-w-0 cursor-pointer text-left focus-visible:ring-2 focus-visible:outline-none',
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

  if (variant === 'sheet') {
    return (
      <div className='border-border bg-card relative flex min-w-0 items-center gap-3 rounded-xl border p-3'>
        <button
          type='button'
          onClick={onOpen}
          aria-label={`Open ${item.content.title}`}
          className='focus-visible:ring-ring shrink-0 cursor-pointer overflow-hidden rounded-md focus-visible:ring-2 focus-visible:outline-none'
        >
          <span className='bg-muted relative block h-14 w-11 overflow-hidden rounded-md'>
            {image ? (
              <img src={image} alt='' loading='lazy' decoding='async' className='size-full object-cover' />
            ) : (
              <CalendarCheckIcon aria-hidden='true' className='text-muted-foreground absolute inset-0 m-auto size-4' />
            )}
          </span>
        </button>

        <div className='flex min-w-0 flex-1 flex-col gap-1'>
          <button
            type='button'
            onClick={onOpen}
            className='focus-visible:ring-ring min-w-0 cursor-pointer text-left focus-visible:ring-2 focus-visible:outline-none'
          >
            <span className='block truncate text-sm font-medium'>{item.content.title}</span>
          </button>

          <div className='flex flex-wrap items-center gap-2'>
            <span className='text-muted-foreground truncate text-xs'>@{handle}</span>
            {status ? (
              <span className='bg-muted text-foreground inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px]'>
                <ContentStatusIcon state={status} className='size-3.5' />
                {tText(status)}
              </span>
            ) : null}
          </div>
        </div>

        <div className='flex shrink-0 items-center gap-2'>
          <div className='w-24'>{timeField}</div>
          {canCancel && onCancel ? (
            <Button
              type='button'
              variant='ghost'
              size='icon-sm'
              aria-label={`Cancel the publication of ${item.content.title}`}
              onClick={onCancel}
              className='text-muted-foreground hover:text-destructive'
            >
              <XIcon aria-hidden='true' className='size-4' />
            </Button>
          ) : null}
        </div>
      </div>
    )
  }

  return (
    <div
      draggable={canCancel}
      onDragStart={(event) => {
        if (!isPublication || !canCancel) {
          return
        }

        event.dataTransfer.effectAllowed = 'move'
        event.dataTransfer.setData('application/x-simedia-publication', String(item.publication.id))
      }}
      className={cn(
        'group relative flex min-w-0 items-center gap-2 rounded-lg border p-1.5 transition-colors',
        isPublication ? 'border-border bg-card hover:bg-muted/40' : 'border-dashed border-border',
        canCancel && 'cursor-grab active:cursor-grabbing'
      )}
    >
      <button
        type='button'
        onClick={onOpen}
        aria-label={`Open ${item.content.title}`}
        className='focus-visible:ring-ring shrink-0 cursor-pointer rounded-md focus-visible:ring-2 focus-visible:outline-none'
      >
        <span
          className={cn(
            'bg-muted relative block overflow-hidden rounded-md',
            compact ? 'size-8' : 'size-9'
          )}
        >
          {image ? (
            <img src={image} alt='' loading='lazy' decoding='async' className='size-full object-cover' />
          ) : (
            <CalendarCheckIcon aria-hidden='true' className='text-muted-foreground absolute inset-0 m-auto size-4' />
          )}
        </span>
      </button>

      <div className={cn('flex min-w-0 flex-1 flex-col gap-0.5', canCancel && 'pr-4')}>
        <button
          type='button'
          onClick={onOpen}
          className='focus-visible:ring-ring min-w-0 cursor-pointer text-left focus-visible:ring-2 focus-visible:outline-none'
        >
          <span title={handle} className='block truncate text-xs leading-4 font-medium'>
            {handle}
          </span>
        </button>

        <div className='flex min-w-0 items-center gap-1.5'>
          {canEditTime && onTimeChange ? (
            <Popover>
              <PopoverTrigger
                render={
                  <button
                    type='button'
                    aria-label={`Change time for ${item.content.title}`}
                    className='text-muted-foreground hover:text-foreground inline-flex cursor-pointer items-center gap-1 rounded px-1 py-0.5 text-[11px] tabular-nums transition-colors hover:bg-muted'
                  />
                }
              >
                <ClockIcon aria-hidden='true' className='size-3 shrink-0' />
                {time}
              </PopoverTrigger>
              <PopoverContent align='start' className='w-44 p-2.5'>
                <label className='flex flex-col gap-1.5 text-xs'>
                  <span className='text-muted-foreground font-medium'>Post time</span>
                  <Input
                    type='time'
                    value={time ?? undefined}
                    aria-label={`Time for ${item.content.title}`}
                    onChange={(event) => onTimeChange(event.target.value)}
                    className='h-8 w-full px-2 text-xs tabular-nums'
                  />
                </label>
              </PopoverContent>
            </Popover>
          ) : (
            <span className='text-muted-foreground inline-flex items-center gap-1 text-[11px] tabular-nums'>
              {time ?? t('Draft')}
            </span>
          )}

          {status ? (
            <span
              title={tText(status)}
              aria-label={tText(status)}
              className='ml-auto inline-flex shrink-0 items-center'
            >
              <ContentStatusIcon state={status} className='size-3.5' />
            </span>
          ) : null}
        </div>
      </div>

      {cancel}
    </div>
  )
}

export default ScheduleCard
