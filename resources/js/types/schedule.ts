import type { Content, Publication } from '@/types/narvia-types'

/** One card in a day column: a placed publication, or a draft still waiting. */
export type ScheduleItem =
  | { kind: 'draft'; content: Content }
  | { kind: 'publication'; content: Content; publication: Publication }

export type DayColumn = { date: string; items: ScheduleItem[] }

/** What the operator chose in the time dialog before anything is sent. */
export type ScheduleDraft = {
  contentIds: number[]
  date: string
  time: string

  /** Minutes between consecutive posts in the same queue; 0 means all at the same time. */
  spacingMinutes: number
}
