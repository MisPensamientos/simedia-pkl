import { PaperPlaneTiltIcon } from '@phosphor-icons/react'

import { SimediaEmptyState } from '@/components/simedia/SimediaUi'
import { Badge } from '@/components/ui/badge'
import { STATE_LABEL, publishedAt, type PublishedRow } from '@/lib/content-grid'
import { relativeTime } from '@/lib/relative-time'

/**
 * The last few posts that went out, and the fastest way into one.
 *
 * A row is a button so the keyboard reaches it, and it opens the same detail dialog the Content
 * page opens — the Dashboard does not own a second detail view.
 *
 * No metrics: performance lives on Analytics, and repeating it here would make two pages compete.
 *
 * shortcut: loading and error states are unreachable without the API, add them with the fetch.
 */
export const RecentPublications = ({
  rows,
  onOpen
}: {
  rows: PublishedRow[]
  onOpen: (id: number) => void
}) => (
  <section className='flex flex-col gap-3' aria-labelledby='recent-publications'>
    <h2 id='recent-publications' className='font-heading text-lg font-medium'>
      Recent publications
    </h2>

    {rows.length === 0 ? (
      <SimediaEmptyState
        icon={<PaperPlaneTiltIcon aria-hidden='true' className='size-5' />}
        title='Nothing published yet'
        description='Publish a post and it appears here, newest first.'
      />
    ) : (
      <ul className='border-border divide-border divide-y overflow-hidden rounded-lg border'>
        {rows.map((row) => {
          const at = publishedAt(row.publication)
          const time = at !== null ? relativeTime(at) : ''
          const stateLabel = STATE_LABEL[row.publication.state]

          return (
            <li key={row.content.id}>
              <button
                type='button'
                aria-haspopup='dialog'
                aria-label={[row.content.title, stateLabel, time].filter(Boolean).join(', ')}
                onClick={() => onOpen(row.content.id)}
                className='hover:bg-muted/50 focus-visible:ring-ring flex w-full items-center gap-3 px-3 py-2.5 text-left focus-visible:ring-2 focus-visible:outline-none'
              >
                <span className='min-w-0 flex-1 truncate text-sm'>{row.content.title}</span>

                <Badge variant={row.publication.state === 'FAILED' ? 'destructive' : 'secondary'}>
                  {stateLabel}
                </Badge>

                <span className='text-muted-foreground w-20 shrink-0 text-right text-xs tabular-nums'>
                  {time}
                </span>
              </button>
            </li>
          )
        })}
      </ul>
    )}
  </section>
)

export default RecentPublications
