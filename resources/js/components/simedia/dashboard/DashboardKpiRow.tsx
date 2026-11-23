import { Card, CardDescription, CardHeader } from '@/components/ui/card'
import { formatCount } from '@/lib/analytics'
import type { DashboardKpis } from '@/lib/dashboard'

/**
 * The four totals the Dashboard reports.
 *
 * The connected card prints the ratio rather than a bare count, because a number of connected
 * accounts means nothing without the total it is out of. The other three print plain counts.
 *
 * Same shape as the Accounts and Analytics KPI rows, so a reader learns one card, not three.
 */
export const DashboardKpiRow = ({ kpis }: { kpis: DashboardKpis }) => {
  const cards = [
    { label: 'Connected', value: `${kpis.connected} of ${kpis.total}` },
    { label: 'Published', value: formatCount(kpis.published) },
    { label: 'In process', value: formatCount(kpis.inProcess) },
    { label: 'Needs attention', value: formatCount(kpis.needsAttention) }
  ]

  return (
    <div className='grid grid-cols-2 gap-3 lg:grid-cols-4'>
      {cards.map((card) => (
        <Card key={card.label} size='sm' className='flex-1'>
          <CardHeader>
            <CardDescription>{card.label}</CardDescription>
            <p className='font-mono text-xl tabular-nums sm:text-2xl'>{card.value}</p>
          </CardHeader>
        </Card>
      ))}
    </div>
  )
}

export default DashboardKpiRow
