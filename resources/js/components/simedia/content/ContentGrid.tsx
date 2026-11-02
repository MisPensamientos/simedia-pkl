import { PaperPlaneTiltIcon } from '@phosphor-icons/react'

import MediaTile from '@/components/simedia/content/MediaTile'
import { SimediaEmptyState } from '@/components/simedia/SimediaUi'
import type { GridRow } from '@/lib/content-grid'

/**
 * One uniform 4:5 grid for all three tab sources. No height and no `overflow-y`: the grid scrolls
 * with the page.
 *
 * shortcut: loading and error states are unreachable without the API, add them with the fetch.
 */
export const ContentGrid = ({
  rows,
  visibleCount,
  onOpen
}: {
  rows: GridRow[]
  visibleCount: number
  onOpen: (id: number) => void
}) => (
  <section className='flex flex-col gap-3' aria-labelledby='published-heading'>
    <div className='flex items-baseline justify-between gap-3'>
      <h2 id='published-heading' className='font-heading text-lg font-medium'>
        Published
      </h2>
      <span className='text-muted-foreground text-sm tabular-nums'>{rows.length}</span>
    </div>

    {rows.length === 0 ? (
      <SimediaEmptyState
        icon={<PaperPlaneTiltIcon aria-hidden='true' className='size-5' />}
        title='Nothing published yet'
        description='Publish a draft and it appears here, newest first.'
      />
    ) : (
      <ul className='grid grid-cols-2 gap-3 md:grid-cols-4'>
        {rows.slice(0, visibleCount).map((row) => (
          <li key={row.id} className='min-w-0'>
            <MediaTile
              title={row.title}
              imageUrl={row.imageUrl}
              stateLabel={row.stateLabel}
              time={row.time}
              meta={row.meta}
              onOpen={() => onOpen(row.id)}
            />
          </li>
        ))}
      </ul>
    )}
  </section>
)

export default ContentGrid
