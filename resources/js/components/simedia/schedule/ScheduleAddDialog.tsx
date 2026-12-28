import { useEffect, useMemo, useState } from 'react'

import { CheckIcon, MagnifyingGlassIcon } from '@phosphor-icons/react'

import ContentPreview from '@/components/simedia/content/ContentPreview'
import { useLocale } from '@/components/LocaleProvider'
import { Button } from '@/components/ui/button'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle
} from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { ScrollArea } from '@/components/ui/scroll-area'
import { Switch } from '@/components/ui/switch'
import { dayLabel, queueMoments, shortDayLabel, spreadMoments } from '@/lib/schedule'
import { cn } from '@/lib/utils'
import type { Content, InstagramAccount } from '@/types/narvia-types'

const SPACING_CHOICES = [
  { minutes: 0, label: 'Together' },
  { minutes: 15, label: '15 min' },
  { minutes: 30, label: '30 min' },
  { minutes: 60, label: '1 hour' },
  { minutes: 120, label: '2 hours' },
  { minutes: 180, label: '3 hours' },
  { minutes: 240, label: '4 hours' }
] as const

const PRIME_TIMES = ['09:00', '12:00', '15:00', '18:00', '20:00'] as const
const PER_DAY_CHOICES = [1, 2, 3, 4] as const

/**
 * Choose drafts, pick the target date and timing, and preview the exact posting slot for each row.
 */
