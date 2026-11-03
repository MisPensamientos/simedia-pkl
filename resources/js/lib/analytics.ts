/**
 * Rules for the Analytics module: window slicing, totals, and the shapes the chart and the tiles
 * read. Nothing here touches React, so every rule can be read and tested on its own.
 *
 * The window is counted in days rather than named periods: the page's filter row offers the same
 * ranges as Content, and both pages then mean the same thing by "last 7 days".
 */

import type { MetricPoint } from '@/types/narvia-types'

/** The last N days of a series; the sample rows are stored oldest first. */
export const seriesForDays = (points: MetricPoint[], days: number): MetricPoint[] =>
  points.slice(-days)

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
