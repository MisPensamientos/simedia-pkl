import type { Content, Publication } from '@/types/narvia-types'
import type { DayColumn, ScheduleItem } from '@/types/schedule'

const pad = (value: number): string => String(value).padStart(2, '0')

/** `yyyy-mm-dd` in the operator's own time zone. */
export const isoDate = (date: Date): string =>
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

/** `days` after `date`, for stepping the week slider. */
export const shiftDays = (date: string, days: number): string => {
  const shifted = new Date(`${date}T00:00:00`)
  shifted.setDate(shifted.getDate() + days)

  return isoDate(shifted)
}

const locale = (): string =>
  typeof window !== 'undefined' && window.localStorage.getItem('simedia.locale') === 'id' ? 'id-ID' : 'en-GB'

const format = (date: Date, options: Intl.DateTimeFormatOptions): string =>
  date.toLocaleDateString(locale(), options)

/** `2 – 8 Nov 2026`, or `30 Nov – 6 Dec 2026` when the week crosses a month. */
export const rangeLabel = (days: string[]): string => {
  if (days.length === 0) {
    return ''
  }

  const start = new Date(`${days[0]}T00:00:00`)
  const end = new Date(`${days[days.length - 1]}T00:00:00`)
  const sameMonth = start.getMonth() === end.getMonth() && start.getFullYear() === end.getFullYear()
  const first = sameMonth ? String(start.getDate()) : format(start, { day: 'numeric', month: 'short' })

  return `${first} – ${format(end, { day: 'numeric', month: 'short', year: 'numeric' })}`
}

/** `November 2026` — the only thing the calendar names above the week; no day range. */
export const monthLabel = (date: string): string => {
  const day = new Date(`${date}T00:00:00`)

  return format(day, { month: 'long', year: 'numeric' })
}

/** The first of `month` in `year`, as `yyyy-mm-dd`. */
export const startOfMonth = (year: number, month: number): string =>
  `${year}-${pad(month + 1)}-01`

/** `Friday, 6 November` — the day a card names, since no picker sets the day inside a form. */
export const dayLabel = (date: string): string => {
  const day = new Date(`${date}T00:00:00`)

  return `${format(day, { weekday: 'long' })}, ${format(day, { day: 'numeric', month: 'long' })}`
}

/**
 * The next quarter hour, `HH:mm`, for a dialog opened on a day that is already today.
 *
 * A fixed 09:00 would open in the past every afternoon and mark every row invalid before the
 * operator has touched it.
 */
export const nextSlot = (now: Date = new Date()): string => {
  const slot = new Date(now.getTime() + 15 * 60_000)
  slot.setMinutes(Math.ceil(slot.getMinutes() / 15) * 15, 0, 0)

  return `${pad(slot.getHours())}:${pad(slot.getMinutes())}`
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

  for (const column of columns) {
    column.items.sort((left, right) => {
      const a = left.kind === 'publication' && left.publication.scheduled_at_utc ? new Date(left.publication.scheduled_at_utc).getTime() : 0
      const b = right.kind === 'publication' && right.publication.scheduled_at_utc ? new Date(right.publication.scheduled_at_utc).getTime() : 0

      return a - b
    })
  }

  return columns
}

/**
 * The drafts the add dialog offers: every draft with no live publication anywhere.
 *
 * A draft placed on another week was placed, and must not be offered again.
 */
export const waitingContents = (publications: Publication[], contents: Content[]): Content[] => {
  const placed = new Set(
    publications
      .filter((publication) => (LIVE_STATES as readonly string[]).includes(publication.state))
      .map((publication) => publication.content_id)
  )

  return contents.filter((content) => content.status === 'Draft' && !placed.has(content.id))
}

/** Six cells per row, Monday first, covering the month `date` falls in. */
export const monthCells = (date: string): string[] => {
  const first = new Date(`${date.slice(0, 7)}-01T00:00:00`)
  const lead = (first.getDay() + 6) % 7
  const start = new Date(first)
  start.setDate(first.getDate() - lead)

  return Array.from({ length: 42 }, (_, index) => {
    const day = new Date(start)
    day.setDate(start.getDate() + index)

    return isoDate(day)
  })
}

/** The first day of the month `weeks` months before or after `date`. */
export const shiftMonths = (date: string, months: number): string => {
  const moved = new Date(`${date.slice(0, 7)}-01T00:00:00`)
  moved.setMonth(moved.getMonth() + months)

  return isoDate(moved)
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

/** `HH:mm` in local time for an absolute ISO moment. */
export const isoTime = (iso: string): string => {
  const at = new Date(iso)

  return `${pad(at.getHours())}:${pad(at.getMinutes())}`
}

/**
 * The moment a dropped draft takes on a day.
 *
 * A day that already holds a post puts the new one `minutes` after the last, carrying the day over
 * midnight; an empty day starts at 09:00, or at the next quarter hour when it is today and 09:00
 * has already gone.
 */
export const dropMoment = (
  date: string,
  last: { date: string; time: string } | null,
  minutes: number,
  today: string,
  now: Date = new Date()
): { date: string; time: string } => {
  if (last !== null) {
    return queueMoments(last.date, 2, last.time, minutes)[1] ?? { date, time: nextSlot(now) }
  }

  return { date, time: date === today ? nextSlot(now) : '09:00' }
}

/**
 * Spread `count` items across consecutive days, placing `perDay` items on each day starting at
 * `time` and spaced `minutes` apart.
 */
export const spreadMoments = (
  date: string,
  count: number,
  time: string,
  perDay: number,
  minutes: number
): { date: string; time: string }[] => {
  if (date === '' || !/^\d{2}:\d{2}$/.test(time) || count <= 0) {
    return []
  }

  const daily = Math.max(1, Math.floor(perDay))

  return Array.from({ length: count }, (_, index) => {
    const dayOffset = Math.floor(index / daily)
    const slotInDay = index % daily
    const dayDate = shiftDays(date, dayOffset)
    const base = new Date(`${dayDate}T${time}:00`)
    const moment = new Date(base.getTime() + slotInDay * minutes * 60_000)

    return { date: isoDate(moment), time: `${pad(moment.getHours())}:${pad(moment.getMinutes())}` }
  })
}

/** Compact date label like `Thu 19` for multi-day schedule previews. */
export const shortDayLabel = (date: string): string => {
  const day = new Date(`${date}T00:00:00`)

  return format(day, { weekday: 'short', day: 'numeric' })
}

