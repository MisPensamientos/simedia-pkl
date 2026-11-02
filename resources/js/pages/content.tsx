import { useState } from 'react'

import { Link } from '@inertiajs/react'
import { FileTextIcon } from '@phosphor-icons/react'

import ContentDetailDialog from '@/components/simedia/content/ContentDetailDialog'
import ContentGrid from '@/components/simedia/content/ContentGrid'
import ContentTabs, { type ContentTab } from '@/components/simedia/content/ContentTabs'
import DraftStrip from '@/components/simedia/content/DraftStrip'
import { SimediaEmptyState, SimediaPageHeader } from '@/components/simedia/SimediaUi'
import { Button } from '@/components/ui/button'
import AppLayout from '@/layouts/AppLayout'
import { buildPublicationGrid, findPublicationRow, STATE_LABEL, type GridRow } from '@/lib/content-grid'
import { relativeTime } from '@/lib/relative-time'
import { MOCK_CONTENTS, MOCK_PUBLICATIONS } from '@/mock/content'
import { MOCK_ACCOUNTS } from '@/mock/wizard'

const PAGE_SIZE = 8

/** A missing timestamp must read as nothing, not as "NaN days ago". */
const ago = (iso: string | null | undefined): string => (iso ? relativeTime(iso) : '')

/**
 * One Content page with three tabs, because the three lists are the same grid over different rows:
 * `All` adds the draft strip above the published grid, and `Published`/`Drafts` are that grid alone.
 *
 * The sample rows are the only data source until the API exists; the tab and the page count live
 * here because both the grid and the dialog read them.
 */
const Content = () => {
  const grid = buildPublicationGrid(MOCK_CONTENTS, MOCK_PUBLICATIONS, MOCK_ACCOUNTS)
  const [tab, setTab] = useState<ContentTab>('all')
  const [visibleCount, setVisibleCount] = useState(PAGE_SIZE)
  const [selectedId, setSelectedId] = useState<number | null>(null)

  const selected = selectedId === null ? null : findPublicationRow(grid, String(selectedId))
  // A draft has no publication, so its account comes from the content's target; without the
  // fallback the dialog header said "Unassigned" while the tile showed the handle.
  const account =
    (selected?.publication &&
      MOCK_ACCOUNTS.find((entry) => entry.id === selected.publication?.account_id)) ||
    MOCK_ACCOUNTS.find((entry) => entry.id === selected?.content.targets?.[0]?.account_id) ||
    null

  const publishedRows: GridRow[] = grid.published.map((row) => ({
    id: row.content.id,
    title: row.content.title,
    imageUrl: row.content.media_url ?? row.content.targets?.[0]?.preview_url ?? null,
    stateLabel: STATE_LABEL[row.publication.state],
    time: ago(row.publication.updated_at ?? row.content.updated_at),
    meta: row.account?.handle ?? 'Unassigned'
  }))

  const draftRows: GridRow[] = grid.drafts.map((content) => ({
    id: content.id,
    title: content.title,
    imageUrl: content.media_url ?? content.targets?.[0]?.preview_url ?? null,
    stateLabel: 'Draft',
    time: ago(content.updated_at),
    meta:
      MOCK_ACCOUNTS.find((entry) => entry.id === content.targets?.[0]?.account_id)?.handle ??
      'Unassigned'
  }))

  const isDraftsTab = tab === 'drafts'
  const rows = isDraftsTab ? draftRows : publishedRows

  const changeTab = (next: ContentTab) => {
    setTab(next)
    setVisibleCount(PAGE_SIZE)
  }

  const isEmpty = grid.drafts.length === 0 && grid.published.length === 0

  return (
    <AppLayout>
      <div className='flex flex-col gap-6'>
        <SimediaPageHeader
          title='Content'
          description='Every draft you are working on and every post already live.'
          actions={<Button render={<Link href='/simedia/content/create' />}>Publish</Button>}
        />

        {isEmpty ? (
          <div className='border-border rounded-lg border border-dashed'>
            <SimediaEmptyState
              icon={<FileTextIcon aria-hidden='true' className='size-5' />}
              title='Nothing here yet'
              description='New content appears here until you publish it.'
            />
          </div>
        ) : (
          <>
            <ContentTabs
              value={tab}
              counts={{ published: grid.published.length, drafts: grid.drafts.length }}
              onChange={changeTab}
            />

            {tab === 'all' ? (
              <>
                <DraftStrip contents={grid.drafts} onOpen={setSelectedId} />
                <ContentGrid rows={publishedRows} visibleCount={visibleCount} onOpen={setSelectedId} />
              </>
            ) : (
              <ContentGrid
                rows={rows}
                visibleCount={visibleCount}
                onOpen={setSelectedId}
                heading={isDraftsTab ? 'Drafts' : 'Published'}
                emptyTitle={isDraftsTab ? 'No drafts yet' : undefined}
                emptyDescription={
                  isDraftsTab ? 'New drafts wait here until you publish them.' : undefined
                }
              />
            )}

            {visibleCount < rows.length && (
              <div className='flex justify-center'>
                <Button
                  type='button'
                  variant='outline'
                  size='sm'
                  onClick={() => setVisibleCount((count) => count + PAGE_SIZE)}
                >
                  Load more
                </Button>
              </div>
            )}
          </>
        )}

        <ContentDetailDialog
          content={selected?.content ?? null}
          publication={selected?.publication ?? null}
          account={account}
          onOpenChange={(open) => !open && setSelectedId(null)}
        />
      </div>
    </AppLayout>
  )
}

export default Content
