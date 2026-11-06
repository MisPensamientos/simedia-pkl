import { useState } from 'react'

import { router, usePage } from '@inertiajs/react'
import { CalendarDotsIcon } from '@phosphor-icons/react'
import { toast } from 'sonner'

import ScheduleCalendar from '@/components/simedia/schedule/ScheduleCalendar'
import ScheduleDrawer from '@/components/simedia/schedule/ScheduleDrawer'
import ScheduleTimeDialog from '@/components/simedia/schedule/ScheduleTimeDialog'
import { SimediaEmptyState, SimediaPageHeader } from '@/components/simedia/SimediaUi'
import { Button } from '@/components/ui/button'
import AppLayout from '@/layouts/AppLayout'
import { canDrop, drawerContents, groupsFor, queueMoments, weekDays } from '@/lib/schedule'
import type { Content, InstagramAccount, Publication } from '@/types/narvia-types'
import type { ScheduleDraft } from '@/types/schedule'

type SchedulePageProps = {
  contents: Content[]
  publications: Publication[]
  accounts: InstagramAccount[]
  lastDay: string
}

const EMPTY_DRAFT: ScheduleDraft = { contentIds: [], date: '', time: '09:00', spacingMinutes: 5 }

/** One JSON call tagged so Laravel's CSRF middleware accepts it; the same helper Content uses. */
const apiRequest = async (method: string, url: string, body: unknown): Promise<void> => {
  const response = await fetch(url, {
    method,
    headers: {
      Accept: 'application/json',
      'Content-Type': 'application/json',
      'X-Requested-With': 'XMLHttpRequest',
      // `(?:^|;\s*)` anchors the name so the logout cookie `XSRF-TOKEN-DELETED` is not read.
      'X-XSRF-TOKEN': decodeURIComponent(document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/)?.[1] ?? '')
    },
    body: JSON.stringify(body)
  })

  if (!response.ok) {
    const payload = (await response.json().catch(() => null)) as {
      message?: string
      errors?: Record<string, string[]>
    } | null

    throw new Error(
      Object.values(payload?.errors ?? {})[0]?.[0] ??
        payload?.message ??
        `The publication could not be scheduled (HTTP ${response.status}).`
    )
  }
}

/**
 * The Schedule page.
 *
 * The calendar is the screen; the drawer only feeds it. A drop and the drawer's `Schedule` button
 * open the same dialog, so the mouse and the keyboard take one path from here.
 */
const Schedule = () => {
  const { contents, publications, lastDay } = usePage<SchedulePageProps>().props
  const [anchor] = useState(lastDay)
  const [drawerOpen, setDrawerOpen] = useState(false)
  const [dialog, setDialog] = useState<ScheduleDraft | null>(null)

  const days = weekDays(anchor)
  const columns = groupsFor(days, publications, contents)
  const waiting = drawerContents(columns, contents)

  // A card scheduled from the drawer without a drop has no day of its own yet; the dialog opens on
  // today rather than on the week's Monday, which is usually already behind the operator.
  const today = days.includes(lastDay) ? lastDay : days[0]

  const openFor = (contentIds: number[], date: string) =>
    setDialog({ ...EMPTY_DRAFT, contentIds, date })

  /** One request per draft, spaced by the queue's minutes; a refusal names the draft it stopped on. */
  const submit = async (request: ScheduleDraft) => {
    const moments = queueMoments(request.date, request.contentIds.length, request.time, request.spacingMinutes)

    for (const [index, contentId] of request.contentIds.entries()) {
      const content = contents.find((entry) => entry.id === contentId)

      if (!content) {
        toast.error('That draft is no longer on this page. Reload and try again.')

        return
      }

      const verdict = canDrop(content, publications)

      if (!verdict.ok) {
        toast.error(verdict.reason)

        return
      }

      const moment = moments[index]

      if (!moment) {
        toast.error('That time could not be read. Pick another one.')

        return
      }

      try {
        await apiRequest('POST', `/api/v1/contents/${contentId}/schedule`, {
          scheduled_at: new Date(`${moment.date}T${moment.time}`).toISOString()
        })
      } catch (caught) {
        toast.error(caught instanceof Error ? caught.message : 'The draft could not be scheduled.')

        return
      }
    }

    setDialog(null)
    router.reload()
  }

  const cancel = async (publicationId: number) => {
    try {
      await apiRequest('POST', `/api/v1/publications/${publicationId}/cancel`, {})
      router.reload()
    } catch (caught) {
      toast.error(caught instanceof Error ? caught.message : 'The publication could not be cancelled.')
    }
  }

  const nothingYet = contents.length === 0 && publications.length === 0

  return (
    <AppLayout>
      <div className='flex flex-col gap-6'>
        <SimediaPageHeader
          title='Schedule'
          description='Drag a draft onto a day, then set the time it goes out.'
          actions={
            <Button type='button' size='sm' onClick={() => setDrawerOpen(true)}>
              Schedule drafts
            </Button>
          }
        />

        {nothingYet ? (
          <div className='border-border rounded-lg border border-dashed'>
            <SimediaEmptyState
              icon={<CalendarDotsIcon aria-hidden='true' className='size-5' />}
              title='Nothing to schedule yet'
              description='Save a draft on the Create page and it waits here.'
            />
          </div>
        ) : (
          <div className='flex flex-col gap-4'>
            <div className='min-w-0 flex-1'>
              <ScheduleCalendar
                columns={columns}
                today={lastDay}
                onDrop={(date, contentId) => {
                  // The drop is the end of the drag, so the sheet steps aside for the time dialog.
                  setDrawerOpen(false)
                  openFor([contentId], date)
                }}
                onOpenDay={(date) => openFor(waiting.map((content) => content.id), date)}
                onOpenItem={() => router.visit('/simedia/content')}
                onCancel={(publicationId) => void cancel(publicationId)}
              />
            </div>
          </div>
        )}

        <ScheduleDrawer
          open={drawerOpen}
          onOpenChange={setDrawerOpen}
          contents={waiting}
          publications={publications}
          onDragStart={(contentId) => {
            // Carrying a card: step aside so the days are reachable. Ending anywhere but a day is a
            // cancelled drag, so the sheet comes back rather than leaving the operator without it.
            setDrawerOpen(contentId === -1)
          }}
          onSchedule={(contentId) => {
            setDrawerOpen(false)
            openFor([contentId], today)
          }}
        />

        <ScheduleTimeDialog
          open={dialog !== null}
          draft={dialog ?? EMPTY_DRAFT}
          onOpenChange={(open) => !open && setDialog(null)}
          onSubmit={submit}
        />
      </div>
    </AppLayout>
  )
}

export default Schedule
