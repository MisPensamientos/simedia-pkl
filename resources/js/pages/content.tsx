import { useEffect, useRef, useState, type MouseEvent } from 'react'

import { router, usePage } from '@inertiajs/react'
import { FileTextIcon, TrashIcon, XIcon } from '@phosphor-icons/react'
import { toast } from 'sonner'

import ContentDetailDialog from '@/components/simedia/content/ContentDetailDialog'
import ContentFilters, { DEFAULT_FILTERS, TIME_RANGES, type ContentFiltersState } from '@/components/simedia/content/ContentFilters'
import ContentGrid from '@/components/simedia/content/ContentGrid'
import ContentTabs, { type ContentTab } from '@/components/simedia/content/ContentTabs'
import DraftStrip from '@/components/simedia/content/DraftStrip'
import { SimediaEmptyState, SimediaPageHeader } from '@/components/simedia/SimediaUi'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog'
import { useDayRollover } from '@/hooks/use-day-rollover'
import { usePublicationWatch } from '@/hooks/use-publication-watch'
import AppLayout from '@/layouts/AppLayout'
import { useLocale } from '@/components/LocaleProvider'
import { useCreate } from '@/components/simedia/create/CreateProvider'
import { STATE_LABEL, buildPublicationGrid, findPublicationRow, publishedGridRows, slideUrls, type GridRow } from '@/lib/content-grid'
import { activityWindow, witaDate } from '@/lib/dashboard'
import { apiHeaders } from '@/lib/http'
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
 * Delete the listed contents (drafts or published posts).
 *
 * Called with `fetch`, not Inertia's router: the endpoint answers JSON, and the router expects a
 * page back — it would show the JSON in an error dialog and never run `onSuccess`.
 */
