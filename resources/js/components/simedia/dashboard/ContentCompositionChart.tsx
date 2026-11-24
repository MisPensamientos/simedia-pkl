import { Label, Pie, PieChart } from 'recharts'

import { useLocale } from '@/components/LocaleProvider'
import { SimediaEmptyState } from '@/components/simedia/SimediaUi'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import {
  ChartContainer,
  ChartTooltip,
  ChartTooltipContent,
  type ChartConfig
} from '@/components/ui/chart'
import { Skeleton } from '@/components/ui/skeleton'
import { formatCount } from '@/lib/analytics'


/**
 * Draft versus published, as one donut with the total in the middle.
 *
 * The shadcn chart container owns sizing and tooltip, so the dashboard does not keep a second
 * Recharts setup. The legend still carries both labels and counts.
 */
export const ContentCompositionChart = ({
  breakdown,
  loading = false
}: {
  breakdown: { draft: number; published: number; total: number }
  loading?: boolean
}) => {
  const { t } = useLocale()
  const chartConfig = {
    value: { label: t('Posts') },
    published: { label: t('Published'), color: 'var(--color-foreground)' },
    draft: { label: t('Draft'), color: 'var(--color-muted-foreground)' }
  } satisfies ChartConfig
  const slices = [
    { key: 'published', label: t('Published'), value: breakdown.published, fill: 'var(--color-published)' },
    { key: 'draft', label: t('Draft'), value: breakdown.draft, fill: 'var(--color-draft)' }
  ]

  return (
    <Card className='gap-4'>
      <CardHeader>
        <CardTitle>{t('Content composition')}</CardTitle>
        <CardDescription>{t('Draft and published, all time')}</CardDescription>
      </CardHeader>

      {loading ? (
        <Skeleton className='mx-2 h-40 w-40 rounded-full' />
      ) : breakdown.total === 0 ? (
        <SimediaEmptyState
          title={t('No content yet')}
          description={t('Create a draft and the split between draft and published appears here.')}
        />
      ) : (
        <CardContent className='flex items-center justify-center pb-0'>
          <ChartContainer config={chartConfig} className='mx-auto aspect-square w-full max-w-40'>
            <PieChart accessibilityLayer={false}>
              <ChartTooltip cursor={false} content={<ChartTooltipContent hideLabel />} />
              <Pie
                data={slices}
                dataKey='value'
                nameKey='key'
                innerRadius={44}
                outerRadius={80}
                startAngle={90}
                endAngle={-270}
                stroke='var(--color-card)'
                strokeWidth={3}
                isAnimationActive={false}
              >
                <Label
                  content={({ viewBox }) => {
                    if (viewBox && 'cx' in viewBox && 'cy' in viewBox) {
                      return (
                        <text
                          x={viewBox.cx}
                          y={viewBox.cy}
                          textAnchor='middle'
                          dominantBaseline='middle'
                        >
                          <tspan
                            x={viewBox.cx}
                            y={viewBox.cy}
                            className='fill-foreground font-mono text-xl font-semibold tabular-nums'
                          >
                            {formatCount(breakdown.total)}
                          </tspan>
                          <tspan
                            x={viewBox.cx}
                            y={(viewBox.cy ?? 0) + 18}
                            className='fill-muted-foreground text-[11px]'
                          >
                            {t('Posts')}
                          </tspan>
                        </text>
                      )
                    }

                    return null
                  }}
                />
              </Pie>
            </PieChart>
          </ChartContainer>


        </CardContent>
      )}
    </Card>
  )
}

export default ContentCompositionChart