const ScheduleAddDialog = ({
  open,
  date,
  today,
  contents,
  accounts,
  taken,
  defaultStart,
  onOpenChange,
  onSubmit,
  onCreateDraft
}: {
  open: boolean
  date: string
  today: string
  contents: Content[]
  /** The accounts, so a draft can name the handle it will post from. */
  accounts: InstagramAccount[]
  /** Content ids that already hold a live publication, with the reason they cannot be picked. */
  taken: Map<number, string>
  defaultStart: string
  onOpenChange: (open: boolean) => void
  onSubmit: (
    targetDate: string,
    contentIds: number[],
    moments: { date: string; time: string }[]
  ) => void
  onCreateDraft?: () => void
}) => {
  const { t, tText } = useLocale()
  const safeInitialDate = date < today ? today : date
  const [targetDate, setTargetDate] = useState(safeInitialDate)
  const [picked, setPicked] = useState<number[]>([])
  const [start, setStart] = useState(defaultStart)
  const [spacing, setSpacing] = useState(30)
  const [spread, setSpread] = useState(false)
  const [perDay, setPerDay] = useState(2)
  const [query, setQuery] = useState('')
  const [accountFilter, setAccountFilter] = useState<string>('all')

  // Each opening starts clean: a choice from yesterday's dialog is not this day's choice.
  useEffect(() => {
    if (!open) {
      return
    }

    setTargetDate(date < today ? today : date)
    setPicked([])
    setStart(defaultStart)
    setSpacing(30)
    setSpread(false)
    setPerDay(2)
    setQuery('')
    setAccountFilter('all')
  }, [open, date, today, defaultStart])

  const filteredContents = useMemo(() => {
    const normalized = query.trim().toLowerCase()

    return contents.filter((content) => {
      const accountId = content.targets?.[0]?.account_id

      if (accountFilter !== 'all' && String(accountId ?? '') !== accountFilter) {
        return false
      }

      if (normalized !== '' && !content.title.toLowerCase().includes(normalized)) {
        return false
      }

      return true
    })
  }, [contents, query, accountFilter])

  const selectableFilteredIds = useMemo(
    () => filteredContents.filter((content) => taken.get(content.id) === undefined).map((content) => content.id),
    [filteredContents, taken]
  )

  const allFilteredPicked =
    selectableFilteredIds.length > 0 &&
    selectableFilteredIds.every((id) => picked.includes(id))

  const toggle = (contentId: number) => {
    setPicked((current) =>
      current.includes(contentId)
        ? current.filter((candidate) => candidate !== contentId)
        : [...current, contentId]
    )
  }

  const toggleSelectAll = () => {
    if (allFilteredPicked) {
      setPicked((current) => current.filter((id) => !selectableFilteredIds.includes(id)))

      return
    }

    setPicked((current) => Array.from(new Set([...current, ...selectableFilteredIds])))
  }

  const moments = useMemo(
    () =>
      spread
        ? spreadMoments(targetDate, picked.length, start, perDay, spacing)
        : queueMoments(targetDate, picked.length, start, spacing),
    [spread, targetDate, picked.length, start, perDay, spacing]
  )

  const momentByContentId = useMemo(() => {
    const map = new Map<number, { date: string; time: string }>()

    picked.forEach((id, index) => {
      const slot = moments[index]

      if (slot) {
        map.set(id, slot)
      }
    })

    return map
  }, [picked, moments])

  const canSubmit =
    picked.length > 0 &&
    targetDate >= today &&
    /^\d{2}:\d{2}$/.test(start) &&
    moments.length === picked.length

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className='flex h-[min(46rem,88svh)] max-h-[88svh] flex-col gap-0 overflow-hidden p-0 sm:max-w-xl'>
        <DialogHeader className='border-border shrink-0 gap-2 border-b p-4'>
          <div className='flex flex-wrap items-center justify-between gap-2 pr-6'>
            <DialogTitle>{t('Schedule for {date}', { date: dayLabel(targetDate) })}</DialogTitle>
            <input
              type='date'
              min={today}
              value={targetDate}
              aria-label={t('Schedule date')}
              onChange={(event) => {
                if (event.target.value) {
                  setTargetDate(event.target.value)
                }
              }}
              className='border-input bg-background text-foreground h-8 rounded-md border px-2 text-xs tabular-nums'
            />
          </div>
          <DialogDescription>
            {t('Pick the drafts, set the first hour, and review each scheduled slot before confirming.')}
          </DialogDescription>
        </DialogHeader>

        {contents.length > 0 ? (
          <div className='border-border flex shrink-0 flex-col gap-2 border-b px-4 py-2.5'>
            <div className='flex items-center gap-2'>
              <div className='relative flex-1'>
                <MagnifyingGlassIcon
                  aria-hidden='true'
                  className='text-muted-foreground pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2'
                />
                <Input
                  type='search'
                  value={query}
                  onChange={(event) => setQuery(event.target.value)}
                  placeholder={t('Search drafts...')}
                  aria-label={t('Search drafts')}
                  className='h-8 pl-8 text-xs'
                />
              </div>

              <Button
                type='button'
                variant='ghost'
                size='sm'
                disabled={selectableFilteredIds.length === 0}
                onClick={toggleSelectAll}
                className='h-8 shrink-0 text-xs'
              >
                {allFilteredPicked ? t('Clear') : t('Select all ({count})', { count: selectableFilteredIds.length })}
              </Button>
            </div>

            {accounts.length > 1 ? (
              <ScrollArea orientation='horizontal' className='w-full whitespace-nowrap pb-2'>
                <div className='flex w-max items-center gap-1'>
                  <button
                    type='button'
                    onClick={() => setAccountFilter('all')}
                    className={cn(
                      'cursor-pointer rounded-full px-2.5 py-0.5 text-[11px] font-medium transition-colors',
                      accountFilter === 'all'
                        ? 'bg-foreground text-background'
                        : 'bg-muted text-muted-foreground hover:text-foreground'
                    )}
                  >
                    {t('All accounts')}
                  </button>
                  {accounts.map((account) => (
                    <button
                      key={account.id}
                      type='button'
                      onClick={() => setAccountFilter(String(account.id))}
                      className={cn(
                        'cursor-pointer rounded-full px-2.5 py-0.5 text-[11px] font-medium transition-colors',
                        accountFilter === String(account.id)
                          ? 'bg-foreground text-background'
                          : 'bg-muted text-muted-foreground hover:text-foreground'
                      )}
                    >
                      @{account.handle}
                    </button>
                  ))}
                </div>
              </ScrollArea>
            ) : null}
          </div>
        ) : null}

        <ScrollArea className='min-h-0 flex-1 overflow-hidden'>
          <div className='p-4'>
            {contents.length === 0 ? (
              <div className='border-border flex flex-col items-start gap-3 rounded-md border border-dashed p-4'>
                <p className='text-muted-foreground text-sm'>
                  {t('No drafts waiting. Everything is either placed or published.')}
                </p>
                {onCreateDraft ? (
                  <Button type='button' size='sm' onClick={onCreateDraft}>
                    {t('Create draft')}
                  </Button>
                ) : null}
              </div>
            ) : filteredContents.length === 0 ? (
              <p className='text-muted-foreground rounded-md border border-dashed p-4 text-sm'>
                {t('No drafts match your filter.')}
              </p>
            ) : (
              <ul className='flex flex-col gap-1'>
                {filteredContents.map((content) => {
                  const blocked = taken.get(content.id)
                  const isPicked = picked.includes(content.id)
                  const slot = momentByContentId.get(content.id)
                  const accountId = content.targets?.[0]?.account_id
                  const handle = accounts.find((account) => account.id === accountId)?.handle

                  return (
                    <li key={content.id}>
                      <button
                        type='button'
                        disabled={blocked !== undefined}
                        aria-pressed={isPicked}
                        onClick={() => toggle(content.id)}
                        className={cn(
                          'hover:bg-muted flex w-full cursor-pointer items-center gap-3 rounded-lg p-2 text-left transition-colors',
                          isPicked && 'bg-muted',
                          blocked !== undefined && 'cursor-not-allowed opacity-60'
                        )}
                      >
                        <span className='bg-muted aspect-[4/5] w-9 shrink-0 overflow-hidden rounded-sm'>
                          <ContentPreview content={content} className='h-full! w-full!' />
                        </span>

                        <span className='min-w-0 flex-1'>
                          <span className='block truncate text-sm font-medium'>{content.title}</span>
                          <span className='text-muted-foreground block truncate text-xs'>
                            {blocked ?? (handle ? `@${handle}` : t('No account yet'))}
                          </span>
                        </span>

                        {slot ? (
                          <span className='bg-primary/12 text-foreground shrink-0 rounded-full px-2 py-0.5 text-[11px] font-medium tabular-nums'>
                            {slot.date !== targetDate ? `${shortDayLabel(slot.date)} · ${slot.time}` : slot.time}
                          </span>
                        ) : null}

                        <span
                          aria-hidden='true'
                          className={cn(
                            'flex size-5 shrink-0 items-center justify-center rounded-full border',
                            isPicked
                              ? 'bg-primary text-primary-foreground border-primary'
                              : 'border-input'
                          )}
                        >
                          {isPicked ? <CheckIcon className='size-3' weight='bold' /> : null}
                        </span>
                      </button>
                    </li>
                  )
                })}
              </ul>
            )}
          </div>
        </ScrollArea>

        <div className='border-border flex shrink-0 flex-col gap-3 border-t p-4'>
          <div className='flex flex-wrap items-center gap-1.5'>
            <span className='text-muted-foreground mr-1 text-xs'>Quick time:</span>
            {PRIME_TIMES.map((preset) => (
              <button
                key={preset}
                type='button'
                onClick={() => setStart(preset)}
                className={cn(
                  'cursor-pointer rounded-full px-2 py-0.5 text-[11px] font-medium tabular-nums transition-colors',
                  start === preset
                    ? 'bg-foreground text-background'
                    : 'bg-muted text-muted-foreground hover:text-foreground'
                )}
              >
                {preset}
              </button>
            ))}
          </div>

          <div className='flex flex-wrap items-end gap-3'>
            <label className='flex flex-col gap-1 text-xs'>
              <span className='text-muted-foreground'>{t('Starts')}</span>
              <input
                type='time'
                value={start}
                onChange={(event) => setStart(event.target.value)}
                className='border-input bg-background text-foreground h-8 rounded-md border px-2 text-sm tabular-nums'
              />
            </label>

            <label className='flex flex-col gap-1 text-xs'>
              <span className='text-muted-foreground'>{t('Spacing')}</span>
              <select
                value={spacing}
                onChange={(event) => setSpacing(Number(event.target.value))}
                className='border-input bg-background text-foreground h-8 rounded-md border px-2 text-sm'
              >
                {SPACING_CHOICES.map((choice) => (
                  <option key={choice.minutes} value={choice.minutes}>
                    {tText(choice.label)}
                  </option>
                ))}
              </select>
            </label>

            <label className='ml-auto flex cursor-pointer items-center gap-2 pb-1 text-xs'>
              <Switch checked={spread} onCheckedChange={setSpread} />
              <span className='font-medium'>{t('Spread across days')}</span>
            </label>

            {spread ? (
              <label className='flex flex-col gap-1 text-xs'>
                <span className='text-muted-foreground'>{t('Per day')}</span>
                <select
                  value={perDay}
                  onChange={(event) => setPerDay(Number(event.target.value))}
                  className='border-input bg-background text-foreground h-8 rounded-md border px-2 text-sm tabular-nums'
                >
                  {PER_DAY_CHOICES.map((count) => (
                    <option key={count} value={count}>
                      {t('{count} / day', { count })}
                    </option>
                  ))}
                </select>
              </label>
            ) : null}
          </div>

          <DialogFooter className='gap-2 sm:justify-end'>
            <Button type='button' variant='outline' onClick={() => onOpenChange(false)}>
              {t('Cancel')}
            </Button>
            <Button
              type='button'
              disabled={!canSubmit}
              onClick={() => {
                onSubmit(targetDate, picked, moments)
                onOpenChange(false)
              }}
            >
              {t('Schedule {count} drafts', { count: picked.length })}
            </Button>
          </DialogFooter>
        </div>
      </DialogContent>
    </Dialog>
  )
}

export default ScheduleAddDialog
