import { Link } from '@inertiajs/react'
import { ImageSquareIcon, PaperPlaneTiltIcon } from '@phosphor-icons/react'

import { SimediaEmptyState } from '@/components/simedia/SimediaUi'
import type { PublishedRow } from '@/lib/publication-grid'
import { relativeTime } from '@/lib/relative-time'
import { cn } from '@/lib/utils'
import type { PublicationState } from '@/types/narvia-types'

/** The newest post is the one worth a bigger picture; the rest are single cells. */
const STATE_LABEL: Record<PublicationState, string> = {
  PUBLISHED: 'Published',
  PENDING: 'Pending',
  SUBMITTING: 'Sending',
  FAILED: 'Failed',
  UNKNOWN: 'Unknown',
  CANCELLED: 'Cancelled'
}

/**
 * Geometry: every tile is `aspect-square` and nothing else imposes a height, so a single cell is
 * 279×279 at `max-w-6xl` and the 2×2 tile is 570×570 — the square forces the 279px row tracks the
 * plan assumed. Five rows fill two full rows of four cell units, so no dense flow is needed.
 *
 * shortcut: loading and error states are unreachable without the API, add them with the fetch.
 */
export const PublicationBento = ({ rows }: { rows: PublishedRow[] }) => (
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
        {rows.map((row, index) => {
          const large = index === 0
          const imageUrl = row.content.media_url ?? row.content.targets?.[0]?.preview_url
          const caption =
            row.content.versions?.find((version) => version.id === row.content.selected_version_id)?.caption ?? ''
          const publishedAt = row.publication.updated_at ?? row.content.updated_at
          const stateLabel = STATE_LABEL[row.publication.state]
          const publishedAgo = publishedAt ? relativeTime(publishedAt) : ''

          return (
            <li
              key={row.content.id}
              className={cn('aspect-square min-w-0', large && 'col-span-2 md:col-span-2 md:row-span-2')}
            >
              <Link
                href={`/simedia/content/${row.content.id}`}
                aria-label={[row.content.title, stateLabel, publishedAgo].filter(Boolean).join(', ')}
                className='relative flex h-full min-h-0 flex-col overflow-hidden rounded-xl bg-card ring-1 ring-foreground/10 transition-[box-shadow] hover:ring-ring/60 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none'
              >
                <span className='bg-muted relative min-h-0 flex-1'>
                  {imageUrl ? (
                    <img src={imageUrl} alt='' className='absolute inset-0 h-full w-full object-cover' />
                  ) : (
                    <span className='text-muted-foreground absolute inset-0 flex items-center justify-center'>
                      <ImageSquareIcon aria-hidden='true' className='size-6' />
                    </span>
                  )}
                </span>

                <span className='border-border flex flex-col gap-1 border-t px-3 py-2.5'>
                  <span className='flex items-center justify-between gap-2'>
                    <span className='text-foreground truncate text-sm font-medium'>
                      {row.account?.handle ?? 'Unassigned'}
                    </span>
                    <span className='inline-flex shrink-0 items-center gap-1.5 text-xs'>
                      <span
                        className={cn(
                          'size-1.5 rounded-full',
                          row.publication.state === 'PUBLISHED' ? 'bg-brand' : 'bg-muted-foreground'
                        )}
                      />
                      {stateLabel}
                    </span>
                  </span>

                  {large && <span className='text-muted-foreground line-clamp-2 text-xs'>{caption}</span>}

                  <span className='text-muted-foreground text-xs'>{publishedAgo || null}</span>
                </span>
              </Link>
            </li>
          )
        })}
      </ul>
    )}
  </section>
)

export default PublicationBento
