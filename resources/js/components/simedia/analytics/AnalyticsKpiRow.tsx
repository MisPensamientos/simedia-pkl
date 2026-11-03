import { Card, CardDescription, CardHeader } from '@/components/ui/card'
import { formatCount } from '@/lib/analytics'

/**
 * The four totals for the posts currently in scope, across all time.
 *
 * Deliberately not labelled with the chart's period: the charts slice 90/30/7 days, while these
 * sum every published post. Sharing the period label would claim the totals cover that range,
 * which they never did.
 *
 * Same shape as the Accounts KPI row, because the two modules show the same kind of fact and a
 * reader should not have to learn a second card.
 */
export const AnalyticsKpiRow = ({
  summary
}: {
  summary: { likes: number; comments: number; views: number; posts: number }
}) => {
  const kpis = [
    { label: 'Likes', value: summary.likes },
    { label: 'Comments', value: summary.comments },
    { label: 'Views', value: summary.views },
    { label: 'Total posts', value: summary.posts }
  ]

  return (
    <div className='flex flex-col gap-3 sm:flex-row'>
      {kpis.map((kpi) => (
        <Card key={kpi.label} size='sm' className='flex-1'>
          <CardHeader>
            <CardDescription>{kpi.label}</CardDescription>
            <p className='font-mono text-2xl tabular-nums'>{formatCount(kpi.value)}</p>
            <CardDescription>{'All time'}</CardDescription>
          </CardHeader>
        </Card>
      ))}
    </div>
  )
}

export default AnalyticsKpiRow
