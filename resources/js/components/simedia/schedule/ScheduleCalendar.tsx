import { useRef, useState } from 'react'
import type { DragEvent } from 'react'

import {
  CalendarDotsIcon,
  CaretLeftIcon,
  CaretRightIcon,
  EyeSlashIcon,
  ListBulletsIcon,
  PlusIcon,
  SquaresFourIcon
} from '@phosphor-icons/react'

import ScheduleCard from '@/components/simedia/schedule/ScheduleCard'
import { useLocale } from '@/components/LocaleProvider'
import { Button } from '@/components/ui/button'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue
} from '@/components/ui/select'
import { Skeleton } from '@/components/ui/skeleton'
import { dayLabel, monthCells } from '@/lib/schedule'
import { cn } from '@/lib/utils'
import type { DayColumn, ScheduleItem } from '@/types/schedule'
import type { InstagramAccount } from '@/types/narvia-types'

const DAY_LABEL = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday']
const DAY_SHORT = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun']
const MAX_WEEK_CARDS = 4
const VIEWS = [
  { value: 'week', label: 'Week', icon: SquaresFourIcon },
  { value: 'month', label: 'Month', icon: CalendarDotsIcon },
  { value: 'list', label: 'List', icon: ListBulletsIcon }
] as const

type CalendarView = (typeof VIEWS)[number]['value']
type CalendarState = 'ready' | 'loading' | 'error'

const dropHandlers = (
  date: string,
  setOver: (date: string | null) => void,
  onDrop: (date: string, contentId: number) => void,
  onMovePublication?: (publicationId: number, date: string) => void
) => ({
  onDragOver: (event: DragEvent) => {
    event.preventDefault()
    setOver(date)
  },
  onDragLeave: () => setOver(null),
  onDrop: (event: DragEvent) => {
    event.preventDefault()
    setOver(null)

    const movedId = Number(event.dataTransfer.getData('application/x-simedia-publication'))

    if (Number.isFinite(movedId) && movedId > 0 && onMovePublication) {
      onMovePublication(movedId, date)

      return
    }

    const id = Number(event.dataTransfer.getData('text/plain'))

    if (Number.isFinite(id) && id > 0) {
      onDrop(date, id)
    }
  }
})

/** The posts of one day, in time order, each with its hour and its cancel action. */
const ItemList = ({
  items,
  accounts,
  compact = false,
  onOpenItem,
  onCancel,
  onTimeChange
}: {
  items: ScheduleItem[]
  accounts: InstagramAccount[]
  /** A grid of smaller cards, for the List view and a wide day panel. */
  compact?: boolean
  onOpenItem: (contentId: number) => void
  onCancel?: (publicationId: number) => void
  onTimeChange?: (publicationId: number, time: string) => void
}) => (
  <div
    className={cn(
      'flex min-h-0 flex-1 flex-col gap-1.5',
      compact && 'grid grid-cols-1 gap-2 sm:grid-cols-2'
    )}
  >
    {items.map((item) => (
      <ScheduleCard
        key={`${item.kind}-${item.content.id}`}
        item={item}
        accounts={accounts}
        compact={compact}
        onOpen={() => onOpenItem(item.content.id)}
        onCancel={
          item.kind === 'publication' && onCancel ? () => onCancel(item.publication.id) : undefined
        }
        onTimeChange={
          item.kind === 'publication' && onTimeChange
            ? (time) => onTimeChange(item.publication.id, time)
            : undefined
        }
      />
    ))}
  </div>
)

