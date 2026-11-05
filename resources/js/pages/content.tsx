import { useState } from 'react'

import { router, usePage } from '@inertiajs/react'
import { FileTextIcon, TrashIcon } from '@phosphor-icons/react'
import { toast } from 'sonner'

import ContentDetailDialog from '@/components/simedia/content/ContentDetailDialog'
import ContentFilters, { DEFAULT_FILTERS, TIME_RANGES, type ContentFiltersState } from '@/components/simedia/content/ContentFilters'
import ContentGrid from '@/components/simedia/content/ContentGrid'
import ContentTabs, { type ContentTab } from '@/components/simedia/content/ContentTabs'
import DraftStrip from '@/components/simedia/content/DraftStrip'
import { SimediaEmptyState, SimediaPageHeader } from '@/components/simedia/SimediaUi'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog'
import AppLayout from '@/layouts/AppLayout'
import { buildPublicationGrid, findPublicationRow, STATE_LABEL, slideUrls, type GridRow } from '@/lib/content-grid'
import { activityWindow, witaDate } from '@/lib/dashboard'
import { relativeTime } from '@/lib/relative-time'
import { draftFromContent } from '@/lib/wizard'
import type { Platform } from '@/configs/platforms'
import type { Content, InstagramAccount, Publication } from '@/types/narvia-types'

const PAGE_SIZE = 8

/** The three collections the page composes its grid from, sent with the page. */
type ContentPageProps = {
  contents: Content[]
  publications: Publication[]
  accounts: InstagramAccount[]
  lastDay: string
}

/** A missing timestamp must read as nothing, not as "NaN days ago". */
const ago = (iso: string | null | undefined): string => (iso ? relativeTime(iso) : '')

/**
 * Delete the listed drafts.
 *
 * Called with `fetch`, not Inertia's router: the endpoint answers JSON, and the router expects a
 * page back — it would show the JSON in an error dialog and never run `onSuccess`.
 */
const deleteDrafts = async (ids: number[]): Promise<void> => {
  const response = await fetch('/api/v1/contents/bulk', {
    method: 'DELETE',
    headers: {
      Accept: 'application/json',
      'Content-Type': 'application/json',
      'X-Requested-With': 'XMLHttpRequest',
      // `(?:^|;\s*)` anchors the name so the logout cookie `XSRF-TOKEN-DELETED` is not read instead.
      'X-XSRF-TOKEN': decodeURIComponent(document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/)?.[1] ?? '')
    },
    body: JSON.stringify({ ids })
  })

  if (!response.ok) {
    const payload = (await response.json().catch(() => null)) as { message?: string } | null

    throw new Error(payload?.message ?? `The draft could not be deleted (HTTP ${response.status}).`)
  }
}

/**
 * Publish the listed drafts now, and report the ids the server left behind.
 *
 * Same reason as `deleteDrafts`: the endpoint answers JSON, so the router would show that JSON in
 * an error dialog instead of running `onSuccess`. The page reloads its props after the call, so a
 * draft that moved to `Published` leaves the draft list. A 200 can still skip ids — not a draft, or
 * not the caller's — so the skipped list comes back for the caller to say out loud.
 */
const publishDrafts = async (ids: number[]): Promise<number[]> => {
  const response = await fetch('/api/v1/contents/publish', {
    method: 'POST',
    headers: {
      Accept: 'application/json',
      'Content-Type': 'application/json',
      'X-Requested-With': 'XMLHttpRequest',
      // `(?:^|;\s*)` anchors the name so the logout cookie `XSRF-TOKEN-DELETED` is not read instead.
      'X-XSRF-TOKEN': decodeURIComponent(document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/)?.[1] ?? '')
    },
    body: JSON.stringify({ ids })
  })

  if (!response.ok) {
    const payload = (await response.json().catch(() => null)) as {
      message?: string
      errors?: Record<string, string[]>
    } | null

    throw new Error(
      Object.values(payload?.errors ?? {})[0]?.[0] ??
        payload?.message ??
        `The drafts could not be published (HTTP ${response.status}).`
    )
  }

  const payload = (await response.json().catch(() => null)) as { data?: { skipped?: number[] } } | null

  return payload?.data?.skipped ?? []
}

