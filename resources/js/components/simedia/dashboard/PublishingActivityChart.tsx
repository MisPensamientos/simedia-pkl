import { Bar, BarChart, CartesianGrid, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts'
import type { TooltipContentProps } from 'recharts'

import { useLocale } from '@/components/LocaleProvider'
import { Card, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Skeleton } from '@/components/ui/skeleton'
import { SimediaEmptyState } from '@/components/simedia/SimediaUi'
import { axisDate, formatCount } from '@/lib/analytics'

/**
 * Publications per day over the fourteen-day window.
 *
 * Failed publications get their own stacked bar rather than recolouring the published one:
 * recharts draws nothing for a zero value, so a day whose only publications failed would be
 * completely blank — on the one chart that shows when a failure happened.
 *
 * `TooltipContentProps` marks its payload props required because recharts injects them at render
 * time; the element is created without them, so the props are read as partial here.
 */
const ActivityTooltip = ({ active, payload, label }: Partial<TooltipContentProps<number, string>>) => {
  const { t } = useLocale()
  if (!active || !payload?.length || typeof label !== 'string') {
    return null
  }

  const point = payload[0]?.payload as { published: number; failed: number } | undefined

  return (
    <div className='bg-popover text-popover-foreground border-border rounded-lg border p-2 text-xs shadow-md'>
      <p className='mb-1 font-medium'>{axisDate(label)}</p>
      <p className='flex items-center justify-between gap-4 tabular-nums'>
        <span className='text-muted-foreground'>{t('Published')}</span>
        {formatCount(point?.published ?? 0)}
      </p>
      <p className='flex items-center justify-between gap-4 tabular-nums'>
        <span className='text-muted-foreground'>{t('Failed')}</span>
        {formatCount(point?.failed ?? 0)}
      </p>
    </div>
  )
}

export const PublishingActivityChart = ({
  activity,
  loading = false
}: {
  activity: { date: string; published: number; failed: number }[]
  loading?: boolean
}) => {
  const { t } = useLocale()
  // Every day in the window keeps a slot even when it is empty, so a quiet week reads as quiet
  // rather than as a shorter axis.
  const peaked = activity.some((day) => day.published > 0 || day.failed > 0)

  return (
    <Card className='gap-4'>
      <CardHeader>
        <CardTitle>{t('Publishing activity')}</CardTitle>
        <CardDescription>{t('Per day, last 14 days, WITA')}</CardDescription>
      </CardHeader>

      {loading ? (
        <Skeleton className='mx-2 h-56' />
      ) : peaked ? (
        <div className='h-56 w-full px-2'>
          <ResponsiveContainer
            width='100%'
            height='100%'
            initialDimension={{ width: 320, height: 160 }}
          >
            <BarChart accessibilityLayer={false} data={activity} margin={{ top: 8, right: 8, bottom: 0, left: 0 }}>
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

              <Bar
                dataKey='published'
                name={t('Published')}
                stackId='day'
                fill='var(--color-foreground)'
                radius={[3, 3, 0, 0]}
                isAnimationActive={false}
              />

              <Bar
                dataKey='failed'
                name={t('Failed')}
                stackId='day'
                fill='var(--destructive)'
                radius={[3, 3, 0, 0]}
                isAnimationActive={false}
              />
            </BarChart>
          </ResponsiveContainer>
        </div>
      ) : (
        <SimediaEmptyState
          title={t('Nothing published in the last fourteen days')}
          description={t('Publish a post and each day it goes out is marked here.')}
        />
      )}
    </Card>
  )
}

export default PublishingActivityChart
