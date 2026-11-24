import { PaperPlaneTiltIcon } from '@phosphor-icons/react'

import { useLocale } from '@/components/LocaleProvider'

import ContentPreview from '@/components/simedia/content/ContentPreview'
import MediaTile from '@/components/simedia/content/MediaTile'
import { SimediaEmptyState } from '@/components/simedia/SimediaUi'
import { Button } from '@/components/ui/button'
import { publishedGridRows, type PublishedRow } from '@/lib/content-grid'

const RECENT_PREVIEWS = 5

/**
 * The five newest published posts, drawn with the same MediaTile as the Content grid.
 *
 * The Dashboard snapshot already caps the list; the grid makes the posts comparable at a glance,
 * and Read more hands the rest of the archive to the Content page.
 */
export const RecentPublications = ({
  rows,
  onOpen
}: {
  rows: PublishedRow[]
  onOpen: (id: number) => void
}) => {
  const { t } = useLocale()

  if (rows.length === 0) {
    return (
      <section className='flex flex-col gap-3' aria-labelledby='recent-publications'>
        <h2 id='recent-publications' className='font-heading text-lg font-medium'>{t('Recent publications')}</h2>
        <SimediaEmptyState
          icon={<PaperPlaneTiltIcon aria-hidden='true' className='size-5' />}
          title={t('Nothing published yet')}
          description={t('Publish a post and it appears here, newest first.')}
        />
      </section>
    )
  }

  const previews = publishedGridRows(rows).slice(0, RECENT_PREVIEWS)

  return (
    <section className='flex flex-col gap-3' aria-labelledby='recent-publications'>
      <div className='flex items-baseline justify-between gap-3'>
        <div className='flex flex-col gap-0.5'>
          <p className='text-muted-foreground text-xs'>{t('Latest posts')}</p>
          <h2 id='recent-publications' className='font-heading text-lg font-medium'>{t('Recent publications')}</h2>
        </div>
      </div>

      <ul className='grid grid-cols-1 gap-3 sm:grid-cols-2 md:grid-cols-3 xl:grid-cols-5'>
        {previews.map((row) => (
          <li key={row.id} className='min-w-0'>
            <MediaTile
              title={row.title}
              imageUrl={row.imageUrl}
              preview={row.content ? <ContentPreview content={row.content} handle={row.meta === 'Unassigned' ? null : row.meta} className='h-full! w-full!' /> : undefined}
              aspectClass={row.content?.aspect === '1/1' ? 'aspect-[1/1]' : row.content?.aspect === '9/16' ? 'aspect-[9/16]' : 'aspect-[4/5]'}
              stateLabel={row.stateLabel}
              time={row.time}
              meta={row.meta}
              platform={row.platform}
              slideCount={row.slideCount}
              isReel={row.content?.content_type === 'Reels'}
              onOpen={() => onOpen(row.id)}
              bare
            />
          </li>
        ))}
      </ul>

      <div className='flex justify-center'>
        <Button variant='outline' size='sm' nativeButton={false} render={<a href='/simedia/content' />}>
          {t('Read more')}
        </Button>
      </div>
    </section>
  )
}

export default RecentPublications
