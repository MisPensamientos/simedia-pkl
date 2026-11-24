/**
 * Rules for the Dashboard: what counts as "needs attention", the fourteen-day activity window, and
 * the totals the KPI row prints. Nothing here touches React, so every rule can be read and tested
 * on its own.
 *
 * Every number comes from the grid the Content page already builds, so the two pages can never
 * disagree about what is published.
 */

import { publishedAt } from '@/lib/content-grid'
import type { PublishedRow, PublicationGrid } from '@/lib/content-grid'

export const ACTIVITY_DAYS = 14

/** The recent list is capped: the Dashboard must finish in one screen. */
const RECENT_LIMIT = 5

/** `yyyy-mm-dd` for an instant, read in WITA (UTC+8). */
export const witaDate = (iso: string): string => {
  const shifted = new Date(new Date(iso).getTime() + 8 * 60 * 60 * 1000)

  return `${shifted.getUTCFullYear()}-${String(shifted.getUTCMonth() + 1).padStart(2, '0')}-${String(shifted.getUTCDate()).padStart(2, '0')}`
}

/** `days` dates ending at `lastDay`, oldest first. */
export const activityWindow = (lastDay: string, days: number = ACTIVITY_DAYS): string[] =>
  Array.from({ length: days }, (_, index) => {
    const date = new Date(`${lastDay}T00:00:00`)

    date.setDate(date.getDate() - (days - 1 - index))

    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`
  })

export type DashboardKpis = {
  connected: number
  total: number
  published: number
  inProcess: number
  needsAttention: number
}

export type DashboardSnapshot = {
  kpis: DashboardKpis
  breakdown: { draft: number; published: number; total: number }
  activity: { date: string; published: number; failed: number }[]
  recent: PublishedRow[]
}

/**
 * One snapshot the whole page renders from.
 *
 * `needsAttention` reads the representative publication only. A failure that a later publish
 * recovered is not a problem, so a historical `latest_attempt` never decides it.
 */
export const dashboardSnapshot = (
  grid: PublicationGrid,
  accounts: { total: number; connected: number },
  lastDay: string
): DashboardSnapshot => {
  const window = activityWindow(lastDay)
  const byDate = new Map(window.map((date) => [date, { date, published: 0, failed: 0 }]))

  for (const row of grid.published) {
    const at = publishedAt(row.publication)

    if (!at) {
      continue
    }

    const bucket = byDate.get(witaDate(at))

    if (!bucket) {
      continue
    }

    if (row.publication.state === 'PUBLISHED') {
      bucket.published += 1
    } else if (row.publication.state === 'FAILED') {
      bucket.failed += 1
    }
  }

  const publishedCount = grid.published.filter((row) => row.publication.state === 'PUBLISHED').length

  return {
    kpis: {
      connected: accounts.connected,
      total: accounts.total,
      published: publishedCount,
      inProcess: grid.published.filter((row) =>
        ['PENDING', 'SUBMITTING', 'UNKNOWN'].includes(row.publication.state)
      ).length,
      needsAttention: grid.published.filter((row) => row.publication.state === 'FAILED').length
    },
    breakdown: {
      draft: grid.drafts.length + (grid.published.length - publishedCount),
      published: publishedCount,
      total: grid.drafts.length + grid.published.length
    },
    activity: window.map((date) => byDate.get(date) ?? { date, published: 0, failed: 0 }),
    recent: grid.published.slice(0, RECENT_LIMIT)
  }
}
