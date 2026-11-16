import { useEffect, useState } from 'react'

import { CheckIcon } from '@phosphor-icons/react'

import ContentPreview from '@/components/simedia/content/ContentPreview'
import { Button } from '@/components/ui/button'
import { ScrollArea } from '@/components/ui/scroll-area'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle
} from '@/components/ui/dialog'
import { dayLabel } from '@/lib/schedule'
import { cn } from '@/lib/utils'
import type { Content, InstagramAccount } from '@/types/narvia-types'

const SPACING_CHOICES = [0, 5, 15, 30, 60]

/**
 * Choose drafts for one day, and say when the first goes and how far apart the rest follow.
 *
 * One panel does both jobs: the list is the choice, the two fields under it are the timing, and the
 * preview is the queue that will actually be written. There is no second screen and no drawer.
 */
const ScheduleAddDialog = ({
  open,
  date,
  contents,
  accounts,
  taken,
  defaultStart,
  onOpenChange,
  onSubmit
}: {
  open: boolean
  date: string
  contents: Content[]
  /** The accounts, so a draft can name the handle it will post from. */
  accounts: InstagramAccount[]
  /** Content ids that already hold a live publication, with the reason they cannot be picked. */
  taken: Map<number, string>
  defaultStart: string
  onOpenChange: (open: boolean) => void
  onSubmit: (contentIds: number[], start: string, spacing: number) => void
}) => {
  const [picked, setPicked] = useState<number[]>([])
  const [start, setStart] = useState(defaultStart)
  const [spacing, setSpacing] = useState(5)

  // Each opening starts clean: a choice from yesterday's dialog is not this day's choice.
  useEffect(() => {
    if (!open) {
      return
    }

    setPicked([])
    setStart(defaultStart)
    setSpacing(5)
  }, [open, date, defaultStart])

  const toggle = (contentId: number) => {
    setPicked((current) =>
      current.includes(contentId)
        ? current.filter((candidate) => candidate !== contentId)
        : [...current, contentId]
    )
  }

  const canSubmit = picked.length > 0 && /^\d{2}:\d{2}$/.test(start)

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className='flex max-h-[85svh] flex-col gap-0 p-0 sm:max-w-lg'>
        <DialogHeader className='border-border shrink-0 gap-1 border-b p-4'>
          <DialogTitle>Add to {dayLabel(date)}</DialogTitle>
          <DialogDescription>
            Pick the drafts, then set the first hour. Each one after follows the spacing.
          </DialogDescription>
        </DialogHeader>

        <ScrollArea className='min-h-0 flex-1'>
        <div className='p-4'>
          {contents.length === 0 ? (
            <p className='text-muted-foreground rounded-md border border-dashed p-4 text-sm'>
              No drafts waiting. Everything is either placed or published.
            </p>
          ) : (
            <ul className='flex flex-col gap-1'>
              {contents.map((content) => {
                const blocked = taken.get(content.id)
                const isPicked = picked.includes(content.id)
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
                        'hover:bg-muted flex w-full items-center gap-3 rounded-md p-2 text-left transition-colors',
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
                          {blocked ?? (handle ? `@${handle}` : 'No account yet')}
                        </span>
                      </span>

                      <span
                        aria-hidden='true'
                        className={cn(
                          'flex size-5 shrink-0 items-center justify-center rounded-sm border',
                          isPicked ? 'bg-foreground text-background border-foreground' : 'border-input'
                        )}
                      >
                        {isPicked ? <CheckIcon className='size-3.5' /> : null}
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
          <div className='flex flex-wrap items-start gap-3'>
            <label className='flex flex-col gap-1 text-xs'>
              <span className='text-muted-foreground'>Starts</span>
              <input
                type='time'
                value={start}
                onChange={(event) => setStart(event.target.value)}
                className='border-input bg-background text-foreground h-8 rounded-md border px-2 text-sm tabular-nums'
              />
            </label>

            <label className='flex flex-col gap-1 text-xs'>
              <span className='text-muted-foreground'>Spacing</span>
              <select
                value={spacing}
                onChange={(event) => setSpacing(Number(event.target.value))}
                className='border-input bg-background text-foreground h-8 rounded-md border px-2 text-sm'
              >
                {SPACING_CHOICES.map((minutes) => (
                  <option key={minutes} value={minutes}>
                    {minutes === 0 ? 'Together' : `${minutes} min`}
                  </option>
                ))}
              </select>
            </label>

            <p className='text-muted-foreground max-w-52 flex-1 self-end pb-1.5 text-xs leading-4'>
              {spacing === 0
                ? 'Every draft goes out at the same hour.'
                : `Each draft goes out ${spacing} minutes after the one before.`}
            </p>
          </div>

          <DialogFooter className='gap-2 sm:justify-end'>
            <Button type='button' variant='outline' onClick={() => onOpenChange(false)}>
              Cancel
            </Button>
            <Button
              type='button'
              disabled={!canSubmit}
              onClick={() => {
                onSubmit(picked, start, spacing)
                onOpenChange(false)
              }}
            >
              {picked.length === 1 ? 'Schedule 1 draft' : `Schedule ${picked.length} drafts`}
            </Button>
          </DialogFooter>
        </div>
      </DialogContent>
    </Dialog>
  )
}

export default ScheduleAddDialog
