import { useEffect, useRef, useState, type MouseEvent } from 'react'

import { useLocale } from '@/components/LocaleProvider'
import { PaperPlaneTiltIcon } from '@phosphor-icons/react'

import CarouselArrow from '@/components/simedia/CarouselArrow'
import MediaTile from '@/components/simedia/content/MediaTile'
import ContentPreview from '@/components/simedia/content/ContentPreview'
import { SimediaEmptyState } from '@/components/simedia/SimediaUi'
import { slideUrls } from '@/lib/content-grid'
import type { Content, InstagramAccount } from '@/types/narvia-types'
import { relativeTime } from '@/lib/relative-time'

/** The strip's edge fade: opaque gate, then a soft ramp; a finished side gets no ramp. */
const FADE_GATE = 32
const FADE_RAMP = 64

const edgeMask = (atStart: boolean, atEnd: boolean): string => {
  const inner = FADE_GATE + FADE_RAMP
  const stops: string[] = ['black 0']

  if (!atStart) {
    stops.push('transparent 0', `black ${FADE_GATE}px`)
  }

  stops.push(`black calc(100% - ${inner}px)`)

  if (!atEnd) {
    stops.push(`black calc(100% - ${FADE_GATE}px)`, 'transparent 100%')
  }

  return `linear-gradient(to right, ${stops.join(', ')})`
}

/**
 * A strip because there are many drafts and few matter right now: a stack would push the feed down.
 *
 * `meta` is the title here, while the Drafts tab passes the account handle: the strip is scanned
 * for the draft itself, the full grid for the account it belongs to.
 *
 * The scrollbar is hidden, so the strip fades the edge that still has cards behind it and shows a
 * chevron there; both disappear at the ends so a finished strip reads as finished.
 *
 * shortcut: loading and error states are unreachable without the API, add them with the fetch.
 */
export const DraftStrip = ({
  contents,
  accounts,
  onOpen,
  onEdit,
  canEdit,
  stateLabelFor,
  onDelete,
  selectable = false,
  selectedIds = [],
  onSelect
}: {
  contents: Content[]
  accounts: InstagramAccount[]
  onOpen: (id: number) => void
  onEdit?: (id: number) => void
  canEdit?: (id: number) => boolean
  stateLabelFor?: (id: number) => string
  onDelete?: (id: number) => void
  selectable?: boolean
  selectedIds?: number[]
  onSelect?: (id: number, event: MouseEvent<HTMLButtonElement>) => void
}) => {
  const { t } = useLocale()
  const [atStart, setAtStart] = useState(true)
  const [atEnd, setAtEnd] = useState(false)
  const listRef = useRef<HTMLUListElement>(null)

  const syncEdges = (element: HTMLUListElement) => {
    const max = element.scrollWidth - element.clientWidth

    setAtStart(element.scrollLeft <= 1)
    setAtEnd(element.scrollLeft >= max - 1)
  }

  /** One card per press: the snap point decides where it lands. */
  const nudge = (direction: 1 | -1) => {
    const element = listRef.current
    const card = element?.querySelector('li')

    if (!element || !card) {
      return
    }

    element.scrollBy({ left: direction * (card.getBoundingClientRect().width + 12), behavior: 'smooth' })
  }

  // A shorter list can leave the strip already at its end; re-read the edges after the data changes.
  useEffect(() => {
    if (listRef.current) {
      syncEdges(listRef.current)
    }
  }, [contents.length])

  return (
    <section className='flex flex-col gap-3' aria-labelledby='drafts-heading'>
      <div className='flex items-baseline justify-between gap-3'>
        <h2 id='drafts-heading' className='font-heading text-lg font-medium'>
          {t('Drafts')}
        </h2>
      </div>

      {contents.length === 0 ? (
        <SimediaEmptyState
          icon={<PaperPlaneTiltIcon aria-hidden='true' className='size-5' />}
          title={t('No drafts yet')}
          description={t('Create content and it waits here until you publish it.')}
        />
      ) : (
        <div className='relative -mx-1'>
          <ul
            ref={(element) => {
              listRef.current = element

              if (element) {
                syncEdges(element)
              }
            }}
            onScroll={(event) => syncEdges(event.currentTarget)}
            style={{ '--strip-mask': edgeMask(atStart, atEnd) } as React.CSSProperties}
            className='no-scrollbar flex scroll-pl-1 snap-x snap-mandatory gap-3 overflow-x-auto px-1 py-1 [mask-image:var(--strip-mask)] [-webkit-mask-image:var(--strip-mask)]'
          >
          {contents.map((content) => {
            const handle = accounts.find((entry) => entry.id === content.targets?.[0]?.account_id)?.handle ?? null

            return (
            <li key={content.id} className='w-[168px] shrink-0 snap-start sm:w-[212px]'>
              <MediaTile
                title={content.title}
                imageUrl={content.media_url ?? content.targets?.[0]?.preview_url ?? null}
                // The post as it will look, not the source photo: the account's template with this
                // content's own copy.
                preview={<ContentPreview content={content} handle={handle} className='h-full! w-full!' />}
                stateLabel={stateLabelFor ? stateLabelFor(content.id) : 'Draft'}
                time={content.updated_at ? relativeTime(content.updated_at) : ''}
                meta={content.title}
                slideCount={slideUrls(content).length}
                isReel={content.content_type === 'Reels'}
                onOpen={() => onOpen(content.id)}
                onEdit={selectable ? undefined : onEdit && (canEdit === undefined || canEdit(content.id)) ? () => onEdit(content.id) : undefined}
                onDelete={selectable ? undefined : onDelete ? () => onDelete(content.id) : undefined}
                selectable={selectable}
                selected={selectedIds.includes(content.id)}
                dimmed={selectable && selectedIds.length > 0 && !selectedIds.includes(content.id)}
                onSelect={onSelect ? (event) => onSelect(content.id, event) : undefined}
              />
            </li>
            )
          })}
          </ul>

          {/* The same chevrons the reference strip uses: outside the masked box so they never
              fade, and hidden at the end they would only repeat the edge cue. A phone keeps the
              swipe; the arrows are desktop-only. */}
          <CarouselArrow
            direction='left'
            label={t('Previous drafts')}
            variant='compact'
            disabled={atStart}
            onClick={() => nudge(-1)}
            className='hidden md:flex'
          />

          <CarouselArrow
            direction='right'
            label={t('More drafts')}
            variant='compact'
            disabled={atEnd}
            onClick={() => nudge(1)}
            className='hidden md:flex'
          />
        </div>
      )}
    </section>
  )
}

export default DraftStrip
