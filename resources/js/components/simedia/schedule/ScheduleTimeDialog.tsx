import { useEffect, useState } from 'react'

import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { queueMoments } from '@/lib/schedule'
import type { ScheduleDraft } from '@/types/schedule'

const SPACING_CHOICES = [0, 5, 15, 30, 60]

/**
 * When a queued draft goes out, and how long the queue waits between items.
 *
 * The spacing is the screen's "every so many minutes": drafts dropped together post five minutes
 * apart instead of at the same second. A time that has already passed is refused here as well as on
 * the server, so the operator sees it before the request.
 */
export const ScheduleTimeDialog = ({
  open,
  draft,
  onOpenChange,
  onSubmit
}: {
  open: boolean
  draft: ScheduleDraft
  onOpenChange: (open: boolean) => void
  onSubmit: (request: ScheduleDraft) => Promise<void>
}) => {
  const [value, setValue] = useState<ScheduleDraft>(draft)
  const [busy, setBusy] = useState(false)

  useEffect(() => setValue(draft), [draft, open])

  // The preview and the request read the same function, so the times shown are the times sent.
  const moments = queueMoments(value.date, value.contentIds.length, value.time, value.spacingMinutes)
  const moment = value.date && value.time ? new Date(`${value.date}T${value.time}`) : null
  const past = moment !== null && moment.getTime() < Date.now()

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className='w-[26rem]! max-w-[calc(100vw-2rem)]!'>
        <DialogTitle className='font-heading text-xl leading-7 font-semibold'>Schedule</DialogTitle>
        <DialogDescription className='text-muted-foreground -mt-3 text-sm'>
          {value.contentIds.length <= 1
            ? 'One draft goes out at this time.'
            : `${value.contentIds.length} drafts go out in this order, ${value.spacingMinutes === 0 ? 'all at once' : `${value.spacingMinutes} minutes apart`}.`}
        </DialogDescription>

        <div className='flex flex-col gap-3'>
          <div className='flex flex-col gap-1.5'>
            <Label htmlFor='schedule-date' className='text-xs'>
              Date
            </Label>
            <Input
              id='schedule-date'
              type='date'
              value={value.date}
              onChange={(event) => setValue({ ...value, date: event.target.value })}
            />
          </div>

          <div className='flex flex-col gap-1.5'>
            <Label htmlFor='schedule-time' className='text-xs'>
              Time
            </Label>
            <Input
              id='schedule-time'
              type='time'
              value={value.time}
              onChange={(event) => setValue({ ...value, time: event.target.value })}
            />
          </div>

          <div className='flex flex-col gap-1.5'>
            <span className='text-xs'>Spacing between posts</span>
            <div id='schedule-spacing' className='flex flex-wrap gap-1.5'>
              {SPACING_CHOICES.map((minutes) => (
                <Button
                  key={minutes}
                  type='button'
                  size='sm'
                  variant={value.spacingMinutes === minutes ? 'default' : 'outline'}
                  onClick={() => setValue({ ...value, spacingMinutes: minutes })}
                >
                  {minutes === 0 ? 'Together' : `${minutes} min`}
                </Button>
              ))}
            </div>
          </div>

          {moments.length > 1 ? (
            <p className='text-muted-foreground text-xs tabular-nums'>
              Times: {moments.map((entry) => entry.time).join(' · ')}
            </p>
          ) : null}

          {past ? (
            <p role='alert' className='text-destructive text-xs'>
              That time is in the past. Pick a later one.
            </p>
          ) : null}
        </div>

        <div className='flex justify-end gap-2'>
          <Button type='button' variant='outline' onClick={() => onOpenChange(false)}>
            Cancel
          </Button>
          <Button
            type='button'
            disabled={busy || past || !value.date || !value.time}
            onClick={() => {
              setBusy(true)
              void onSubmit(value).finally(() => setBusy(false))
            }}
          >
            Schedule
          </Button>
        </div>
      </DialogContent>
    </Dialog>
  )
}

export default ScheduleTimeDialog
