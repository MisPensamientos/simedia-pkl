import type { MouseEvent } from 'react'

import { PaperPlaneTiltIcon } from '@phosphor-icons/react'

import MediaTile from '@/components/simedia/content/MediaTile'
import ContentPreview from '@/components/simedia/content/ContentPreview'
import { useLocale } from '@/components/LocaleProvider'
import { SimediaEmptyState } from '@/components/simedia/SimediaUi'
import { cn } from '@/lib/utils'
import type { GridRow } from '@/lib/content-grid'

/**
 * One uniform 4:5 grid for all three tab sources. No height and no `overflow-y`: the grid scrolls
 * with the page.
 *
 * The heading and the empty copy are props because the Drafts tab renders this same grid; the
 * defaults keep the Published tab's wording.
 *
 * shortcut: loading and error states are unreachable without the API, add them with the fetch.
 */
export const ContentGrid = ({
  rows,
  visibleCount,
  onOpen,
  onEdit,
  canEdit,
  onDelete,
  selectable = false,
  selectedIds = [],
  onSelect,
  heading = 'Published',
  hideHeading = false,
  emptyTitle = 'Nothing published yet',
  emptyDescription = 'Publish a draft and it appears here, newest first.'
}: {
  rows: GridRow[]
  visibleCount: number
  onOpen: (id: number) => void
  /** Drafts only; the Published grid leaves them undefined. */
  onEdit?: (id: number) => void
  canEdit?: (id: number) => boolean
  onDelete?: (id: number) => void
  /** Bulk selection is on; every row gets a circular check indicator and breathing room. */
  selectable?: boolean
  selectedIds?: number[]
  onSelect?: (id: number, event: MouseEvent<HTMLButtonElement>) => void
  heading?: string
  hideHeading?: boolean
  emptyTitle?: string
  emptyDescription?: string
}) => {
  const { tText } = useLocale()
  // When only a few items exist, keep them at normal 1-column card width using a fixed-column grid
  // instead of stretching them across the whole page; once more items arrive, switch to the
  // aspect-preserving masonry columns layout.
  const visible = rows.slice(0, visibleCount)
  const useFixedGrid = visible.length <= 4
  const listLayout = useFixedGrid
    ? 'grid grid-cols-2 md:grid-cols-3 xl:grid-cols-4 items-start'
    : 'columns-2 md:columns-3 xl:columns-4'

  // Derived from the heading so a second grid on the same page cannot duplicate the id.
  const headingId = `content-grid-${heading.toLowerCase().replace(/[^a-z0-9]+/g, '-')}`

  return (
    <section className='flex flex-col gap-3' aria-labelledby={hideHeading ? undefined : headingId} aria-label={hideHeading ? heading : undefined}>
      {!hideHeading ? (
        <div className='flex items-baseline justify-between gap-3'>
          <h2 id={headingId} className='font-heading text-lg font-medium'>
            {tText(heading)}
          </h2>
        </div>
      ) : null}

      {rows.length === 0 ? (
        <SimediaEmptyState
          icon={<PaperPlaneTiltIcon aria-hidden='true' className='size-5' />}
          title={tText(emptyTitle)}
          description={tText(emptyDescription)}
        />
      ) : (
        <ul className={cn(selectable ? 'gap-3' : 'gap-0', listLayout)}>
          {visible.map((row) => {
            const aspect = row.content?.aspect ?? '4/5'
            const isSelected = selectedIds.includes(row.id)

            return (
            <li key={row.id} className={cn('min-w-0 break-inside-avoid', !useFixedGrid && (selectable ? 'mb-3' : 'mb-0'))}>
              <MediaTile
                title={row.title}
                imageUrl={row.imageUrl}
                preview={row.content ? <ContentPreview content={row.content} handle={row.meta === 'Unassigned' ? null : row.meta} className='h-full! w-full!' /> : undefined}
                aspectClass={aspect === '1/1' ? 'aspect-[1/1]' : aspect === '9/16' ? 'aspect-[9/16]' : 'aspect-[4/5]'}
                bare={!selectable}
                stateLabel={row.stateLabel}
                time={row.time}
                meta={row.meta}
                platform={row.platform}
                slideCount={row.slideCount}
                isReel={row.content?.content_type === 'Reels'}
                stats={row.stats}
                onOpen={() => onOpen(row.id)}
                onEdit={selectable ? undefined : onEdit && (canEdit === undefined || canEdit(row.id)) ? () => onEdit(row.id) : undefined}
                onDelete={selectable ? undefined : onDelete ? () => onDelete(row.id) : undefined}
                selectable={selectable}
                selected={isSelected}
                dimmed={selectable && selectedIds.length > 0 && !isSelected}
                onSelect={onSelect ? (event) => onSelect(row.id, event) : undefined}
              />
            </li>
            )
          })}
        </ul>
      )}
    </section>
  )
}

export default ContentGrid
