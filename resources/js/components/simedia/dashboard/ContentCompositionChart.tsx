import { Cell, Pie, PieChart, ResponsiveContainer } from 'recharts'

import { SimediaEmptyState } from '@/components/simedia/SimediaUi'
import { Card, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Skeleton } from '@/components/ui/skeleton'
import { formatCount } from '@/lib/analytics'

/**
 * Draft versus published, as one donut with the total in the middle.
 *
 * Monochrome, like every chart the Product Owner has approved: published is full ink, draft is
 * muted ink, and a two-row legend carries the labels and counts because two slices need a legend
 * (`docs/design.md` §12).
 */
export const ContentCompositionChart = ({
  breakdown,
  loading = false
}: {
  breakdown: { draft: number; published: number; total: number }
  loading?: boolean
}) => {
  const slices = [
    { label: 'Published', value: breakdown.published, fill: 'var(--color-foreground)' },
    { label: 'Draft', value: breakdown.draft, fill: 'var(--color-muted-foreground)' }
  ]

  return (
    <Card className='gap-4'>
      <CardHeader>
        <CardTitle>{'Content composition'}</CardTitle>
        <CardDescription>Draft and published, all time</CardDescription>
      </CardHeader>

      {loading ? (
        <Skeleton className='mx-2 h-40 w-40 rounded-full' />
      ) : breakdown.total === 0 ? (
        <SimediaEmptyState
          title='No content yet'
          description='Create a draft and the split between draft and published appears here.'
        />
      ) : (
        <div className='flex flex-col items-center gap-3 px-2 sm:flex-row sm:justify-center sm:gap-6'>
          <div className='relative size-40 shrink-0'>
            <ResponsiveContainer
            width='100%'
            height='100%'
            initialDimension={{ width: 320, height: 160 }}
          >
              <PieChart>
                <Pie
                  data={slices}
                  dataKey='value'
                  nameKey='label'
                  innerRadius='62%'
                  outerRadius='100%'
                  startAngle={90}
                  endAngle={-270}
                  stroke='var(--color-card)'
                  strokeWidth={2}
                  isAnimationActive={false}
                >
                  {slices.map((slice) => (
                    <Cell key={slice.label} fill={slice.fill} />
                  ))}
                </Pie>
              </PieChart>
            </ResponsiveContainer>

            <p className='pointer-events-none absolute inset-0 flex items-center justify-center font-mono text-2xl tabular-nums'>
              {formatCount(breakdown.total)}
            </p>
          </div>

          <ul className='flex flex-col gap-1.5 text-sm'>
            {slices.map((slice) => (
              <li key={slice.label} className='flex items-center gap-2'>
                <span
                  aria-hidden='true'
                  className='size-2.5 rounded-full'
                  style={{ backgroundColor: slice.fill }}
                />
                <span className='text-muted-foreground'>{slice.label}</span>
                <span className='ml-auto tabular-nums'>{formatCount(slice.value)}</span>
              </li>
            ))}
          </ul>
        </div>
      )}
    </Card>
  )
}

export default ContentCompositionChart