const EmptyDay = ({
  over,
  isPast,
  onOpen
}: {
  over: boolean
  isPast: boolean
  onOpen: () => void
}) => {
  const { t } = useLocale()
  if (isPast) {
    return (
      <div className='text-muted-foreground/60 flex flex-1 items-center justify-center rounded-md border border-dashed border-border/50 text-xs'>
        {t('No posts')}
      </div>
    )
  }

  return (
    <button
      type='button'
      aria-dropeffect='copy'
      onClick={onOpen}
      className={cn(
        'text-muted-foreground hover:border-foreground/40 hover:text-foreground flex flex-1 cursor-pointer flex-col items-center justify-center gap-1.5 rounded-md border border-dashed py-6 text-xs transition-colors',
        over && 'border-foreground bg-muted/40 text-foreground'
      )}
    >
      <PlusIcon aria-hidden='true' className='size-3.5' />
      {t('Add')}
    </button>
  )
}

const WeekGrid = ({
  columns,
  accounts,
  today,
  state,
  over,
  setOver,
  onDrop,
  onMovePublication,
  onOpenDay,
  onInspectDay,
  onOpenItem,
  onCancel,
  onTimeChange
}: {
  columns: DayColumn[]
  accounts: InstagramAccount[]
  today: string
  state: CalendarState
  over: string | null
  setOver: (date: string | null) => void
  onDrop: (date: string, contentId: number) => void
  onMovePublication?: (publicationId: number, date: string) => void
  onOpenDay: (date: string) => void
  onInspectDay: (date: string) => void
  onOpenItem: (contentId: number) => void
  onCancel?: (publicationId: number) => void
  onTimeChange?: (publicationId: number, time: string) => void
}) => {
  const { tText } = useLocale()

  return (
  <div className='hidden grid-cols-7 gap-2.5 md:grid'>
    {columns.map((column, index) => {
      const isToday = column.date === today
      const isPast = column.date < today
      const visibleItems = column.items.slice(0, MAX_WEEK_CARDS)
      const hiddenCount = Math.max(0, column.items.length - visibleItems.length)

      return (
        <section
          key={column.date}
          data-date={column.date}
          aria-label={`${tText(DAY_LABEL[index % 7])} ${column.date}`}
          className={cn(
            'border-border flex h-[28rem] min-w-0 flex-col gap-2 overflow-hidden rounded-xl border p-2.5 transition-colors',
            isToday && 'border-foreground',
            isPast && 'bg-muted/20 opacity-70',
            over === column.date && !isPast && 'border-foreground bg-muted/40'
          )}
          {...dropHandlers(column.date, setOver, onDrop, onMovePublication)}
        >
          <div className='flex items-start justify-between gap-1'>
            <div className='flex min-w-0 flex-col'>
              <span className='text-muted-foreground truncate text-xs'>{tText(DAY_LABEL[index % 7])}</span>
              <div className='flex items-center gap-1.5'>
                <span className='text-lg font-semibold tabular-nums'>
                  {Number(column.date.slice(-2))}
                </span>
                {column.items.length > 0 ? (
                  <button
                    type='button'
                    onClick={() => onInspectDay(column.date)}
                    aria-label={`View all ${column.items.length} posts on ${dayLabel(column.date)}`}
                    className='bg-muted hover:bg-muted/80 text-muted-foreground hover:text-foreground inline-flex h-5 cursor-pointer items-center rounded-full px-1.5 text-[11px] font-medium tabular-nums transition-colors'
                  >
                    {column.items.length}
                  </button>
                ) : null}
              </div>
            </div>

            {!isPast ? (
              <Button
                type='button'
                variant='ghost'
                size='icon-xs'
                aria-label={`Add a post on ${column.date}`}
                onClick={() => onOpenDay(column.date)}
              >
                <PlusIcon aria-hidden='true' className='size-3.5' />
              </Button>
            ) : null}
          </div>

          {state === 'loading' ? (
            <>
              <Skeleton className='h-12 w-full' />
              <Skeleton className='h-12 w-full' />
            </>
          ) : column.items.length === 0 ? (
            <EmptyDay
              over={over === column.date}
              isPast={isPast}
              onOpen={() => onOpenDay(column.date)}
            />
          ) : (
            <>
              <ItemList
                items={visibleItems}
                accounts={accounts}
                onOpenItem={onOpenItem}
                onCancel={onCancel}
                onTimeChange={onTimeChange}
              />

              {hiddenCount > 0 ? (
                <button
                  type='button'
                  onClick={() => onInspectDay(column.date)}
                  className='bg-muted/80 hover:bg-muted text-foreground mt-auto w-full shrink-0 cursor-pointer rounded-lg py-1.5 text-center text-xs font-medium tabular-nums transition-colors'
                >
                  +{hiddenCount} more
                </button>
              ) : null}
            </>
          )}
        </section>
      )
    })}
  </div>
  )
}

