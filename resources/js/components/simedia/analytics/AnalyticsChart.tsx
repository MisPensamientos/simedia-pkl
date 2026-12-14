import {
  Area,
  AreaChart,
  CartesianGrid,
  ResponsiveContainer,
  Tooltip,
  XAxis,
  YAxis
} from 'recharts'
import type { TooltipContentProps } from 'recharts'

import { useLocale } from '@/components/LocaleProvider'
import { Card, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Skeleton } from '@/components/ui/skeleton'
import { SimediaEmptyState } from '@/components/simedia/SimediaUi'
import { axisDate, axisDateWithYear, formatCount, tooltipDate, tooltipDateWithYear } from '@/lib/analytics'
import type { MetricPoint } from '@/types/narvia-types'

const seriesLabel = (value: string): string =>
  value === 'views' ? 'Views' : value === 'likes' ? 'Likes' : 'Comments'

// Monochrome by design: three ink levels, not a rainbow. Views are the darkest (light) or
// brightest (dark), likes sit in the middle, comments recede.
const seriesColor = (value: string): string =>
  value === 'views'
    ? 'var(--chart-views)'
    : value === 'likes'
      ? 'var(--chart-likes)'
      : 'var(--chart-comments)'

/**
 * Tooltip that lists every series, including a zero. The two scales are different, so the value is
 * the number itself; the left/right axis is the reader's cue for which scale it came from.
 *
 * `TooltipContentProps` marks its payload props required because recharts injects them at render
 * time; the element is created without them, so the props are read as partial here.
 */
const ChartTooltip = ({
  active,
  payload,
  label,
  includeYear = false
}: Partial<TooltipContentProps<number, string>> & { includeYear?: boolean }) => {
  const { tText } = useLocale()
  if (!active || !payload?.length || typeof label !== 'string') {
    return null
  }

  return (
    <div className='bg-popover text-popover-foreground border-border min-w-[20rem] rounded-lg border p-2 text-xs shadow-md'>
      <p className='mb-1 font-medium'>{includeYear ? tooltipDateWithYear(label) : tooltipDate(label)}</p>

      <ul className='flex flex-col gap-0.5'>
        {payload.map((entry) => (
          <li key={String(entry.dataKey)} className='flex items-center justify-between gap-3'>
            <span className='flex items-center gap-1.5'>
              <span
                aria-hidden='true'
                className='size-2 rounded-full'
                style={{ backgroundColor: seriesColor(String(entry.dataKey)) }}
              />
              {tText(seriesLabel(String(entry.dataKey)))}
            </span>
            <span className='tabular-nums'>{formatCount(Number(entry.value))}</span>
          </li>
        ))}
      </ul>
    </div>
  )
}

/**
 * Views, likes, and comments over the chosen window, in one chart.
 *
 * Views are an order of magnitude larger than engagement, so they keep their own left axis while
 * likes and comments share the right axis. One card means one window and one tooltip; a third
 * colour is unnecessary because the axes and the tooltip already name each series.
 *
 * No period control here: the page's filter row owns the window, and a second control inside a
 * card would let the numbers disagree about which range they plot.
 */
export const AnalyticsChart = ({
  points,
  rangeLabel,
  loading = false
}: {
  points: MetricPoint[]
  /** The window both charts and the KPI row are showing, e.g. `the last 30 days`. */
  rangeLabel: string
  loading?: boolean
}) => {
  const { t, tText } = useLocale()
  // Recharts draws an empty axis for an empty window; a sentence is the honest thing to show.
  const peaked = points.some((point) => point.views > 0 || point.likes > 0 || point.comments > 0)
  const spansMultipleYears =
    points.length > 1 && points[0].date.slice(0, 4) !== points[points.length - 1].date.slice(0, 4)

  return (
    <Card className='gap-4'>
      <CardHeader>
        <CardTitle>{t('Views, likes and comments')}</CardTitle>
        <CardDescription>{t('Views on the left, engagement on the right — total for {range}', { range: tText(rangeLabel) })}</CardDescription>
      </CardHeader>

      <div className='h-64 w-full px-2 md:h-72'>
        {loading ? (
          <Skeleton className='h-full w-full' />
        ) : !peaked ? (
          <SimediaEmptyState
            title={t('No metrics in this period')}
            description={t('No post in this window has views, likes, or comments yet. Try a longer period.')}
          />
        ) : (
          <ResponsiveContainer
            width='100%'
            height='100%'
            initialDimension={{ width: 320, height: 160 }}
          >
            <AreaChart accessibilityLayer={false} data={points} margin={{ top: 8, right: 8, bottom: 0, left: 0 }}>
              <defs>
                <linearGradient id='analytics-views' x1='0' y1='0' x2='0' y2='1'>
                  <stop offset='0%' stopColor='var(--chart-views)' stopOpacity={0.34} />
                  <stop offset='100%' stopColor='var(--chart-views)' stopOpacity={0} />
                </linearGradient>
                <linearGradient id='analytics-likes' x1='0' y1='0' x2='0' y2='1'>
                  <stop offset='0%' stopColor='var(--chart-likes)' stopOpacity={0.22} />
                  <stop offset='100%' stopColor='var(--chart-likes)' stopOpacity={0} />
                </linearGradient>
                <linearGradient id='analytics-comments' x1='0' y1='0' x2='0' y2='1'>
                  <stop offset='0%' stopColor='var(--chart-comments)' stopOpacity={0.12} />
                  <stop offset='100%' stopColor='var(--chart-comments)' stopOpacity={0} />
                </linearGradient>
              </defs>

              <CartesianGrid stroke='var(--color-border)' strokeDasharray='3 3' vertical={false} />

              <XAxis
                dataKey='date'
                tickFormatter={spansMultipleYears ? axisDateWithYear : axisDate}
                tickLine={false}
                axisLine={false}
                minTickGap={24}
                tick={{ fill: 'var(--color-muted-foreground)', fontSize: 11 }}
              />

              <YAxis
                yAxisId='views'
                tickLine={false}
                axisLine={false}
                width={44}
                tickFormatter={formatCount}
                tick={{ fill: 'var(--color-muted-foreground)', fontSize: 11 }}
              />

              <YAxis
                yAxisId='engagement'
                orientation='right'
                tickLine={false}
                axisLine={false}
                width={36}
                tickFormatter={formatCount}
                tick={{ fill: 'var(--color-muted-foreground)', fontSize: 11 }}
              />

              <Tooltip content={<ChartTooltip includeYear={spansMultipleYears} />} cursor={{ stroke: 'var(--color-border)' }} />

              <Area
                yAxisId='views'
                type='monotone'
                dataKey='views'
                name={t('Views')}
                stroke='var(--chart-views)'
                strokeWidth={2.4}
                fill='url(#analytics-views)'
                dot={false}
              />

              <Area
                yAxisId='engagement'
                type='monotone'
                dataKey='likes'
                name={t('Likes')}
                stroke='var(--chart-likes)'
                strokeWidth={2}
                fill='url(#analytics-likes)'
                dot={false}
              />

              <Area
                yAxisId='engagement'
                type='monotone'
                dataKey='comments'
                name={t('Comments')}
                stroke='var(--chart-comments)'
                strokeWidth={1.6}
                fill='url(#analytics-comments)'
                dot={false}
              />
            </AreaChart>
          </ResponsiveContainer>
        )}
      </div>
    </Card>
  )
}

export default AnalyticsChart
