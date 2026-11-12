import { useRef, useState } from 'react'

import { PaperPlaneTiltIcon } from '@phosphor-icons/react'

import MediaTile from '@/components/simedia/content/MediaTile'
import ContentPreview from '@/components/simedia/content/ContentPreview'
import { SimediaEmptyState } from '@/components/simedia/SimediaUi'
import { slideUrls } from '@/lib/content-grid'
import { cn } from '@/lib/utils'
import type { Content } from '@/types/narvia-types'
import { relativeTime } from '@/lib/relative-time'

/**
 * A strip because there are many drafts and few matter right now: a stack would push the feed down.
 *
 * `meta` is the title here, while the Drafts tab passes the account handle: the strip is scanned
 * for the draft itself, the full grid for the account it belongs to.
 *
 * The scrollbar is hidden, so the strip fades its right edge while there is more to reach — the
 * only cue that the row continues. The fade drops away at the end so a finished strip reads as
 * finished.
 *
 * shortcut: loading and error states are unreachable without the API, add them with the fetch.
 */
export const DraftStrip = ({
  contents,
  onOpen,
  onEdit,
  onDelete,
  selectable = false,
  selectedIds = [],
  onSelect
}: {
  contents: Content[]
  onOpen: (id: number) => void
  onEdit?: (id: number) => void
  onDelete?: (id: number) => void
  selectable?: boolean
  selectedIds?: number[]
  onSelect?: (id: number) => void
}) => {
  const [hasMore, setHasMore] = useState(true)
  const listRef = useRef<HTMLUListElement>(null)

  const syncEdge = (element: HTMLUListElement) => {
    setHasMore(element.scrollLeft + element.clientWidth < element.scrollWidth - 1)
  }

  return (
    <section className='flex flex-col gap-3' aria-labelledby='drafts-heading'>
      <div className='flex items-baseline justify-between gap-3'>
        <h2 id='drafts-heading' className='font-heading text-lg font-medium'>
          Drafts
        </h2>
      </div>

      {contents.length === 0 ? (
        <SimediaEmptyState
          icon={<PaperPlaneTiltIcon aria-hidden='true' className='size-5' />}
          title='No drafts yet'
          description='Create content and it waits here until you publish it.'
        />
      ) : (
        <ul
          ref={(element) => {
            listRef.current = element

            if (element) {
              syncEdge(element)
            }
          }}
          onScroll={(event) => syncEdge(event.currentTarget)}
          className={cn(
            'no-scrollbar -mx-1 flex scroll-pl-1 snap-x snap-mandatory gap-3 overflow-x-auto px-1 py-1',
            hasMore ? 'edge-fade' : 'edge-fade-none'
          )}
        >
          {contents.map((content) => (
            <li key={content.id} className='w-[212px] shrink-0 snap-start'>
              <MediaTile
                title={content.title}
                imageUrl={content.media_url ?? content.targets?.[0]?.preview_url ?? null}
                // The post as it will look, not the source photo: the account's template with this
                // content's own copy.
                preview={<ContentPreview content={content} className='h-full! w-full!' />}
                stateLabel='Draft'
                time={content.updated_at ? relativeTime(content.updated_at) : ''}
                meta={content.title}
                slideCount={slideUrls(content).length}
                isReel={content.content_type === 'Reels'}
                onOpen={() => onOpen(content.id)}
                onEdit={selectable ? undefined : onEdit ? () => onEdit(content.id) : undefined}
                onDelete={selectable ? undefined : onDelete ? () => onDelete(content.id) : undefined}
                selectable={selectable}
                selected={selectedIds.includes(content.id)}
                onSelect={onSelect ? () => onSelect(content.id) : undefined}
              />
            </li>
          ))}
        </ul>
      )}
    </section>
  )
}

export default DraftStrip