const deleteContents = async (ids: number[]): Promise<{ deleted: number[]; published_deleted: number }> => {
  const response = await fetch('/api/v1/contents/bulk', {
    method: 'DELETE',
    headers: apiHeaders(),
    body: JSON.stringify({ ids })
  })

  if (!response.ok) {
    const payload = (await response.json().catch(() => null)) as { message?: string } | null

    throw new Error(payload?.message ?? `The content could not be deleted (HTTP ${response.status}).`)
  }

  const payload = (await response.json().catch(() => null)) as {
    data?: { deleted?: number[]; published_deleted?: number }
  } | null

  return {
    deleted: payload?.data?.deleted ?? [],
    published_deleted: payload?.data?.published_deleted ?? 0
  }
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
  const { openCreate } = useCreate()
  const { t } = useLocale()
  const { contents, publications, accounts, lastDay } = usePage<ContentPageProps>().props

  useDayRollover(lastDay)

  const [pendingDelete, setPendingDelete] = useState<GridRow | null>(null)
  const [bulkDelete, setBulkDelete] = useState(false)
  const [filters, setFilters] = useState<ContentFiltersState>(DEFAULT_FILTERS)
  const [selecting, setSelecting] = useState(false)
  const [selectedIds, setSelectedIds] = useState<number[]>([])
  const lastSelectedId = useRef<number | null>(null)

  const grid = buildPublicationGrid(contents, publications, accounts)

  // The worker and the scheduler move a state without telling the page; the grid is the only place
  // that reads it, so this is where it is kept fresh.
  usePublicationWatch(publications, ['contents', 'publications'])

  const initialTab: ContentTab = new URLSearchParams(window.location.search).get('tab') === 'drafts' ? 'drafts' : 'all'
  const [tab, setTab] = useState<ContentTab>(initialTab)
  const [visibleCount, setVisibleCount] = useState(PAGE_SIZE)
  const [selectedId, setSelectedId] = useState<number | null>(null)

  useEffect(() => {
    const openAll = () => setTab('all')
    window.addEventListener('simedia:open-all', openAll)

    return () => window.removeEventListener('simedia:open-all', openAll)
  }, [])

  const selected = selectedId === null ? null : findPublicationRow(grid, String(selectedId))
  // A draft has no publication, so its account comes from the content's target; without the
  // fallback the dialog header said "Unassigned" while the tile showed the handle.
  const account =
    (selected?.publication &&
      accounts.find((entry) => entry.id === selected.publication?.account_id)) ||
    accounts.find((entry) => entry.id === selected?.content.targets?.[0]?.account_id) ||
    null

  const draftStateLabel = (id: number): string => {
    const pub = grid.publicationsByContent.get(id)?.publication

    if (!pub || pub.state === 'CANCELLED') {
      return 'Draft'
    }

    return STATE_LABEL[pub.state]
  }

  const canEditDraft = (id: number): boolean => {
    const state = grid.publicationsByContent.get(id)?.publication.state

    return state !== 'PENDING' && state !== 'SUBMITTING'
  }

  /** Editing re-opens the create wizard with this draft already filled in. */
  const editDraft = (id: number) => {
    if (!canEditDraft(id)) {
      return
    }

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

    openCreate(id)
  }

  const publishedRows = publishedGridRows(grid.published)

  const draftRows: GridRow[] = grid.drafts.map((content) => ({
    id: content.id,
    title: content.title,
    imageUrl: content.media_url ?? content.targets?.[0]?.preview_url ?? null,
    content,
    stateLabel: draftStateLabel(content.id),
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
  const visiblePublishedOnly = visiblePublished.filter((row) => {
    const entry = grid.published.find((candidate) => candidate.content.id === row.id)

    return entry?.publication.state === 'PUBLISHED'
  })
  const publishedTotalCount = grid.published.filter((entry) => entry.publication.state === 'PUBLISHED').length
  const visibleDraftRows = draftRows.filter((row) =>
    visibleDrafts.some((content) => content.id === row.id)
  )
  const activeTab: ContentTab = tab
  const visibleRows = activeTab === 'drafts' ? visibleDraftRows : visiblePublishedOnly
  const isDraftsTab = activeTab === 'drafts'

  // "Select all" selects every post matching the active filter on this tab, including rows behind `Load more`.
  const selectableIds =
    activeTab === 'drafts'
      ? visibleDraftRows.map((row) => row.id)
      : activeTab === 'published'
        ? visiblePublishedOnly.map((row) => row.id)
        : [...visibleDraftRows.map((row) => row.id), ...visiblePublished.map((row) => row.id)]
  const selectedItems = selectedIds.filter((id) => selectableIds.includes(id))
  const publishedIdSet = new Set(publishedRows.map((row) => row.id))
  const selectedPublishedCount = selectedItems.filter((id) => publishedIdSet.has(id)).length
  const allSelected =
    selectableIds.length > 0 && selectableIds.every((id) => selectedIds.includes(id))

  const changeTab = (next: ContentTab) => {
    setTab(next)
    setVisibleCount(PAGE_SIZE)
    setSelectedIds([])
    lastSelectedId.current = null
  }

  /** A delete is asked about, never assumed: the dialog names the post before anything is sent. */
  const requestDelete = (id: number) => {
    setPendingDelete(
      draftRows.find((row) => row.id === id) ??
        publishedRows.find((row) => row.id === id) ??
        null
    )
  }

  const filterActive =
    filters.accountId !== 'all' || filters.platform !== 'all' || filters.days !== 'all'

  const changeFilters = (next: ContentFiltersState) => {
    setFilters(next)
    setSelectedIds([])
    lastSelectedId.current = null
    setVisibleCount(PAGE_SIZE)
  }

  const toggleSelected = (id: number, event?: MouseEvent<HTMLButtonElement>) => {
    if (event?.shiftKey && lastSelectedId.current !== null) {
      const start = selectableIds.indexOf(lastSelectedId.current)
      const end = selectableIds.indexOf(id)

      if (start !== -1 && end !== -1) {
        const range = selectableIds.slice(Math.min(start, end), Math.max(start, end) + 1)

        setSelectedIds((current) => Array.from(new Set([...current, ...range])))
        lastSelectedId.current = id

        return
      }
    }

    setSelectedIds((current) =>
      current.includes(id) ? current.filter((entry) => entry !== id) : [...current, id]
    )
    lastSelectedId.current = id
  }

  const toggleSelectAll = () => {
    setSelectedIds(allSelected ? [] : selectableIds)
    lastSelectedId.current = null
  }

  const leaveSelecting = () => {
    setSelecting(false)
    setSelectedIds([])
    lastSelectedId.current = null
  }

  useEffect(() => {
    if (!selecting || bulkDelete || pendingDelete !== null) {
      return
    }

    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key === 'Escape') {
        setSelecting(false)
        setSelectedIds([])
        lastSelectedId.current = null
      }
    }

    window.addEventListener('keydown', onKeyDown)

    return () => window.removeEventListener('keydown', onKeyDown)
  }, [selecting, bulkDelete, pendingDelete])

  /**
   * Confirms one deletion or a bulk one. The call answers JSON; the props are reloaded afterwards,
   * so the list can never disagree with what the server kept.
   */
  const confirmDelete = () => {
    const ids = pendingDelete ? [pendingDelete.id] : selectedItems

    setPendingDelete(null)

    deleteContents(ids)
      .then((result) => {
        setSelectedId(null)
        setSelectedIds([])
        setSelecting(false)
        setBulkDelete(false)

        if (result.published_deleted > 0) {
          toast.success(
            `Removed ${result.deleted.length} post${result.deleted.length === 1 ? '' : 's'} from Simedia. Remove live posts on Instagram directly if needed.`
          )
        } else if (result.deleted.length > 0) {
          toast.success(`Deleted ${result.deleted.length} draft${result.deleted.length === 1 ? '' : 's'}.`)
        }

        router.reload({ only: ['contents', 'publications'] })
      })
      .catch((error: Error) => toast.error(error.message))
  }

  const isEmpty = grid.drafts.length === 0 && grid.published.length === 0
  const pendingDeleteIsPublished = pendingDelete !== null && publishedIdSet.has(pendingDelete.id)
  const dialogIncludesPublished = bulkDelete ? selectedPublishedCount > 0 : pendingDeleteIsPublished

  return (
    <AppLayout>
      <div className='flex flex-col gap-6'>
        <SimediaPageHeader
          title={t('Content')}
          description={t('Every draft you are working on and every post already live.')}
        />

        {isEmpty ? (
          <div className='border-border rounded-lg border border-dashed'>
            <SimediaEmptyState
              icon={<FileTextIcon aria-hidden='true' className='size-5' />}
              title={t('Nothing here yet')}
              description={t('New content appears here until you publish it.')}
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
                  <Button type='button' variant='secondary' size='sm' onClick={leaveSelecting}>
                    {t('Done')}
                  </Button>
                ) : (
                  <Button
                    type='button'
                    variant='outline'
                    size='sm'
                    onClick={() => setSelecting(true)}
                  >
                    {t('Select')}
                  </Button>
                )
              }
            />

            {selecting ? (
              <div
                role='region'
                aria-label={t('Bulk content actions')}
                className='bg-popover/95 border-border/80 sticky top-16 z-30 flex flex-wrap items-center gap-2 rounded-xl border px-3 py-2 shadow-md backdrop-blur-md'
              >
                <span className='bg-primary/12 text-foreground inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-medium tabular-nums'>
                  <span className='bg-primary size-1.5 rounded-full' aria-hidden='true' />
                  {selectedItems.length === 0
                    ? t('Select posts')
                    : t('{selected} of {total} selected', { selected: selectedItems.length, total: selectableIds.length })}
                </span>

                <Button
                  type='button'
                  variant='ghost'
                  size='sm'
                  disabled={selectableIds.length === 0}
                  onClick={toggleSelectAll}
                  className='h-8 rounded-full px-3 text-xs'
                >
                  {allSelected ? t('Clear selection') : t('Select all ({count})', { count: selectableIds.length })}
                </Button>

                <div className='ml-auto flex items-center gap-1.5'>
                  <Button
                    type='button'
                    variant='destructive'
                    size='sm'
                    aria-label={t('Delete selected posts')}
                    disabled={selectedItems.length === 0}
                    onClick={() => setBulkDelete(true)}
                    className='h-8 rounded-full px-3.5 text-xs'
                  >
                    <TrashIcon aria-hidden='true' className='size-3.5' />
                    Delete{selectedItems.length > 0 ? ` (${selectedItems.length})` : ''}
                  </Button>

                  <Button
                    type='button'
                    variant='ghost'
                    size='icon-sm'
                    aria-label={t('Exit selection mode')}
                    onClick={leaveSelecting}
                    className='text-muted-foreground hover:text-foreground size-8 rounded-full'
                  >
                    <XIcon aria-hidden='true' className='size-4' />
                  </Button>
                </div>
              </div>
            ) : null}

            <ContentTabs
              value={activeTab}
              counts={{
                all: grid.published.length + grid.drafts.length,
                published: publishedTotalCount,
                drafts: grid.drafts.length
              }}
              onChange={changeTab}
            />

            {activeTab === 'all' ? (
              <>
                <DraftStrip
                  contents={visibleDrafts}
                  accounts={accounts}
                  onOpen={setSelectedId}
                  onEdit={editDraft}
                  canEdit={canEditDraft}
                  stateLabelFor={draftStateLabel}
                  onDelete={requestDelete}
                  selectable={selecting}
                  selectedIds={selectedIds}
                  onSelect={toggleSelected}
                />
                <ContentGrid
                  rows={visiblePublished}
                  visibleCount={visibleCount}
                  onOpen={setSelectedId}
                  onDelete={selecting ? undefined : requestDelete}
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
                canEdit={isDraftsTab ? canEditDraft : undefined}
                onDelete={selecting ? undefined : requestDelete}
                selectable={selecting}
                selectedIds={selectedIds}
                onSelect={toggleSelected}
                heading={activeTab === 'drafts' ? t('Drafts') : t('Published')}
                hideHeading={selecting}
                emptyTitle={activeTab === 'drafts' ? t('No drafts yet') : undefined}
                emptyDescription={
                  activeTab === 'drafts' ? t('New drafts wait here until you publish them.') : undefined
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
                  {t('Load more')}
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
                ? t('Delete {count} posts?', { count: selectedItems.length })
                : pendingDeleteIsPublished
                  ? t('Delete this published post?')
                  : t('Delete this draft?')}
            </DialogTitle>
            <DialogDescription className='text-muted-foreground -mt-3 text-sm'>
              {bulkDelete
                ? t('The selected {count} posts are removed from Simedia.', { count: selectedItems.length })
                : pendingDelete
                  ? `"${pendingDelete.title}" is removed from Simedia.`
                  : ''}{' '}
              {t('It cannot be undone.')}
            </DialogDescription>

            {dialogIncludesPublished ? (
              <p className='bg-muted/60 text-muted-foreground rounded-lg border px-3 py-2 text-xs leading-relaxed'>
                {t('Instagram\'s official API does not allow deleting live posts remotely. Removing a published post deletes it from Simedia only — delete it directly in the Instagram app or Meta Business Suite if needed.')}
              </p>
            ) : null}

            <div className='flex justify-end gap-2'>
              <Button
                type='button'
                variant='outline'
                onClick={() => {
                  setPendingDelete(null)
                  setBulkDelete(false)
                }}
              >
                {bulkDelete ? t('Keep posts') : t('Keep post')}
              </Button>
              <Button type='button' variant='destructive' onClick={confirmDelete}>
                {bulkDelete
                  ? t('Delete {count} posts', { count: selectedItems.length })
                  : t('Delete post')}
              </Button>
            </div>
          </DialogContent>
        </Dialog>
      </div>
    </AppLayout>
  )
}

export default Content
