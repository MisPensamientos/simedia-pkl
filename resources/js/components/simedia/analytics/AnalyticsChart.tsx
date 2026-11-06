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

import { Card, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Skeleton } from '@/components/ui/skeleton'
import { SimediaEmptyState } from '@/components/simedia/SimediaUi'
import { axisDate, formatCount, tooltipDate } from '@/lib/analytics'
import type { MetricPoint } from '@/types/narvia-types'

const seriesLabel = (value: string): string => (value === 'likes' ? 'Likes' : 'Comments')

// The reference has no colour: the primary series is ink and the secondary is muted ink, so the
// two read apart by tone alone and follow the theme in both modes.
const seriesColor = (value: string): string =>
  value === 'likes' ? 'var(--color-foreground)' : 'var(--color-muted-foreground)'

/**
 * Tooltip that always lists both series, so a day with zero comments still shows a zero instead of
 * silently dropping the row the reader wants to compare against.
 *
 * `TooltipContentProps` marks its payload props required because recharts injects them at render
 * time; the element is created without them, so the props are read as partial here.
 */
const ChartTooltip = ({ active, payload, label }: Partial<TooltipContentProps<number, string>>) => {
  if (!active || !payload?.length || typeof label !== 'string') {
    return null
  }

  return (
    <div className='bg-popover text-popover-foreground border-border min-w-[20rem] rounded-lg border p-2 text-xs shadow-md'>
      <p className='mb-1 font-medium'>{tooltipDate(label)}</p>

      <ul className='flex flex-col gap-0.5'>
        {payload.map((entry) => (
          <li key={String(entry.dataKey)} className='flex items-center justify-between gap-3'>
            <span className='flex items-center gap-1.5'>
              <span
                aria-hidden='true'
                className='size-2 rounded-full'
                style={{ backgroundColor: seriesColor(String(entry.dataKey)) }}
              />
              {seriesLabel(String(entry.dataKey))}
            </span>
            <span className='tabular-nums'>{formatCount(Number(entry.value))}</span>
          </li>
        ))}
      </ul>
    </div>
  )
}

/**
 * Likes and comments over the chosen window.
 *
 * Two filled areas rather than bare lines, matching the reference the Product Owner supplied. The
 * legend is left off because the card title names both metrics and the tooltip labels every row;
 * `docs/design.md` asks for a legend only when those cues are missing.
 *
 * No period control here: the page's filter row owns the window for both charts at once, and a
 * second control inside a card would let the two disagree about which range they plot.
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
  // Recharts draws an empty axis for an empty window; a sentence is the honest thing to show.
  const peaked = points.some((point) => point.likes > 0 || point.comments > 0)

  return (
    <Card className='gap-4'>
      <CardHeader>
        <CardTitle>{'Likes and comments'}</CardTitle>
        <CardDescription>{`Total for ${rangeLabel}`}</CardDescription>
      </CardHeader>

      <div className='h-64 w-full px-2 md:h-72'>
        {loading ? (
          <Skeleton className='h-full w-full' />
        ) : !peaked ? (
          <SimediaEmptyState
            title='No metrics in this period'
            description='No post in this window has likes or comments yet. Try a longer period.'
          />
        ) : (
          <ResponsiveContainer
            width='100%'
            height='100%'
            initialDimension={{ width: 320, height: 160 }}
          >
          <AreaChart data={points} margin={{ top: 8, right: 8, bottom: 0, left: 0 }}>
            <defs>
              <linearGradient id='analytics-likes' x1='0' y1='0' x2='0' y2='1'>
                <stop offset='0%' stopColor='var(--color-foreground)' stopOpacity={0.85} />
                <stop offset='100%' stopColor='var(--color-foreground)' stopOpacity={0} />
              </linearGradient>
              <linearGradient id='analytics-comments' x1='0' y1='0' x2='0' y2='1'>
                <stop offset='0%' stopColor='var(--color-muted-foreground)' stopOpacity={0.45} />
                <stop offset='100%' stopColor='var(--color-muted-foreground)' stopOpacity={0} />
              </linearGradient>
            </defs>

            <CartesianGrid stroke='var(--color-border)' strokeDasharray='3 3' vertical={false} />

            <XAxis
              dataKey='date'
              tickFormatter={axisDate}
              tickLine={false}
              axisLine={false}
              minTickGap={24}
              tick={{ fill: 'var(--color-muted-foreground)', fontSize: 11 }}
            />

            <YAxis
              tickLine={false}
              axisLine={false}
              width={36}
              tick={{ fill: 'var(--color-muted-foreground)', fontSize: 11 }}
            />

            <Tooltip content={<ChartTooltip />} cursor={{ stroke: 'var(--color-border)' }} />

            <Area
              type='monotone'
              dataKey='likes'
              name='Likes'
              stroke='var(--color-foreground)'
              strokeWidth={2}
              fill='url(#analytics-likes)'
              dot={false}
            />

            <Area
              type='monotone'
              dataKey='comments'
              name='Comments'
              stroke='var(--color-muted-foreground)'
              strokeWidth={2}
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
