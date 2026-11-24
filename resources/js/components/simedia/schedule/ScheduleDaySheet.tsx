import { CalendarDotsIcon, PlusIcon } from '@phosphor-icons/react'

import { useLocale } from '@/components/LocaleProvider'
import ScheduleCard from '@/components/simedia/schedule/ScheduleCard'
import { Button } from '@/components/ui/button'
import { ScrollArea } from '@/components/ui/scroll-area'
import {
  Sheet,
  SheetContent,
  SheetDescription,
  SheetHeader,
  SheetTitle
} from '@/components/ui/sheet'
import { dayLabel } from '@/lib/schedule'
import type { InstagramAccount } from '@/types/narvia-types'
import type { ScheduleItem } from '@/types/schedule'

/** Slide-over detail panel for inspecting and editing all posts on a single day. */
const ScheduleDaySheet = ({
  open,
  date,
  items,
  accounts,
  today,
  onOpenChange,
  onAddDrafts,
  onOpenItem,
  onCancel,
  onTimeChange
}: {
  open: boolean
  date: string
  items: ScheduleItem[]
  accounts: InstagramAccount[]
  today: string
  onOpenChange: (open: boolean) => void
  onAddDrafts: (date: string) => void
  onOpenItem: (contentId: number) => void
  onCancel?: (publicationId: number) => void
  onTimeChange?: (publicationId: number, time: string) => void
}) => {
  const { t } = useLocale()
  const isPast = date < today

  return (
    <Sheet open={open} onOpenChange={onOpenChange}>
      <SheetContent side='right' className='flex w-full flex-col gap-0 p-0 sm:max-w-md'>
        <SheetHeader className='border-border shrink-0 gap-1.5 border-b p-4 pr-12'>
          <div className='flex items-center justify-between gap-2'>
            <SheetTitle className='text-base font-semibold'>{dayLabel(date)}</SheetTitle>
            <span className='bg-muted text-muted-foreground rounded-full px-2 py-0.5 text-xs font-medium tabular-nums'>
              {items.length} {items.length === 1 ? 'post' : 'posts'}
            </span>
          </div>
          <SheetDescription className='text-xs'>
            {isPast
              ? t('Past schedule history for this day.')
              : t('Posts are ordered by posting time. Edit times or cancel pending posts here.')}
          </SheetDescription>
        </SheetHeader>

        <ScrollArea className='min-h-0 flex-1'>
          <div className='flex flex-col gap-2.5 p-4'>
            {items.length === 0 ? (
              <div className='border-border text-muted-foreground flex flex-col items-center justify-center gap-2 rounded-xl border border-dashed py-10 text-center text-sm'>
                <CalendarDotsIcon aria-hidden='true' className='size-6' />
                <p>{t('No posts scheduled for this day.')}</p>
              </div>
            ) : (
              items.map((item) => (
                <ScheduleCard
                  key={`${item.kind}-${item.content.id}`}
                  item={item}
                  accounts={accounts}
                  variant='sheet'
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
              ))
            )}
          </div>
        </ScrollArea>

        {!isPast ? (
          <div className='border-border shrink-0 border-t p-4'>
            <Button
              type='button'
              className='w-full'
              onClick={() => {
                onOpenChange(false)
                onAddDrafts(date)
              }}
            >
              <PlusIcon aria-hidden='true' className='size-4' />
              Add drafts to this day
            </Button>
          </div>
        ) : null}
      </SheetContent>
    </Sheet>
  )
}

export default ScheduleDaySheet
