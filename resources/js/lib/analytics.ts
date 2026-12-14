/**
 * Rules for the Analytics module: window slicing, totals, and the shapes the chart and the tiles
 * read. Nothing here touches React, so every rule can be read and tested on its own.
 *
 * The window is counted in days rather than named periods: the page's filter row offers the same
 * ranges as Content, and both pages then mean the same thing by "last 7 days".
 */

import type { MetricPoint } from '@/types/narvia-types'

export type DatedMetricEntry = {
  date: string
  views: number
  likes: number
  comments: number
}

/** The last N days of a series; the sample rows are stored oldest first. */
export const seriesForDays = (points: MetricPoint[], days: number): MetricPoint[] =>
  points.slice(-days)

const shiftIsoDay = (iso: string, deltaDays: number): string => {
  const date = new Date(`${iso}T00:00:00Z`)
  date.setUTCDate(date.getUTCDate() + deltaDays)

  return date.toISOString().slice(0, 10)
}

/**
 * Under "All time", include post performance that predates the 90-day server series so accounts
 * whose synced or published posts are older than 90 days still plot their real trend instead of
 * showing an empty chart next to populated KPI cards.
 */
export const allTimeSeries = (
  recentSeries: MetricPoint[],
  datedPosts: DatedMetricEntry[]
): { points: MetricPoint[]; isAllTime: boolean } => {
  const recentStart = recentSeries[0]?.date ?? ''
  const hasOlderMetrics = datedPosts.some(
    (entry) =>
      (recentStart === '' || entry.date < recentStart) &&
      (entry.views > 0 || entry.likes > 0 || entry.comments > 0)
  )
  const recentPeaked = recentSeries.some((point) => point.views > 0 || point.likes > 0 || point.comments > 0)
  const hasAnyPostMetrics = datedPosts.some((entry) => entry.views > 0 || entry.likes > 0 || entry.comments > 0)

  if (!hasOlderMetrics && (recentPeaked || !hasAnyPostMetrics)) {
    return { points: recentSeries, isAllTime: false }
  }

  const byDate = new Map<string, MetricPoint>()

  const add = (date: string, views: number, likes: number, comments: number) => {
    const current = byDate.get(date) ?? { date, views: 0, likes: 0, comments: 0 }
    byDate.set(date, {
      date,
      views: current.views + views,
      likes: current.likes + likes,
      comments: current.comments + comments
    })
  }

  for (const entry of datedPosts) {
    if (recentStart !== '' && entry.date >= recentStart) {
      continue
    }

    if (entry.views > 0 || entry.likes > 0 || entry.comments > 0) {
      add(entry.date, entry.views, entry.likes, entry.comments)
    }
  }

  if (recentStart !== '') {
    for (const point of recentSeries) {
      if (point.views > 0 || point.likes > 0 || point.comments > 0) {
        add(point.date, point.views, point.likes, point.comments)
      }
    }
  } else {
    for (const entry of datedPosts) {
      if (entry.views > 0 || entry.likes > 0 || entry.comments > 0) {
        add(entry.date, entry.views, entry.likes, entry.comments)
      }
    }
  }

  const points = [...byDate.values()].sort((a, b) => a.date.localeCompare(b.date))

  if (points.length === 1) {
    points.unshift({ date: shiftIsoDay(points[0].date, -1), views: 0, likes: 0, comments: 0 })
  }

  return { points, isAllTime: points.length > 0 }
}

export const analyticsSummary = (
  rows: { likes: number; comments: number; views: number }[]
): { likes: number; comments: number; views: number; posts: number } => ({
  likes: rows.reduce((total, row) => total + row.likes, 0),
  comments: rows.reduce((total, row) => total + row.comments, 0),
  views: rows.reduce((total, row) => total + row.views, 0),
  posts: rows.length
})

const currentLocale = (): string =>
  typeof window !== 'undefined' && window.localStorage.getItem('simedia.locale') === 'id' ? 'id-ID' : 'en-US'

const formatEnglish = (value: number): string => new Intl.NumberFormat('en-US').format(value)

export const formatCount = (value: number): string =>
  currentLocale() === 'id-ID' ? new Intl.NumberFormat('id-ID').format(value) : formatEnglish(value)

/**
 * `yyyy-mm-dd` parsed at local midnight: a bare `new Date('2026-11-01')` is UTC, so west of
 * Greenwich it would render the previous day on the axis.
 */
const asLocalDate = (iso: string): Date => new Date(`${iso}T00:00:00`)

const dayFormat = (includeYear = false): Intl.DateTimeFormat =>
  new Intl.DateTimeFormat(currentLocale() === 'id-ID' ? 'id-ID' : 'en-GB', {
    month: 'short',
    day: 'numeric',
    ...(includeYear ? { year: '2-digit' } : {})
  })

const fullDayFormat = (includeYear = false): Intl.DateTimeFormat =>
  new Intl.DateTimeFormat(currentLocale() === 'id-ID' ? 'id-ID' : 'en-GB', {
    month: 'short',
    day: 'numeric',
    ...(includeYear ? { year: 'numeric' } : {})
  })

export const axisDate = (iso: string): string => dayFormat(false).format(asLocalDate(iso))

export const axisDateWithYear = (iso: string): string => dayFormat(true).format(asLocalDate(iso))

export const tooltipDate = (iso: string): string => fullDayFormat(false).format(asLocalDate(iso))

export const tooltipDateWithYear = (iso: string): string => fullDayFormat(true).format(asLocalDate(iso))