/**
 * The month: six rows of seven days. Clicking a day with posts inspects that day; clicking an
 * empty future day opens the add dialog.
 */
const MonthGrid = ({
  month,
  columns,
  today,
  selectedDate,
  over,
  setOver,
  onDrop,
  onMovePublication,
  onOpenDay,
  onInspectDay
}: {
  month: string
  columns: DayColumn[]
  today: string
  selectedDate: string
  over: string | null
  setOver: (date: string | null) => void
  onDrop: (date: string, contentId: number) => void
  onMovePublication?: (publicationId: number, date: string) => void
  onOpenDay: (date: string) => void
  onInspectDay: (date: string) => void
}) => {
  const cells = monthCells(month).map((date) => ({
    date,
    column: columns.find((candidate) => candidate.date === date)
  }))
  const monthOf = month.slice(0, 7)

  return (
    <div className='hidden flex-col gap-1 md:flex'>
      <div className='grid grid-cols-7 gap-1'>
        {DAY_SHORT.map((label) => (
          <span key={label} className='text-muted-foreground py-1 text-center text-xs'>
            {label}
          </span>
        ))}
      </div>

      <div className='grid grid-cols-7 gap-px overflow-hidden rounded-lg border border-border bg-border'>
        {cells.map(({ date, column }) => {
          const isToday = date === today
          const isSelected = date === selectedDate
          const outside = date.slice(0, 7) !== monthOf
          const count = column?.items.length ?? 0

          return (
            <button
              key={date}
              type='button'
              aria-label={`${dayLabel(date)}, ${count} ${count === 1 ? 'post' : 'posts'}`}
              aria-current={isToday ? 'date' : undefined}
              aria-pressed={isSelected}
              onClick={() => (count > 0 ? onInspectDay(date) : onOpenDay(date))}
              {...dropHandlers(date, setOver, onDrop, onMovePublication)}
              className={cn(
                'bg-background flex min-h-24 cursor-pointer flex-col items-start gap-1 p-2 text-left transition-colors',
                outside && 'text-muted-foreground/60',
                !isSelected && 'hover:bg-muted',
                isSelected && 'bg-foreground text-background',
                over === date && 'ring-foreground ring-2 ring-inset'
              )}
            >
              <span
                className={cn(
                  'text-xs font-semibold tabular-nums',
                  isToday && !isSelected && 'text-foreground'
                )}
              >
                {Number(date.slice(-2))}
              </span>

              {count > 0 ? (
                <span
                  className={cn(
                    'rounded-full px-1.5 py-0.5 text-[11px] font-medium',
                    isSelected ? 'bg-background/20' : 'bg-muted text-foreground'
                  )}
                >
                  {count} {count === 1 ? 'post' : 'posts'}
                </span>
              ) : null}
            </button>
          )
        })}
      </div>
    </div>
  )
}

