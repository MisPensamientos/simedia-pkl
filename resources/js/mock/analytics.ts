/**
 * Sample analytics rows for the Analytics module.
 *
 * Every number is fictional and no network is involved. The series is deterministic — a seeded
 * wave, not `Math.random()` — so the chart, the screenshots, and the tests look the same on every
 * render. The last day is fixed for the same reason: a moving "today" would drift overnight.
 *
 * shortcut: metrics come from one Instagram insight call in the real API; this file stands in
 * until that endpoint exists. The tool availability itself is unproven, see docs/todo.md.
 */

import { buildPublicationGrid } from '@/lib/content-grid'
import { MOCK_ACCOUNTS } from '@/mock/wizard'
import { MOCK_CONTENTS, MOCK_PUBLICATIONS } from '@/mock/content'
import type { MetricPoint, PostMetric } from '@/types/narvia-types'

export const SAMPLE_LAST_DAY = '2026-11-01'
export const SAMPLE_DAYS = 90

/** `yyyy-mm-dd` for the day `offset` days before the fixed last day, in local time. */
const dayAt = (offset: number): string => {
  const date = new Date(`${SAMPLE_LAST_DAY}T00:00:00`)

  date.setDate(date.getDate() - offset)

  return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`
}

/** One deterministic wave: two sine terms so the line never repeats a simple sawtooth. */
const wave = (seed: number, index: number, floor: number, span: number): number =>
  Math.round(
    floor +
      span *
        (0.5 + 0.5 * Math.sin((index + seed) / 3.1)) *
        (0.6 + 0.4 * Math.sin((index + seed) / 1.7))
  )

/** Views dwarf engagement: a post is seen by many more people than touch it. */
const series = (seed: number, likeFloor: number, likeSpan: number): MetricPoint[] =>
  Array.from({ length: SAMPLE_DAYS }, (_, index) => ({
    date: dayAt(SAMPLE_DAYS - 1 - index),
    likes: wave(seed, index, likeFloor, likeSpan),
    comments: wave(seed + 11, index, Math.round(likeFloor / 8), Math.round(likeSpan / 7)),
    views: wave(seed + 23, index, Math.round(likeFloor * 18), Math.round(likeSpan * 22))
  }))

const perAccount: Record<string, MetricPoint[]> = {
  'account-sample-1': series(0, 60, 180),
  'account-sample-2': series(3, 40, 130),
  'account-sample-3': series(7, 25, 90),
  'account-sample-4': series(13, 15, 60)
}

/** Four connected Instagram accounts, summed day by day. */
const totals: MetricPoint[] = Array.from({ length: SAMPLE_DAYS }, (_, index) => ({
  date: dayAt(SAMPLE_DAYS - 1 - index),
  likes: MOCK_ACCOUNTS.reduce((sum, account) => sum + (perAccount[account.id]?.[index]?.likes ?? 0), 0),
  comments: MOCK_ACCOUNTS.reduce((sum, account) => sum + (perAccount[account.id]?.[index]?.comments ?? 0), 0),
  views: MOCK_ACCOUNTS.reduce((sum, account) => sum + (perAccount[account.id]?.[index]?.views ?? 0), 0)
}))

export const MOCK_SERIES_BY_ACCOUNT: Record<string, MetricPoint[]> = {
  'all': totals,
  ...perAccount
}

export const seriesForAccount = (accountId: string): MetricPoint[] =>
  MOCK_SERIES_BY_ACCOUNT[accountId] ?? MOCK_SERIES_BY_ACCOUNT.all

/**
 * One metrics row per published content, taken from the same grid the Content page builds, so a
 * new sample publication can never silently miss its metrics.
 */
export const MOCK_METRICS: PostMetric[] = buildPublicationGrid(
  MOCK_CONTENTS,
  MOCK_PUBLICATIONS,
  MOCK_ACCOUNTS
).published.map((row, index) => ({
  content_id: row.content.id,
  likes: wave(row.content.id * 7 + index, index, 80, 900),
  comments: wave(row.content.id * 5 + index, index, 4, 60),
  views: wave(row.content.id * 13 + index, index, 1800, 14000)
}))
