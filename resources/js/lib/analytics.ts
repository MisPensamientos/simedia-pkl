/**
 * Rules for the Analytics module: period slicing, totals, and the shapes the chart and the tiles
 * read. Nothing here touches React, so every rule can be read and tested on its own.
 */

import type { AnalyticsPeriod, MetricPoint } from '@/types/narvia-types'

export const PERIODS: { value: AnalyticsPeriod; label: string }[] = [
  { value: '3m', label: 'Last 3 months' },
  { value: '30d', label: 'Last 30 days' },
  { value: '7d', label: 'Last 7 days' }
]

export const periodDays = (period: AnalyticsPeriod): number =>
  period === '7d' ? 7 : period === '30d' ? 30 : 90

/** The last N days of a series; the sample rows are stored oldest first. */
export const seriesForPeriod = (points: MetricPoint[], period: AnalyticsPeriod): MetricPoint[] =>
  points.slice(-periodDays(period))

export const analyticsSummary = (
  rows: { likes: number; comments: number; views: number }[]
): { likes: number; comments: number; views: number; posts: number } => ({
  likes: rows.reduce((total, row) => total + row.likes, 0),
  comments: rows.reduce((total, row) => total + row.comments, 0),
  views: rows.reduce((total, row) => total + row.views, 0),
  posts: rows.length
})

/**
 * The same four totals, restricted to the days the period covers.
 *
 * The page's KPI row, both charts, and the grid all read one period, so a total can never describe
 * a different set of posts from the cards underneath it.
 */
export const summaryForPeriod = (
  rows: { likes: number; comments: number; views: number; date: string }[],
  dates: string[]
): { likes: number; comments: number; views: number; posts: number } => {
  const inRange = new Set(dates)

  return analyticsSummary(rows.filter((row) => inRange.has(row.date)))
}

export const formatCount = (value: number): string => new Intl.NumberFormat('en-US').format(value)

/**
 * `yyyy-mm-dd` parsed at local midnight: a bare `new Date('2026-11-01')` is UTC, so west of
 * Greenwich it would render the previous day on the axis.
 */
const asLocalDate = (iso: string): Date => new Date(`${iso}T00:00:00`)

const dayFormat = new Intl.DateTimeFormat('en-GB', { month: 'short', day: 'numeric' })

export const axisDate = (iso: string): string => dayFormat.format(asLocalDate(iso))

export const tooltipDate = (iso: string): string => dayFormat.format(asLocalDate(iso))
