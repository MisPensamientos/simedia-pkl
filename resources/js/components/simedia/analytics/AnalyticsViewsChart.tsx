import { Area, AreaChart, CartesianGrid, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts'
import type { TooltipContentProps } from 'recharts'

import { Card, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Skeleton } from '@/components/ui/skeleton'
import { PERIODS, axisDate, formatCount, tooltipDate } from '@/lib/analytics'
import type { AnalyticsPeriod, MetricPoint } from '@/types/narvia-types'

/**
 * Views on its own chart rather than a third series on the engagement chart: views are an order of
 * magnitude larger, so sharing an axis would flatten likes and comments into a line on the floor.
 *
 * `TooltipContentProps` marks its payload props required because recharts injects them at render
 * time; the element is created without them, so the props are read as partial here.
 */
const ViewsTooltip = ({ active, payload, label }: Partial<TooltipContentProps<number, string>>) => {
  if (!active || !payload?.length || typeof label !== 'string') {
    return null
  }

  return (
    <div className='bg-popover text-popover-foreground border-border min-w-[12rem] rounded-lg border p-2 text-xs shadow-md'>
      <p className='mb-1 font-medium'>{tooltipDate(label)}</p>

      <ul className='flex flex-col gap-0.5'>
        {payload.map((entry) => (
          <li key={String(entry.dataKey)} className='flex items-center justify-between gap-3'>
            <span className='flex items-center gap-1.5'>
              <span aria-hidden='true' className='bg-foreground size-2 rounded-full' />
              Views
            </span>
            <span className='tabular-nums'>{formatCount(Number(entry.value))}</span>
          </li>
        ))}
      </ul>
    </div>
  )
}

/**
 * Views over the chosen period, in the same monochrome language as the engagement chart.
 *
 * The period control stays in the engagement card: both charts read the same state, and a second
 * control would let the two cards disagree about which range they are showing.
 */
export const AnalyticsViewsChart = ({
  points,
  period,
  loading = false
}: {
  points: MetricPoint[]
  period: AnalyticsPeriod
  loading?: boolean
}) => {
  const periodLabel = PERIODS.find((entry) => entry.value === period)?.label ?? ''

  return (
    <Card className='gap-4'>
      <CardHeader>
        <CardTitle>{'Views'}</CardTitle>
        <CardDescription>{`Total for the ${periodLabel.toLowerCase()}`}</CardDescription>
      </CardHeader>

      <div className='h-48 w-full px-2'>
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
              <linearGradient id='analytics-views' x1='0' y1='0' x2='0' y2='1'>
                <stop offset='0%' stopColor='var(--color-foreground)' stopOpacity={0.3} />
                <stop offset='100%' stopColor='var(--color-foreground)' stopOpacity={0} />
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
              width={44}
              tick={{ fill: 'var(--color-muted-foreground)', fontSize: 11 }}
            />

            <Tooltip content={<ViewsTooltip />} cursor={{ stroke: 'var(--color-border)' }} />

            <Area
              type='monotone'
              dataKey='views'
              name='Views'
              stroke='var(--color-foreground)'
              strokeWidth={2}
              fill='url(#analytics-views)'
              dot={false}
            />
          </AreaChart>
          </ResponsiveContainer>
        )}
      </div>
    </Card>
  )
}

export default AnalyticsViewsChart
