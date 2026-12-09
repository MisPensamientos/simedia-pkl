import { useEffect, useMemo, useState } from 'react'

import { router, usePage } from '@inertiajs/react'
import { CalendarDotsIcon } from '@phosphor-icons/react'
import { toast } from 'sonner'

import ContentDetailDialog from '@/components/simedia/content/ContentDetailDialog'
import ScheduleAddDialog from '@/components/simedia/schedule/ScheduleAddDialog'
import ScheduleCalendar from '@/components/simedia/schedule/ScheduleCalendar'
import ScheduleDaySheet from '@/components/simedia/schedule/ScheduleDaySheet'
import { useLocale } from '@/components/LocaleProvider'
import { useCreate } from '@/components/simedia/create/CreateProvider'
import { SimediaEmptyState, SimediaPageHeader } from '@/components/simedia/SimediaUi'
import { Button } from '@/components/ui/button'
import AppLayout from '@/layouts/AppLayout'
import { buildPublicationGrid, findPublicationRow } from '@/lib/content-grid'
import { apiRequest as sendApiRequest } from '@/lib/http'
import { useDayRollover } from '@/hooks/use-day-rollover'
import { usePublicationWatch } from '@/hooks/use-publication-watch'
import {
  canDrop,
  groupsFor,
  isoDate,
  isoTime,
  monthCells,
  monthLabel,
  nextSlot,
  queueMoments,
  rangeLabel,
  shiftDays,
  shiftMonths,
  waitingContents,
  weekDays
} from '@/lib/schedule'
import type { Content, InstagramAccount, Publication } from '@/types/narvia-types'

type SchedulePageProps = {
  contents: Content[]
  publications: Publication[]
  accounts: InstagramAccount[]
  lastDay: string
}

/** One JSON call tagged so Laravel's CSRF middleware accepts it; delegates to shared http helper. */
const apiRequest = async (method: string, url: string, body: unknown): Promise<void> => {
  await sendApiRequest(method, url, body, 'The publication could not be scheduled')
}

const dateKey = (iso: string): string => {
  const at = new Date(iso)

  return isoDate(at)
}

/**
 * The Schedule page.
 *
 * A drop places the draft at once, and its hour is edited in its own card; there is no dialog
 * between the two. The day panel carries the spacing, which rewrites every card's hour on that
 * date from the first. The list on screen is the page's own copy, so a change shows at once whether
 * or not it is sent.
 */
