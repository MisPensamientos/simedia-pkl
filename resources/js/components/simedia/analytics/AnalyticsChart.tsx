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
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs'
import { PERIODS, axisDate, formatCount, tooltipDate } from '@/lib/analytics'
import type { AnalyticsPeriod, MetricPoint } from '@/types/narvia-types'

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
 * Likes and comments over the chosen period.
 *
 * Two filled areas rather than bare lines, matching the reference the Product Owner supplied. The
 * legend is left off because the card title names both metrics and the tooltip labels every row;
 * `docs/design.md` asks for a legend only when those cues are missing.
 */
export const AnalyticsChart = ({
  points,
  period,
  onPeriodChange,
  loading = false
}: {
  points: MetricPoint[]
  period: AnalyticsPeriod
  onPeriodChange: (period: AnalyticsPeriod) => void
  loading?: boolean
}) => {
  const periodLabel = PERIODS.find((entry) => entry.value === period)?.label ?? ''

  return (
    <Card className='gap-4'>
      {/* Title flush left, period control pinned top-right as in the reference. The control has a
          fixed width and every segment shares it, so nothing moves when the active range changes;
          below `sm` it drops to the full row under the title. */}
      <CardHeader className='flex flex-wrap items-start justify-between gap-3'>
        <div className='flex min-w-0 flex-col gap-1'>
          <CardTitle>{'Likes and comments'}</CardTitle>
          <CardDescription>{`Total for the ${periodLabel.toLowerCase()}`}</CardDescription>
        </div>

        <Tabs
          value={period}
          onValueChange={(next) => onPeriodChange(next as AnalyticsPeriod)}
          className='w-full sm:w-72'
        >
          {/* The primitive pins the list to 36px, which puts its triggers at 29px — under the
              44px touch target this page's primary control needs on a phone. The list is given
              the taller height here rather than globally, so other tab strips keep their size. */}
          <TabsList aria-label='Chart period' className='h-auto w-full min-h-14 p-1'>
            {PERIODS.map((entry) => (
              <TabsTrigger
                key={entry.value}
                value={entry.value}
                className='h-auto min-h-11 flex-1 truncate px-1 text-xs'
              >
                {entry.label}
              </TabsTrigger>
            ))}
          </TabsList>
        </Tabs>
      </CardHeader>

      <div className='h-64 w-full px-2 md:h-72'>
        {loading ? (
          <Skeleton className='h-full w-full' />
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