/** Every placed post, drawn as a poster and grouped by the day it goes out. */
const ListView = ({
  columns,
  accounts,
  onOpenItem,
  onCancel,
  onTimeChange
}: {
  columns: DayColumn[]
  accounts: InstagramAccount[]
  onOpenItem: (contentId: number) => void
  onCancel?: (publicationId: number) => void
  onTimeChange?: (publicationId: number, time: string) => void
}) => {
  const { t } = useLocale()
  const filled = columns.filter((column) => column.items.length > 0)

  if (filled.length === 0) {
    return (
      <p className='text-muted-foreground hidden rounded-lg border border-dashed p-6 text-center text-sm md:block'>
        {t('Nothing is scheduled yet. Pick a day and add a draft.')}
      </p>
    )
  }

  return (
    <div className='hidden flex-col gap-6 md:flex'>
      {filled.map((column) => (
        <section key={column.date} className='flex flex-col gap-2'>
          <h2 className='text-sm font-medium'>{dayLabel(column.date)}</h2>
          <div className='flex flex-wrap items-start gap-2'>
            {column.items.map((item) => (
              <ScheduleCard
                key={`${item.kind}-${item.content.id}`}
                item={item}
                accounts={accounts}
                variant='list'
                onOpen={() => onOpenItem(item.content.id)}
                onCancel={
                  item.kind === 'publication' && onCancel
                    ? () => onCancel(item.publication.id)
                    : undefined
                }
                onTimeChange={
                  item.kind === 'publication' && onTimeChange
                    ? (time) => onTimeChange(item.publication.id, time)
                    : undefined
                }
              />
            ))}
          </div>
        </section>
      ))}
    </div>
  )
}

/** The date row and day panel under `lg`, where seven columns do not fit. */
const PhoneDay = ({
  column,
  accounts,
  today,
  setOver,
  onOpenDay,
  onDrop,
  onMovePublication,
  onOpenItem,
  onCancel,
  onTimeChange
}: {
  column: DayColumn
  accounts: InstagramAccount[]
  today: string
  setOver: (date: string | null) => void
  onOpenDay: (date: string) => void
  onDrop: (date: string, contentId: number) => void
  onMovePublication?: (publicationId: number, date: string) => void
  onOpenItem: (contentId: number) => void
  onCancel?: (publicationId: number) => void
  onTimeChange?: (publicationId: number, time: string) => void
}) => {
  const { t } = useLocale()
  const isPast = column.date < today

  return (
    <section
      aria-label={dayLabel(column.date)}
      className='border-border flex flex-col gap-2 rounded-lg border p-3 md:hidden'
      {...dropHandlers(column.date, setOver, onDrop, onMovePublication)}
    >
      <div className='flex items-center justify-between gap-2'>
        <h2 className='text-sm font-medium'>
          {dayLabel(column.date)}
          <span className='text-muted-foreground font-normal'>
            {' · '}
            {t('{count} posts', { count: column.items.length })}
          </span>
        </h2>

        {!isPast ? (
          <Button type='button' variant='ghost' size='sm' onClick={() => onOpenDay(column.date)}>
            <PlusIcon aria-hidden='true' className='size-4' />
            {t('Add')}
          </Button>
        ) : null}
      </div>

      {column.items.length === 0 ? (
        isPast ? (
          <p className='text-muted-foreground flex min-h-32 items-center justify-center rounded-md border border-dashed text-xs'>
            No posts on this day.
          </p>
        ) : (
          <button
            type='button'
            aria-dropeffect='copy'
            onClick={() => onOpenDay(column.date)}
            className='text-muted-foreground flex min-h-40 flex-col items-center justify-center gap-2 rounded-md border border-dashed text-xs'
          >
            <CalendarDotsIcon aria-hidden='true' className='size-5' />
            Nothing on {column.date === today ? 'today' : 'this day'} yet.
          </button>
        )
      ) : (
        <ItemList
          items={column.items}
          accounts={accounts}
          compact
          onOpenItem={onOpenItem}
          onCancel={onCancel}
          onTimeChange={onTimeChange}
        />
      )}
    </section>
  )
}

/**
 * The Schedule calendar.
 *
 * One toolbar drives all three views, account filtering, and published visibility.
 */
