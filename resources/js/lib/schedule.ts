import type { Content, Publication } from '@/types/narvia-types'
import type { DayColumn, ScheduleItem } from '@/types/schedule'

const pad = (value: number): string => String(value).padStart(2, '0')

const isoDate = (date: Date): string =>
  `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`

/** Seven `yyyy-mm-dd` dates, Monday first, in the operator's own time zone. */
export const weekDays = (anchor: string): string[] => {
  const start = new Date(`${anchor}T00:00:00`)
  // getDay() is 0 for Sunday; the week starts on Monday, so Sunday backs up six days, not zero.
  const back = (start.getDay() + 6) % 7

  start.setDate(start.getDate() - back)

  return Array.from({ length: 7 }, (_, index) => {
    const day = new Date(start)
    day.setDate(start.getDate() + index)

    return isoDate(day)
  })
}

const placedDate = (publication: Publication): string | null => {
  if (publication.scheduled_at_utc === null) {
    return null
  }

  // The Date getters already read local time, so the operator's day comes out without arithmetic.
  return isoDate(new Date(publication.scheduled_at_utc))
}

const LIVE_STATES = ['PENDING', 'SUBMITTING', 'PUBLISHED', 'UNKNOWN'] as const

/** A draft that already has a live publication cannot be scheduled a second time. */
export const canDrop = (
  content: Content,
  publications: Publication[]
): { ok: true } | { ok: false; reason: string } => {
  const existing = publications.find((publication) => publication.content_id === content.id)

  if (existing && (LIVE_STATES as readonly string[]).includes(existing.state)) {
    return { ok: false, reason: `Already ${existing.state.toLowerCase()} for this account.` }
  }

  if (content.targets === undefined || content.targets.length === 0) {
    return { ok: false, reason: 'Choose a target account first.' }
  }

  return { ok: true }
}

/**
 * The seven columns.
 *
 * A placed publication wins the slot it sits in; its content leaves the drawer, so a content is
 * never drawn twice in the same week.
 */
export const groupsFor = (
  days: string[],
  publications: Publication[],
  contents: Content[]
): DayColumn[] => {
  const byContent = new Map(contents.map((content) => [content.id, content]))
  const columns = days.map((date) => ({ date, items: [] as ScheduleItem[] }))

  for (const publication of publications) {
    const date = placedDate(publication)
    const content = byContent.get(publication.content_id)
    const column = columns.find((candidate) => candidate.date === date)

    if (date !== null && content && column) {
      column.items.push({ kind: 'publication', content, publication })
    }
  }

  return columns
}

/** The drafts the drawer offers: every content not already sitting on a day this week. */
export const drawerContents = (columns: DayColumn[], contents: Content[]): Content[] => {
  const placed = new Set(columns.flatMap((column) => column.items.map((item) => item.content.id)))

  return contents.filter((content) => content.status === 'Draft' && !placed.has(content.id))
}

/**
 * The absolute moment of each item in a queue.
 *
 * `minutes` apart from `time` on `date`, carrying the day forward when the queue runs past
 * midnight: a 23:50 queue spaced 30 minutes puts its second item on the next date, not at 00:20 of
 * the same one, which would be in the past.
 */
export const queueMoments = (
  date: string,
  count: number,
  time: string,
  minutes: number
): { date: string; time: string }[] => {
  if (date === '' || !/^\d{2}:\d{2}$/.test(time)) {
    return []
  }

  const start = new Date(`${date}T${time}:00`)

  return Array.from({ length: count }, (_, index) => {
    const moment = new Date(start.getTime() + index * minutes * 60_000)

    return { date: isoDate(moment), time: `${pad(moment.getHours())}:${pad(moment.getMinutes())}` }
  })
}

/** `HH:mm` for each item in a queue, `minutes` apart, starting at `time`. */
export const queueSpacing = (count: number, time: string, minutes: number): string[] =>
  queueMoments('2000-01-01', count, time, minutes).map((moment) => moment.time)
