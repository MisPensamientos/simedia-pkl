import { Bar, BarChart, CartesianGrid, Cell, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts'
import type { TooltipContentProps } from 'recharts'

import { Card, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { SimediaEmptyState } from '@/components/simedia/SimediaUi'
import { axisDate, formatCount } from '@/lib/analytics'

/**
 * Publications per day over the fourteen-day window.
 *
 * A day with a failure keeps its published bar but turns destructive, so the strip's count has a
 * time and a place on the page.
 *
 * `TooltipContentProps` marks its payload props required because recharts injects them at render
 * time; the element is created without them, so the props are read as partial here.
 */
const ActivityTooltip = ({ active, payload, label }: Partial<TooltipContentProps<number, string>>) => {
  if (!active || !payload?.length || typeof label !== 'string') {
    return null
  }

  const point = payload[0]?.payload as { published: number; failed: number } | undefined

  return (
    <div className='bg-popover text-popover-foreground border-border rounded-lg border p-2 text-xs shadow-md'>
      <p className='mb-1 font-medium'>{axisDate(label)}</p>
      <p className='flex items-center justify-between gap-4 tabular-nums'>
        <span className='text-muted-foreground'>Published</span>
        {formatCount(point?.published ?? 0)}
      </p>
      <p className='flex items-center justify-between gap-4 tabular-nums'>
        <span className='text-muted-foreground'>Failed</span>
        {formatCount(point?.failed ?? 0)}
      </p>
    </div>
  )
}

export const PublishingActivityChart = ({
  activity
}: {
  activity: { date: string; published: number; failed: number }[]
}) => {
  // Every day in the window keeps a slot even when it is empty, so a quiet week reads as quiet
  // rather than as a shorter axis.
  const peaked = activity.some((day) => day.published > 0 || day.failed > 0)

  return (
    <Card className='gap-4'>
      <CardHeader>
        <CardTitle>{'Publishing activity'}</CardTitle>
        <CardDescription>Per day, last 14 days, WITA</CardDescription>
      </CardHeader>

      {peaked ? (
        <div className='h-56 w-full px-2'>
          <ResponsiveContainer width='100%' height='100%'>
            <BarChart data={activity} margin={{ top: 8, right: 8, bottom: 0, left: 0 }}>
              <CartesianGrid stroke='var(--color-border)' strokeDasharray='3 3' vertical={false} />

              <XAxis
                dataKey='date'
                tickFormatter={axisDate}
                tickLine={false}
                axisLine={false}
                minTickGap={16}
                tick={{ fill: 'var(--color-muted-foreground)', fontSize: 11 }}
              />

              <YAxis
                allowDecimals={false}
                tickLine={false}
                axisLine={false}
                width={24}
                tick={{ fill: 'var(--color-muted-foreground)', fontSize: 11 }}
              />

              <Tooltip content={<ActivityTooltip />} cursor={{ fill: 'var(--color-muted)' }} />

              <Bar dataKey='published' name='Published' radius={[3, 3, 0, 0]} isAnimationActive={false}>
                {activity.map((day) => (
                  <Cell
                    key={day.date}
                    fill={day.failed > 0 ? 'var(--destructive)' : 'var(--color-foreground)'}
                  />
                ))}
              </Bar>
            </BarChart>
          </ResponsiveContainer>
        </div>
      ) : (
        <SimediaEmptyState
          title='Nothing published in the last fourteen days'
          description='Publish a post and each day it goes out is marked here.'
        />
      )}
    </Card>
  )
}

export default PublishingActivityChart