export const ScheduleCalendar = ({
  view,
  onViewChange,
  month,
  accounts,
  accountFilter,
  onAccountFilterChange,
  hidePublished,
  onHidePublishedChange,
  title,
  columns,
  monthColumns,
  today,
  selectedDate,
  state = 'ready',
  onPrevious,
  onNext,
  onToday,
  onSelectDate,
  onDrop,
  onMovePublication,
  onOpenDay,
  onInspectDay,
  onOpenItem,
  onCancel,
  onTimeChange
}: {
  view: CalendarView
  onViewChange: (view: CalendarView) => void
  accounts: InstagramAccount[]
  accountFilter: string
  onAccountFilterChange: (accountId: string) => void
  hidePublished: boolean
  onHidePublishedChange: (next: boolean) => void
  /** The month the label names, as any date inside it. */
  month: string
  /** `2 – 8 Nov 2026` or `November 2026`, depending on the view. */
  title: string
  /** Seven days of the shown week, Monday first. */
  columns: DayColumn[]
  monthColumns: DayColumn[]
  today: string
  selectedDate: string
  state?: CalendarState
  onPrevious: () => void
  onNext: () => void
  onToday: () => void
  onSelectDate: (date: string) => void
  onDrop: (date: string, contentId: number) => void
  onMovePublication?: (publicationId: number, date: string) => void
  onOpenDay: (date: string) => void
  onInspectDay: (date: string) => void
  onOpenItem: (contentId: number) => void
  onCancel?: (publicationId: number) => void
  onTimeChange?: (publicationId: number, time: string) => void
}) => {
  const [over, setOver] = useState<string | null>(null)
  const { t, tText } = useLocale()
  const selected = columns.find((column) => column.date === selectedDate) ?? columns[0]
  const tabs = useRef<HTMLDivElement>(null)
  const selectedAccount = accounts.find((entry) => String(entry.id) === accountFilter) ?? null

  if (state === 'error') {
    return (
      <div
        role='alert'
        className='border-border text-muted-foreground rounded-lg border border-dashed p-6 text-sm'
      >
        {t('The calendar could not be loaded. Check your connection and try again.')}
      </div>
    )
  }

  return (
    <div className='flex flex-col gap-3'>
      <div className='flex flex-wrap items-center justify-between gap-2'>
        <div className='flex items-center gap-1'>
          <Button
            type='button'
            variant='ghost'
            size='icon-sm'
            aria-label={view === 'month' ? 'Previous month' : 'Previous week'}
            onClick={onPrevious}
          >
            <CaretLeftIcon aria-hidden='true' className='size-4' />
          </Button>

          <span className='min-w-40 text-sm font-medium tabular-nums'>{title}</span>

          <Button
            type='button'
            variant='ghost'
            size='icon-sm'
            aria-label={view === 'month' ? 'Next month' : 'Next week'}
            onClick={onNext}
          >
            <CaretRightIcon aria-hidden='true' className='size-4' />
          </Button>

          <Button type='button' variant='outline' size='sm' className='ml-1' onClick={onToday}>
            {t('Today')}
          </Button>
        </div>

        <div className='flex flex-wrap items-center gap-2'>
          {accounts.length > 1 ? (
            <Select value={accountFilter} onValueChange={(value) => onAccountFilterChange(value ?? 'all')}>
              <SelectTrigger aria-label={t('Filter by account')} className='h-8 w-40 text-xs'>
                <SelectValue placeholder={t('All accounts')}>
                  {selectedAccount ? `@${selectedAccount.handle}` : t('All accounts')}
                </SelectValue>
              </SelectTrigger>
              <SelectContent>
                <SelectItem value='all'>{t('All accounts')}</SelectItem>
                {accounts.map((account) => (
                  <SelectItem key={account.id} value={String(account.id)}>
                    @{account.handle}
                  </SelectItem>
                ))}
              </SelectContent>
            </Select>
          ) : null}

          <Button
            type='button'
            variant={hidePublished ? 'secondary' : 'outline'}
            size='sm'
            aria-pressed={hidePublished}
            onClick={() => onHidePublishedChange(!hidePublished)}
            className='gap-1.5 text-xs'
          >
            <EyeSlashIcon aria-hidden='true' className='size-3.5' />
            {t('Hide published')}
          </Button>

          {/* Below `md` there is no room for a week of columns, so the day panel is the only view. */}
          <div
            ref={tabs}
            role='tablist'
            aria-label={t('Calendar view')}
            className='bg-muted hidden items-center gap-0.5 rounded-md p-0.5 md:flex'
          >
            {VIEWS.map((entry) => (
              <Button
                key={entry.value}
                type='button'
                role='tab'
                aria-selected={view === entry.value}
                variant={view === entry.value ? 'secondary' : 'ghost'}
                size='sm'
                onClick={() => onViewChange(entry.value)}
                className='gap-1.5'
              >
                <entry.icon aria-hidden='true' className='size-3.5' />
                {tText(entry.label)}
              </Button>
            ))}
          </div>
        </div>
      </div>

      {view === 'week' ? (
        <WeekGrid
          columns={columns}
          accounts={accounts}
          today={today}
          state={state}
          over={over}
          setOver={setOver}
          onDrop={onDrop}
          onMovePublication={onMovePublication}
          onOpenDay={onOpenDay}
          onInspectDay={onInspectDay}
          onOpenItem={onOpenItem}
          onCancel={onCancel}
          onTimeChange={onTimeChange}
        />
      ) : null}

      {view === 'month' ? (
        <MonthGrid
          month={month}
          columns={monthColumns}
          today={today}
          selectedDate={selectedDate}
          over={over}
          setOver={setOver}
          onDrop={onDrop}
          onMovePublication={onMovePublication}
          onOpenDay={onOpenDay}
          onInspectDay={onInspectDay}
        />
      ) : null}

      {view === 'list' ? (
        <ListView
          columns={monthColumns}
          accounts={accounts}
          onOpenItem={onOpenItem}
          onCancel={onCancel}
          onTimeChange={onTimeChange}
        />
      ) : null}

      <div className='flex flex-col gap-3 md:hidden'>
        <div className='grid grid-cols-7 gap-1'>
          {columns.map((column) => {
            const isToday = column.date === today
            const isSelected = column.date === selectedDate
            const index = columns.indexOf(column)

            return (
              <button
                key={column.date}
                type='button'
                aria-pressed={isSelected}
                aria-current={isToday ? 'date' : undefined}
                aria-label={dayLabel(column.date)}
                onClick={() => onSelectDate(column.date)}
                {...dropHandlers(column.date, setOver, onDrop, onMovePublication)}
                className={cn(
                  'flex min-h-11 flex-col items-center justify-center gap-0.5 rounded-md py-1 tabular-nums transition-colors',
                  isSelected ? 'bg-foreground text-background' : 'hover:bg-muted',
                  isToday && !isSelected && 'ring-foreground ring-1 ring-inset'
                )}
              >
                <span className='text-xs opacity-70'>{DAY_SHORT[index % 7]}</span>
                <span className='text-sm font-semibold'>{Number(column.date.slice(-2))}</span>
                <span
                  aria-hidden='true'
                  className={cn(
                    'bg-current size-1 rounded-full',
                    column.items.length === 0 && 'opacity-0'
                  )}
                />
              </button>
            )
          })}
        </div>

        {selected ? (
          <PhoneDay
            column={selected}
            accounts={accounts}
            today={today}
            setOver={setOver}
            onOpenDay={onOpenDay}
            onDrop={onDrop}
            onMovePublication={onMovePublication}
            onOpenItem={onOpenItem}
            onCancel={onCancel}
            onTimeChange={onTimeChange}
          />
        ) : null}
      </div>
    </div>
  )
}

export default ScheduleCalendar
