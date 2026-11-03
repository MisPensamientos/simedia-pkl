import { Card, CardDescription, CardHeader } from '@/components/ui/card'
import { formatCount } from '@/lib/analytics'

/**
 * The four totals for the posts in scope, over the period the charts are showing.
 *
 * The numbers follow the period control, so a reader no longer has to reconcile a total that
 * claims a range it does not cover.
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
          </CardHeader>
        </Card>
      ))}
    </div>
  )
}

export default AnalyticsKpiRow
