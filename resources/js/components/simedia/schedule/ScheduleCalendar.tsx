import { useState } from 'react'

import { PlusIcon } from '@phosphor-icons/react'

import ScheduleCard from '@/components/simedia/schedule/ScheduleCard'
import { Skeleton } from '@/components/ui/skeleton'
import { cn } from '@/lib/utils'
import type { DayColumn } from '@/types/schedule'

const DAY_LABEL = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday']

type CalendarState = 'ready' | 'loading' | 'error'

/**
 * The week, one column per day.
 *
 * Every column is a drop target so a drag from the drawer lands anywhere in the day, and the whole
 * box is also a button so the same job works from the keyboard. Today is marked by a brand-coloured
 * border and its date in ink — never by a filled card, which would out-shout the data.
 */
export const ScheduleCalendar = ({
  columns,
  today,
  state = 'ready',
  onDrop,
  onOpenDay,
  onOpenItem,
  onCancel
}: {
  columns: DayColumn[]
  today: string
  state?: CalendarState
  onDrop: (date: string, contentId: number) => void
  onOpenDay: (date: string) => void
  onOpenItem: (contentId: number) => void
  onCancel?: (publicationId: number) => void
}) => {
  const [over, setOver] = useState<string | null>(null)

  if (state === 'error') {
    return (
      <div role='alert' className='border-border text-muted-foreground rounded-lg border border-dashed p-6 text-sm'>
        The calendar could not be loaded. Check your connection and try again.
      </div>
    )
  }

  return (
    <div className='grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-7'>
      {columns.map((column, index) => {
        const isToday = column.date === today

        return (
          <section
            key={column.date}
            aria-label={`${DAY_LABEL[index]} ${column.date}`}
            className={cn(
              'border-border flex min-h-40 flex-col gap-2 rounded-lg border p-2',
              isToday && 'border-brand'
            )}
            onDragOver={(event) => {
              event.preventDefault()
              setOver(column.date)
            }}
            onDragLeave={() => setOver(null)}
            onDrop={(event) => {
              event.preventDefault()
              setOver(null)

              const id = Number(event.dataTransfer.getData('text/plain'))

              if (Number.isFinite(id)) {
                onDrop(column.date, id)
              }
            }}
          >
            <div className='flex items-center justify-between gap-2'>
              <div className='flex flex-col'>
                <span className='text-muted-foreground text-xs'>{DAY_LABEL[index]}</span>
                <span className={cn('text-lg font-semibold tabular-nums', isToday && 'text-brand')}>
                  {Number(column.date.slice(-2))}
                </span>
              </div>

              <button
                type='button'
                aria-label={`Add a post on ${column.date}`}
                className='text-muted-foreground hover:text-foreground rounded-md p-1'
                onKeyDown={(event) => {
                  if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault()
                    onOpenDay(column.date)
                  }
                }}
                onClick={() => onOpenDay(column.date)}
              >
                <PlusIcon aria-hidden='true' className='size-4' />
              </button>
            </div>

            {state === 'loading' ? (
              <>
                <Skeleton className='h-12 w-full' />
                <Skeleton className='h-12 w-full' />
              </>
            ) : column.items.length === 0 ? (
              <button
                type='button'
                aria-dropeffect='copy'
                aria-label={`Drop a draft on ${column.date}`}
                onClick={() => onOpenDay(column.date)}
                className={cn(
                  'text-muted-foreground flex flex-1 items-center justify-center rounded-md border border-dashed py-6 text-xs',
                  over === column.date && 'border-brand text-brand'
                )}
              >
                <PlusIcon aria-hidden='true' className='mr-1 size-3.5' />
                Add
              </button>
            ) : (
              <div className='flex flex-col gap-1.5'>
                {column.items.map((item) => (
                  <ScheduleCard
                    key={`${item.kind}-${item.content.id}`}
                    item={item}
                    onOpen={() => onOpenItem(item.content.id)}
                    onCancel={
                      item.kind === 'publication' && onCancel
                        ? () => onCancel(item.publication.id)
                        : undefined
                    }
                  />
                ))}
              </div>
            )}
          </section>
        )
      })}
    </div>
  )
}

export default ScheduleCalendar