const Schedule = () => {
  const { t } = useLocale()
  const { openCreate } = useCreate()
  const { contents, publications: propPublications, accounts, lastDay } = usePage<SchedulePageProps>().props

  useDayRollover(lastDay)
  const [publications, setPublications] = useState<Publication[]>(propPublications)
  const [anchor, setAnchor] = useState(lastDay)
  const [selectedDate, setSelectedDate] = useState(lastDay)
  const [view, setView] = useState<'week' | 'month' | 'list'>('week')
  const [addingDate, setAddingDate] = useState<string | null>(null)
  const [inspectingDate, setInspectingDate] = useState<string | null>(null)
  const [selectedId, setSelectedId] = useState<number | null>(null)
  const [accountFilter, setAccountFilter] = useState<string>('all')
  const [hidePublished, setHidePublished] = useState(false)
  const [calendarState, setCalendarState] = useState<'ready' | 'loading' | 'error'>('ready')

  const grid = useMemo(() => buildPublicationGrid(contents, publications, accounts), [contents, publications, accounts])
  const selected = selectedId === null ? null : findPublicationRow(grid, String(selectedId))
  const selectedAccount =
    (selected?.publication &&
      accounts.find((entry) => entry.id === selected.publication?.account_id)) ||
    accounts.find((entry) => entry.id === selected?.content.targets?.[0]?.account_id) ||
    null

  // A reload after a write brings the server's own rows, with their real ids; the local rows it
  // replaces were stand-ins with negative ids that no later move or cancel could act on.
  useEffect(() => {
    setPublications(propPublications)
    setCalendarState('ready')
  }, [propPublications])

  useEffect(() => {
    const offStart = router.on('start', (event) => {
      if (event.detail.visit.url.pathname === '/simedia/schedule') {
        setCalendarState('loading')
      }
    })
    const offSuccess = router.on('success', () => setCalendarState('ready'))
    const offNetworkError = router.on('networkError', () => setCalendarState('error'))
    const offHttpException = router.on('httpException', () => setCalendarState('error'))

    return () => {
      offStart()
      offSuccess()
      offNetworkError()
      offHttpException()
    }
  }, [])

  const visiblePublications = useMemo(
    () =>
      publications.filter((publication) => {
        if (hidePublished && publication.state === 'PUBLISHED') {
          return false
        }

        if (accountFilter !== 'all' && String(publication.account_id) !== accountFilter) {
          return false
        }

        return true
      }),
    [publications, hidePublished, accountFilter]
  )

  const days = weekDays(anchor)
  const shownSelected = days.includes(selectedDate) ? selectedDate : days[0]

  const columns = useMemo(
    () => groupsFor(days, visiblePublications, contents),
    [days, visiblePublications, contents]
  )
  // The month grid and the list both read the whole month, so a post shows even when its week is
  // not the one on screen.
  const monthColumns = useMemo(
    () => groupsFor(monthCells(anchor), visiblePublications, contents),
    [anchor, visiblePublications, contents]
  )
  const inspectingItems = useMemo(() => {
    if (inspectingDate === null) {
      return []
    }

    return groupsFor([inspectingDate], visiblePublications, contents)[0]?.items ?? []
  }, [inspectingDate, visiblePublications, contents])
  const waiting = waitingContents(publications, contents)

  // The server rows, never the local stand-ins: a stand-in id does not exist server-side.
  usePublicationWatch(propPublications, ['contents', 'publications'])

  /** Content ids that cannot be added, with the reason, for the dialog to grey out. */
  const taken = useMemo(() => {
    const reasons = new Map<number, string>()

    for (const content of contents) {
      const verdict = canDrop(content, publications)

      if (!verdict.ok) {
        reasons.set(content.id, verdict.reason)
      }
    }

    return reasons
  }, [contents, publications])

  const title = view === 'week' ? rangeLabel(days) : monthLabel(anchor)

  const step = (direction: -1 | 1) => {
    const next =
      view === 'week' ? shiftDays(anchor, 7 * direction) : shiftMonths(anchor, direction)

    setAnchor(next)
    setSelectedDate(next)
  }

  const goToday = () => {
    setAnchor(lastDay)
    setSelectedDate(lastDay)
  }

  /** The hour a new queue starts at on `date`: after the last post already there, or 09:00. */
  const startOn = (date: string): string => {
    const last = publications
      .filter((publication) => publication.scheduled_at_utc !== null)
      .map((publication) => new Date(publication.scheduled_at_utc as string))
      .filter((at) => dateKey(at.toISOString()) === date)
      .sort((a, b) => a.getTime() - b.getTime())
      .pop()

    if (last) {
      const after = new Date(last.getTime() + 15 * 60_000)

      return isoTime(after.toISOString())
    }

    return date === lastDay ? nextSlot() : '09:00'
  }

  /** A local publication row, shaped like the server's, so the calendar cannot tell the two apart. */
  const localPublication = (
    content: Content,
    moment: { date: string; time: string },
    // A negative id cannot be written to the server, which waits for the reload's real row.
    id: number = -Date.now()
  ): Publication => ({
    id,
    content_id: content.id,
    account_id: content.targets?.[0]?.account_id ?? '',
    state: 'PENDING',
    scheduled_at_utc: new Date(`${moment.date}T${moment.time}`).toISOString(),
    mode: 'Auto Schedule',
    attempts_count: 1,
    latest_attempt: null,
    publication_url: null,
    external_post_id: null,
    created_at: new Date().toISOString(),
    updated_at: new Date().toISOString()
  })

  /**
   * A drop places one draft on that day at the day's first free hour.
   *
   * The add dialog is the normal way in; a drop is the shortcut for a single draft, and it lands at
   * 09:00 on a future day or the next quarter hour today.
   */
  const place = async (date: string, content: Content) => {
    if (date < lastDay) {
      toast.error('That day has passed. Pick today or later.')

      return
    }

    const verdict = canDrop(content, publications)

    if (!verdict.ok) {
      toast.error(verdict.reason)

      return
    }

    const start = startOn(date)
    const [moment] = queueMoments(date, 1, start, 0)
    const local = localPublication(content, moment)

    setPublications((current) => [...current, local])

    try {
      await apiRequest('POST', `/api/v1/contents/${content.id}/schedule`, {
        scheduled_at: new Date(`${moment.date}T${moment.time}`).toISOString()
      })
      router.reload({ only: ['contents', 'publications'] })
    } catch (caught) {
      setPublications((current) => current.filter((entry) => entry.id !== local.id))
      toast.error(caught instanceof Error ? caught.message : 'The draft could not be scheduled.')
    }
  }

  /** Add several drafts using the exact moments previewed in the dialog. */
  const placeMany = async (
    date: string,
    contentIds: number[],
    moments: { date: string; time: string }[]
  ) => {
    if (date < lastDay) {
      toast.error('That day has passed. Pick today or later.')

      return
    }

    const rows: Publication[] = []

    for (const [index, contentId] of contentIds.entries()) {
      const content = contents.find((candidate) => candidate.id === contentId)
      const moment = moments[index]

      if (!content || !moment) {
        continue
      }

      const verdict = canDrop(content, publications)

      if (!verdict.ok) {
        toast.error(verdict.reason)

        return
      }

      // One tick can produce several rows; the index keeps their stand-in ids distinct.
      rows.push(localPublication(content, moment, -(Date.now() + index)))
    }

    setPublications((current) => [...current, ...rows])

    try {
      for (const [index, contentId] of contentIds.entries()) {
        const moment = moments[index]

        if (!moment) {
          continue
        }

        await apiRequest('POST', `/api/v1/contents/${contentId}/schedule`, {
          scheduled_at: new Date(`${moment.date}T${moment.time}`).toISOString()
        })
      }
    } catch (caught) {
      // The rows shown were stand-ins; a refused queue takes them back, and the reload brings
      // whatever part of it the server did accept.
      setPublications((current) => current.filter((entry) => !rows.includes(entry)))
      toast.error(caught instanceof Error ? caught.message : 'A draft could not be scheduled.')

      router.reload({ only: ['contents', 'publications'] })

      return
    }

    router.reload({ only: ['contents', 'publications'] })
  }

  /** Move one placed publication to another hour or day. */
  const moveTime = async (publicationId: number, date: string, time: string) => {
    if (!/^\d{2}:\d{2}$/.test(time)) {
      return
    }

    const iso = new Date(`${date}T${time}`).toISOString()

    setPublications((current) =>
      current.map((entry) => (entry.id === publicationId ? { ...entry, scheduled_at_utc: iso } : entry))
    )

    if (publicationId < 0) {
      return
    }

    try {
      await apiRequest('PATCH', `/api/v1/publications/${publicationId}/schedule`, { scheduled_at: iso })
      router.reload({ only: ['contents', 'publications'] })
    } catch (caught) {
      toast.error(caught instanceof Error ? caught.message : 'The time could not be changed.')
      router.reload({ only: ['contents', 'publications'] })
    }
  }

  /** Drag-and-drop reschedule a pending publication to another day, keeping its hour. */
  const moveDate = async (publicationId: number, targetDate: string) => {
    if (targetDate < lastDay) {
      toast.error('That day has passed. Pick today or later.')

      return
    }

    const publication = publications.find((entry) => entry.id === publicationId)

    if (!publication || publication.state !== 'PENDING' || !publication.scheduled_at_utc) {
      return
    }

    if (dateKey(publication.scheduled_at_utc) === targetDate) {
      return
    }

    const time = isoTime(publication.scheduled_at_utc)

    await moveTime(publicationId, targetDate, time)
  }

  const cancel = async (publicationId: number) => {
    const removed = publications.find((entry) => entry.id === publicationId)

    if (!removed || removed.state !== 'PENDING') {
      toast.error('Only a pending publication can be cancelled.')
      return
    }

    setPublications((current) => current.filter((entry) => entry.id !== publicationId))

    if (publicationId < 0) {
      return
    }

    try {
      await apiRequest('POST', `/api/v1/publications/${publicationId}/cancel`, {})
      router.reload({ only: ['contents', 'publications'] })
    } catch (caught) {
      setPublications((current) =>
        current.some((entry) => entry.id === publicationId) ? current : [...current, removed]
      )
      toast.error(caught instanceof Error ? caught.message : 'The publication could not be cancelled.')
      router.reload({ only: ['contents', 'publications'] })
    }
  }

  const nothingYet = contents.length === 0 && publications.length === 0
  const hasWaitingDrafts = waiting.length > 0

  return (
    <AppLayout>
      <div className='flex flex-col gap-6'>
        <SimediaPageHeader
          title={t('Schedule')}
          description={t('Add drafts to a day, then set the hour they go out.')}
          actions={
            <Button
              type='button'
              size='sm'
              disabled={!hasWaitingDrafts}
              title={!hasWaitingDrafts ? t('Save a draft first before scheduling.') : undefined}
              className='h-11 lg:h-8'
              onClick={() => setAddingDate(shownSelected)}
            >
              {t('Add drafts')}
            </Button>
          }
        />

        {nothingYet ? (
          <div className='border-border rounded-lg border border-dashed'>
            <SimediaEmptyState
              icon={<CalendarDotsIcon aria-hidden='true' className='size-5' />}
              title={t('Nothing to schedule yet')}
              description={t('Save a draft on the Create page and it waits here.')}
              action={
                <Button type='button' className='h-11 lg:h-9' onClick={() => openCreate()}>
                  {t('Create draft')}
                </Button>
              }
            />
          </div>
        ) : (
          <div className='min-w-0'>
            <ScheduleCalendar
              view={view}
              accounts={accounts}
              accountFilter={accountFilter}
              onAccountFilterChange={setAccountFilter}
              hidePublished={hidePublished}
              onHidePublishedChange={setHidePublished}
              onViewChange={setView}
              columns={columns}
              month={anchor}
              monthColumns={monthColumns}
              title={title}
              today={lastDay}
              selectedDate={shownSelected}
              state={calendarState}
              onPrevious={() => step(-1)}
              onNext={() => step(1)}
              onToday={goToday}
              onSelectDate={setSelectedDate}
              onDrop={(date, contentId) => {
                const content = contents.find((candidate) => candidate.id === contentId)

                if (content) {
                  void place(date, content)
                }
              }}
              onMovePublication={(publicationId, date) => void moveDate(publicationId, date)}
              onOpenDay={(date) => setAddingDate(date)}
              onInspectDay={(date) => setInspectingDate(date)}
              onOpenItem={setSelectedId}
              onCancel={(publicationId) => void cancel(publicationId)}
              onTimeChange={(publicationId, time) => {
                const publication = publications.find((candidate) => candidate.id === publicationId)

                if (publication?.scheduled_at_utc) {
                  void moveTime(publicationId, dateKey(publication.scheduled_at_utc), time)
                }
              }}
            />

            <ScheduleDaySheet
              open={inspectingDate !== null}
              date={inspectingDate ?? shownSelected}
              items={inspectingItems}
              accounts={accounts}
              today={lastDay}
              onOpenChange={(open) => {
                if (!open) {
                  setInspectingDate(null)
                }
              }}
              onAddDrafts={(date) => setAddingDate(date)}
              onOpenItem={setSelectedId}
              onCancel={(publicationId) => void cancel(publicationId)}
              onTimeChange={(publicationId, time) => {
                const publication = publications.find((candidate) => candidate.id === publicationId)

                if (publication?.scheduled_at_utc) {
                  void moveTime(publicationId, dateKey(publication.scheduled_at_utc), time)
                }
              }}
            />

            <ContentDetailDialog
              content={selected?.content ?? null}
              publication={selected?.publication ?? null}
              account={selectedAccount}
              onOpenChange={(open) => {
                if (!open) {
                  setSelectedId(null)
                }
              }}
            />
          </div>
        )}

        <ScheduleAddDialog
          open={addingDate !== null}
          date={addingDate ?? shownSelected}
          today={lastDay}
          contents={waiting}
          accounts={accounts}
          taken={taken}
          defaultStart={startOn(addingDate ?? shownSelected)}
          onOpenChange={(open) => {
            if (!open) {
              setAddingDate(null)
            }
          }}
          onSubmit={(targetDate, contentIds, moments) => {
            void placeMany(targetDate, contentIds, moments)
          }}
        />
      </div>
    </AppLayout>
  )
}

export default Schedule
