import { useState } from 'react'

import { HouseIcon } from '@phosphor-icons/react'
import { usePage } from '@inertiajs/react'

import ContentCompositionChart from '@/components/simedia/dashboard/ContentCompositionChart'
import DashboardAttentionStrip from '@/components/simedia/dashboard/DashboardAttentionStrip'
import DashboardKpiRow from '@/components/simedia/dashboard/DashboardKpiRow'
import PublishingActivityChart from '@/components/simedia/dashboard/PublishingActivityChart'
import RecentPublications from '@/components/simedia/dashboard/RecentPublications'
import ContentDetailDialog from '@/components/simedia/content/ContentDetailDialog'
import { SimediaEmptyState, SimediaPageHeader } from '@/components/simedia/SimediaUi'
import { Button } from '@/components/ui/button'
import AppLayout from '@/layouts/AppLayout'
import { useCreate } from '@/components/simedia/create/CreateProvider'
import { useDayRollover } from '@/hooks/use-day-rollover'
import { usePublicationWatch } from '@/hooks/use-publication-watch'
import { buildPublicationGrid, findPublicationRow } from '@/lib/content-grid'
import { dashboardSnapshot } from '@/lib/dashboard'
import type { AccountRow } from '@/lib/accounts'
import type { Content, InstagramAccount, Publication } from '@/types/narvia-types'

/** The collections the dashboard summarises, sent with the page. */
type DashboardPageProps = {
  contents: Content[]
  publications: Publication[]
  accounts: InstagramAccount[]
  accountRows: AccountRow[]
  lastDay: string
}

/**
 * What needs attention today, and what went out lately.
 *
 * Every number comes from one snapshot of the same grid the Content page builds, so the Dashboard
 * can never disagree with Content about what is published. Performance (views, likes, comments)
 * lives on Analytics and is deliberately absent here.
 *
 * shortcut: loading and error states are unreachable without the API, add them with the fetch.
 */
const Dashboard = () => {
  const { openCreate } = useCreate()
  const { contents, publications, accounts: serverAccounts, accountRows, lastDay } = usePage<DashboardPageProps>().props

  useDayRollover(lastDay)
  const [selectedId, setSelectedId] = useState<number | null>(null)

  const grid = buildPublicationGrid(contents, publications, serverAccounts)
  const accounts = {
    total: accountRows.length,
    connected: accountRows.filter((row) => row.connected).length
  }
  const snapshot = dashboardSnapshot(grid, accounts, lastDay)

  usePublicationWatch(publications, ['contents', 'publications', 'accounts', 'accountRows'])

  const selected = selectedId === null ? null : findPublicationRow(grid, String(selectedId))
  const selectedAccount =
    (selected?.publication &&
      serverAccounts.find((entry) => entry.id === selected.publication?.account_id)) ||
    null

  // A workspace with nothing in it gets one explanation, not five empty cards.
  const isBlank = snapshot.breakdown.total === 0 && accounts.total === 0

  return (
    <AppLayout>
      <div className='flex flex-col gap-6'>
        <SimediaPageHeader
          title='Dashboard'
          description='A summary of your content, publishing activity, and latest posts.'
          actions={<Button onClick={() => openCreate()}>Create content</Button>}
        />

        {isBlank ? (
          <div className='border-border rounded-lg border border-dashed'>
            <SimediaEmptyState
              icon={<HouseIcon aria-hidden='true' className='size-5' />}
              title='Nothing to summarize yet'
              description='Once you create and publish content, your summary cards and activity chart appear here.'
              action={
                <Button variant='outline' onClick={() => openCreate()}>
                  Create your first post
                </Button>
              }
            />
          </div>
        ) : (
          <>
            <DashboardAttentionStrip count={snapshot.kpis.needsAttention} />

            <DashboardKpiRow kpis={snapshot.kpis} />

            <div className='grid gap-4 md:grid-cols-2'>
              <ContentCompositionChart breakdown={snapshot.breakdown} />
              <PublishingActivityChart activity={snapshot.activity} />
            </div>

            <RecentPublications rows={snapshot.recent} onOpen={setSelectedId} />
          </>
        )}

        <ContentDetailDialog
          content={selected?.content ?? null}
          publication={selected?.publication ?? null}
          account={selectedAccount}
          onOpenChange={(open) => !open && setSelectedId(null)}
        />
      </div>
    </AppLayout>
  )
}

export default Dashboard