/**
 * One Content page with three tabs, because the three lists are the same grid over different rows:
 * `All` adds the draft strip above the published grid, and `Published`/`Drafts` are that grid alone.
 *
 * The three collections arrive as props from the server; the page composes them into the same grid
 * it always has. The tab and the page count live here because both the grid and the dialog read
 * them. Deleting and publishing post to the API and then re-render from the reloaded props.
 *
 * shortcut: the edit hand-off still stashes the draft in sessionStorage and opens the wizard.
 */
const Content = () => {
  const { contents, publications, accounts, lastDay } = usePage<ContentPageProps>().props
  const [pendingDelete, setPendingDelete] = useState<GridRow | null>(null)
  const [bulkDelete, setBulkDelete] = useState(false)
  const [filters, setFilters] = useState<ContentFiltersState>(DEFAULT_FILTERS)
  const [selecting, setSelecting] = useState(false)
  const [selectedIds, setSelectedIds] = useState<number[]>([])

  const grid = buildPublicationGrid(contents, publications, accounts)
  const [tab, setTab] = useState<ContentTab>('all')
  const [visibleCount, setVisibleCount] = useState(PAGE_SIZE)
  const [selectedId, setSelectedId] = useState<number | null>(null)

  const selected = selectedId === null ? null : findPublicationRow(grid, String(selectedId))
  // A draft has no publication, so its account comes from the content's target; without the
  // fallback the dialog header said "Unassigned" while the tile showed the handle.
  const account =
    (selected?.publication &&
      accounts.find((entry) => entry.id === selected.publication?.account_id)) ||
    accounts.find((entry) => entry.id === selected?.content.targets?.[0]?.account_id) ||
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
          accounts.find((entry) => entry.id === draft.targets?.[0]?.account_id)?.handle ??
            accounts[0]?.handle ??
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
      accounts.find((entry) => entry.id === content.targets?.[0]?.account_id)?.handle ??
      'Unassigned'
  }))

  // The filter narrows both lists and the strip through the same rule, so a strip card and a grid
  // card can never disagree about whether they match.
  const windowDates =
    TIME_RANGES.find((range) => range.value === filters.days)?.days ?? null
  const inWindow = windowDates === null ? null : new Set(activityWindow(lastDay, windowDates))

  const matches = (accountHandle: string | null, updatedAt: string | null): boolean => {
    if (filters.accountId !== 'all' && accountHandle !== filters.accountId) {
      return false
    }

    if (filters.platform !== 'all') {
      const platform = accounts.find((entry) => entry.handle === accountHandle)?.platform

      if ((platform ?? 'instagram') !== filters.platform) {
        return false
      }
    }

    if (inWindow) {
      return updatedAt !== null && inWindow.has(witaDate(updatedAt))
    }

    return true
  }

  const visibleDrafts = grid.drafts.filter((content) =>
    matches(
      accounts.find((entry) => entry.id === content.targets?.[0]?.account_id)?.handle ?? null,
      content.updated_at
    )
  )
  const visiblePublished = publishedRows.filter((row) => {
    const entry = grid.published.find((candidate) => candidate.content.id === row.id)

    return entry
      ? matches(
          accounts.find(
            (account) => account.id === (entry.publication.account_id ?? entry.content.targets?.[0]?.account_id)
          )?.handle ?? null,
          entry.publication.updated_at ?? entry.content.updated_at
        )
      : true
  })
  const visibleDraftRows = draftRows.filter((row) =>
    visibleDrafts.some((content) => content.id === row.id)
  )
  // Only drafts can be deleted or published in bulk, so selecting narrows the page to that tab and
  // puts the reader back where they were when they leave it.
  const activeTab: ContentTab = selecting ? 'drafts' : tab
  const visibleRows = activeTab === 'drafts' ? visibleDraftRows : visiblePublished
  const isDraftsTab = activeTab === 'drafts'

  // "Select all" selects the cards the reader can see, never rows still behind `Load more`.
  const selectableRows = visibleRows.slice(0, visibleCount)
  const selectableDraftIds = visibleDraftRows.map((row) => row.id)
  const selectedDrafts = selectedIds.filter((id) => selectableDraftIds.includes(id))
  // Only what is on screen counts: an id left over from a previous tab or filter must not make the
  // badge say more than the reader can see.
  const selectedOnScreen = selectedIds.filter((id) => selectableRows.some((row) => row.id === id))
  const allSelected =
    selectableRows.length > 0 && selectableRows.every((row) => selectedIds.includes(row.id))

  const changeTab = (next: ContentTab) => {
    setTab(next)
    setVisibleCount(PAGE_SIZE)
    setSelectedIds([])
  }

  /** A delete is asked about, never assumed: the dialog names the draft before anything is sent. */
  const requestDelete = (id: number) => {
    setPendingDelete(draftRows.find((row) => row.id === id) ?? null)
  }

  const filterActive =
    filters.accountId !== 'all' || filters.platform !== 'all' || filters.days !== 'all'

  const changeFilters = (next: ContentFiltersState) => {
    setFilters(next)
    setSelectedIds([])
    setVisibleCount(PAGE_SIZE)
  }

  const toggleSelected = (id: number) => {
    setSelectedIds((current) =>
      current.includes(id) ? current.filter((entry) => entry !== id) : [...current, id]
    )
  }

  const toggleSelectAll = () => {
    setSelectedIds(allSelected ? [] : selectableRows.map((row) => row.id))
  }

  const leaveSelecting = () => {
    setSelecting(false)
    setSelectedIds([])
  }

  /**
   * Confirms one deletion or a bulk one. The call answers JSON; the props are reloaded afterwards,
   * so the list can never disagree with what the server kept.
   */
  const confirmDelete = () => {
    const ids = pendingDelete ? [pendingDelete.id] : selectedDrafts

    setPendingDelete(null)

    deleteDrafts(ids)
      .then(() => {
        setSelectedId(null)
        setSelectedIds([])
        setSelecting(false)
        setBulkDelete(false)
        router.reload()
      })
      .catch((error: Error) => toast.error(error.message))
  }

  const publishSelected = () => {
    publishDrafts(selectedDrafts)
      .then((skipped) => {
        leaveSelecting()
        router.reload()

        if (skipped.length > 0) {
          toast.error(
            `${skipped.length} draft(s) stayed a draft: only drafts you own can be published.`
          )
        }
      })
      .catch((error: Error) => toast.error(error.message))
  }

  const isEmpty = grid.drafts.length === 0 && grid.published.length === 0

  return (
    <AppLayout>
      <div className='flex flex-col gap-6'>
        <SimediaPageHeader
          title='Content'
          description='Every draft you are working on and every post already live.'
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
            <ContentFilters
              value={filters}
              accounts={accounts.map((account) => ({
                id: account.id,
                handle: account.handle,
                platform: account.platform as Platform['value']
              }))}
              active={filterActive}
              onChange={changeFilters}
              onClear={() => changeFilters(DEFAULT_FILTERS)}
              trailing={
                selecting ? (
                  <Button type='button' variant='ghost' size='sm' onClick={leaveSelecting}>
                    Cancel
                  </Button>
                ) : (
                  <Button type='button' variant='outline' size='sm' onClick={() => setSelecting(true)}>
                    Select
                  </Button>
                )
              }
            />

            {selecting ? (
              <div className='border-border flex flex-wrap items-center gap-2 rounded-lg border px-3 py-2'>
                <Button type='button' variant='ghost' size='sm' onClick={toggleSelectAll}>
                  {allSelected ? 'Clear selection' : 'Select all'}
                </Button>

                <span className='text-muted-foreground text-sm tabular-nums'>
                  {selectedOnScreen.length} selected
                </span>

                <div className='ml-auto flex items-center gap-2'>
                  <Button
                    type='button'
                    variant='outline'
                    size='icon-sm'
                    aria-label='Delete selected drafts'
                    disabled={selectedDrafts.length === 0}
                    onClick={() => setBulkDelete(true)}
                    className='text-destructive hover:text-destructive'
                  >
                    <TrashIcon aria-hidden='true' className='size-4' />
                  </Button>

                  <Button
                    type='button'
                    size='sm'
                    disabled={selectedDrafts.length === 0}
                    onClick={publishSelected}
                  >
                    {`Publish ${selectedDrafts.length} draft${selectedDrafts.length === 1 ? '' : 's'} now`}
                  </Button>
                </div>
              </div>
            ) : null}

            <ContentTabs
              value={activeTab}
              counts={{ published: grid.published.length, drafts: grid.drafts.length }}
              onChange={changeTab}
              draftsOnly={selecting}
            />

            {activeTab === 'all' ? (
              <>
                <DraftStrip
                  contents={visibleDrafts}
                  onOpen={setSelectedId}
                  onEdit={editDraft}
                  onDelete={requestDelete}
                  selectable={selecting}
                  selectedIds={selectedIds}
                  onSelect={toggleSelected}
                />
                <ContentGrid
                  rows={visiblePublished}
                  visibleCount={visibleCount}
                  onOpen={setSelectedId}
                  selectable={selecting}
                  selectedIds={selectedIds}
                  onSelect={toggleSelected}
                />
              </>
            ) : (
              <ContentGrid
                rows={visibleRows}
                visibleCount={visibleCount}
                onOpen={setSelectedId}
                onEdit={selecting ? undefined : isDraftsTab ? editDraft : undefined}
                onDelete={selecting ? undefined : isDraftsTab ? requestDelete : undefined}
                selectable={selecting}
                selectedIds={selectedIds}
                onSelect={toggleSelected}
                heading={activeTab === 'drafts' ? 'Drafts' : 'Published'}
                emptyTitle={activeTab === 'drafts' ? 'No drafts yet' : undefined}
                emptyDescription={
                  activeTab === 'drafts' ? 'New drafts wait here until you publish them.' : undefined
                }
              />
            )}

            {visibleCount < visibleRows.length && (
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

        <Dialog
          open={pendingDelete !== null || bulkDelete}
          onOpenChange={(open) => {
            if (!open) {
              setPendingDelete(null)
              setBulkDelete(false)
            }
          }}
        >
          <DialogContent className='w-[26rem]! max-w-[calc(100vw-2rem)]!'>
            <DialogTitle className='font-heading text-xl leading-7 font-semibold'>
              {bulkDelete
                ? `Delete ${selectedDrafts.length} draft${selectedDrafts.length === 1 ? '' : 's'}?`
                : 'Delete this draft?'}
            </DialogTitle>
            <DialogDescription className='text-muted-foreground -mt-3 text-sm'>
              {bulkDelete
                ? `The selected draft${selectedDrafts.length === 1 ? '' : 's'} are removed from this list.`
                : pendingDelete
                  ? `"${pendingDelete.title}" is removed from this list.`
                  : ''}{' '}
              It cannot be undone.
            </DialogDescription>

            <div className='flex justify-end gap-2'>
              <Button
                type='button'
                variant='outline'
                onClick={() => {
                  setPendingDelete(null)
                  setBulkDelete(false)
                }}
              >
                {bulkDelete ? 'Keep drafts' : 'Keep draft'}
              </Button>
              <Button type='button' variant='destructive' onClick={confirmDelete}>
                {bulkDelete
                  ? `Delete ${selectedDrafts.length} draft${selectedDrafts.length === 1 ? '' : 's'}`
                  : 'Delete draft'}
              </Button>
            </div>
          </DialogContent>
        </Dialog>
      </div>
    </AppLayout>
  )
}

export default Content
