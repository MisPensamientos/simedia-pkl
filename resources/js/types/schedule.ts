import type { Content, Publication } from '@/types/narvia-types'

/** One card in a day column: a placed publication, or a draft still waiting. */
export type ScheduleItem =
  | { kind: 'draft'; content: Content }
  | { kind: 'publication'; content: Content; publication: Publication }

export type DayColumn = { date: string; items: ScheduleItem[] }
