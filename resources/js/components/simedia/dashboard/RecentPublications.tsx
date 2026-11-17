import { PaperPlaneTiltIcon } from '@phosphor-icons/react'

import { CarouselCards, type RailItem } from '@/components/kokonutui/carousel-cards'
import { ContentPreview } from '@/components/simedia/content/ContentPreview'
import { ContentStatusIcon } from '@/components/simedia/content/ContentStatusIcon'
import { SimediaEmptyState } from '@/components/simedia/SimediaUi'
import { STATE_LABEL, publishedAt, type PublishedRow } from '@/lib/content-grid'
import { relativeTime } from '@/lib/relative-time'

/**
 * The last few posts that went out, as the same rail the operator can flick through on the
 * Dashboard. Selecting a card opens the shared detail dialog; this component owns no second view.
 */
export const RecentPublications = ({
  rows,
  onOpen
}: {
  rows: PublishedRow[]
  onOpen: (id: number) => void
}) => {
  if (rows.length === 0) {
    return (
      <section className='flex flex-col gap-3' aria-labelledby='recent-publications'>
        <h2 id='recent-publications' className='font-heading text-lg font-medium'>
          Recent publications
        </h2>
        <SimediaEmptyState
          icon={<PaperPlaneTiltIcon aria-hidden='true' className='size-5' />}
          title='Nothing published yet'
          description='Publish a post and it appears here, newest first.'
        />
      </section>
    )
  }

  const items: RailItem[] = rows.map((row) => {
    const at = publishedAt(row.publication)
    return {
      id: String(row.content.id),
      title: row.content.title,
      preview: <ContentPreview content={row.content} handle={row.account?.handle ?? null} className='h-full! w-full!' />,
      location: row.account?.handle ?? 'Unassigned',
      badge: <ContentStatusIcon state={STATE_LABEL[row.publication.state]} />,
      dates: at === null ? undefined : relativeTime(at)
    }
  })

  return (
    <CarouselCards
      items={items}
      title='Recent publications'
      eyebrow='Latest posts'
      onSelect={(item) => onOpen(Number(item.id))}
      className='py-0'
    />
  )
}

export default RecentPublications
