import { useState } from 'react'

import { Link, router } from '@inertiajs/react'
import { FileTextIcon } from '@phosphor-icons/react'

import ContentDetailDialog from '@/components/simedia/content/ContentDetailDialog'
import ContentGrid from '@/components/simedia/content/ContentGrid'
import ContentTabs, { type ContentTab } from '@/components/simedia/content/ContentTabs'
import DraftStrip from '@/components/simedia/content/DraftStrip'
import { SimediaEmptyState, SimediaPageHeader } from '@/components/simedia/SimediaUi'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog'
import AppLayout from '@/layouts/AppLayout'
import { buildPublicationGrid, findPublicationRow, STATE_LABEL, slideUrls, type GridRow } from '@/lib/content-grid'
import { relativeTime } from '@/lib/relative-time'
import { draftFromContent } from '@/lib/wizard'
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
 * here because both the grid and the dialog read them. A draft can be edited or deleted from its
 * card; both actions are local to this visit until there is an endpoint.
 *
 * shortcut: deletion and the edit hand-off live in memory and sessionStorage, replace both with
 * requests when the API lands.
 */
const Content = () => {
  const [removed, setRemoved] = useState<number[]>([])
  const [pendingDelete, setPendingDelete] = useState<GridRow | null>(null)

  // Sample stage: a deletion lasts for this visit, because there is no endpoint to call yet. The
  // `shortcut:` on the page records that; every other rule counts the drafts that remain.
  const grid = buildPublicationGrid(
    MOCK_CONTENTS.filter((content) => !removed.includes(content.id)),
    MOCK_PUBLICATIONS,
    MOCK_ACCOUNTS
  )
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

  /** Editing re-opens the create wizard with this draft already filled in. */
  const editDraft = (id: number) => {
    const draft = grid.drafts.find((content) => content.id === id)

    if (!draft) {
      return
    }

    sessionStorage.setItem(
      `simedia:edit-draft:${id}`,
      JSON.stringify(
        draftFromContent(
          draft,
          MOCK_ACCOUNTS.find((entry) => entry.id === draft.targets?.[0]?.account_id)?.handle ??
            MOCK_ACCOUNTS[0]?.handle ??
            ''
        )
      )
    )

    router.visit(`/simedia/content/create?draft=${id}`)
  }

  const publishedRows: GridRow[] = grid.published.map((row) => ({
    id: row.content.id,
    title: row.content.title,
    imageUrl: row.content.media_url ?? row.content.targets?.[0]?.preview_url ?? null,
    stateLabel: STATE_LABEL[row.publication.state],
    time: ago(row.publication.updated_at ?? row.content.updated_at),
    meta: row.account?.handle ?? 'Unassigned',
    platform: 'instagram',
    slideCount: slideUrls(row.content).length
  }))

  const draftRows: GridRow[] = grid.drafts.map((content) => ({
    id: content.id,
    title: content.title,
    imageUrl: content.media_url ?? content.targets?.[0]?.preview_url ?? null,
    stateLabel: 'Draft',
    time: ago(content.updated_at),
    platform: 'instagram',
    slideCount: slideUrls(content).length,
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

  /** A delete is asked about, never assumed: the draft disappears for this visit only. */
  const requestDelete = (id: number) => {
    setPendingDelete(draftRows.find((row) => row.id === id) ?? null)
  }

  const confirmDelete = () => {
    if (pendingDelete) {
      setRemoved((current) => [...current, pendingDelete.id])
    }

    setPendingDelete(null)
    setSelectedId(null)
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
                <DraftStrip contents={grid.drafts} onOpen={setSelectedId} onEdit={editDraft} onDelete={requestDelete} />
                <ContentGrid rows={publishedRows} visibleCount={visibleCount} onOpen={setSelectedId} />
              </>
            ) : (
              <ContentGrid
                rows={rows}
                visibleCount={visibleCount}
                onOpen={setSelectedId}
                onEdit={isDraftsTab ? editDraft : undefined}
                onDelete={isDraftsTab ? requestDelete : undefined}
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

        <Dialog open={pendingDelete !== null} onOpenChange={(open) => !open && setPendingDelete(null)}>
          <DialogContent className='w-[26rem]! max-w-[calc(100vw-2rem)]!'>
            <DialogTitle className='font-heading text-xl leading-7 font-semibold'>Delete this draft?</DialogTitle>
            <DialogDescription className='text-muted-foreground -mt-3 text-sm'>
              {pendingDelete ? `"${pendingDelete.title}" is removed from this list.` : ''} It cannot be
              undone.
            </DialogDescription>

            <div className='flex justify-end gap-2'>
              <Button type='button' variant='outline' onClick={() => setPendingDelete(null)}>
                Keep draft
              </Button>
              <Button type='button' variant='destructive' onClick={confirmDelete}>
                Delete draft
              </Button>
            </div>
          </DialogContent>
        </Dialog>
      </div>
    </AppLayout>
  )
}

export default Content
