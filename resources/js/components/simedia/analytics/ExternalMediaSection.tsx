import { useState } from 'react'

import {
  ChatCircleIcon,
  EyeIcon,
  HeartIcon,
  ImageSquareIcon,
  InstagramLogoIcon,
  PlayIcon,
  StackIcon
} from '@phosphor-icons/react'

import { useLocale } from '@/components/LocaleProvider'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogHeader,
  DialogTitle
} from '@/components/ui/dialog'
import { ScrollArea } from '@/components/ui/scroll-area'
import { formatCount } from '@/lib/analytics'
import { relativeTime } from '@/lib/relative-time'
import type { ExternalInstagramMedia } from '@/types/narvia-types'

const mediaTypeLabel = (item: ExternalInstagramMedia): string => {
  if (item.media_product_type === 'REELS' || item.media_type === 'VIDEO') {
    return 'Reel'
  }

  if (item.media_type === 'CAROUSEL_ALBUM') {
    return 'Carousel'
  }

  return 'Post'
}

const previewSrc = (item: ExternalInstagramMedia): string | null =>
  item.thumbnail_url ?? (item.media_type === 'VIDEO' ? null : item.media_url)

const ExternalMediaCard = ({
  item,
  handle,
  onSelect
}: {
  item: ExternalInstagramMedia
  handle: string
  onSelect: () => void
}) => {
  const { t, tText } = useLocale()
  const [imageFailed, setImageFailed] = useState(false)
  const src = previewSrc(item)
  const typeLabel = mediaTypeLabel(item)
  const isReel = typeLabel === 'Reel'
  const isCarousel = typeLabel === 'Carousel'
  const title = item.caption?.trim() || t('Instagram post')

  return (
    <button
      type='button'
      onClick={onSelect}
      className='group border-border bg-card hover:border-foreground/25 focus-visible:ring-ring flex flex-col overflow-hidden rounded-xl border text-left transition-colors focus-visible:ring-2 focus-visible:outline-none'
    >
      <div className='bg-muted relative aspect-[4/5] w-full overflow-hidden'>
        {src && !imageFailed ? (
          <img
            src={src}
            alt=''
            loading='lazy'
            decoding='async'
            referrerPolicy='no-referrer'
            onError={() => setImageFailed(true)}
            className='size-full object-cover transition-transform duration-300 group-hover:scale-[1.02]'
          />
        ) : (
          <div className='text-muted-foreground flex size-full flex-col items-center justify-center gap-1.5'>
            {isReel ? (
              <PlayIcon aria-hidden='true' className='size-7' />
            ) : (
              <ImageSquareIcon aria-hidden='true' className='size-7' />
            )}
            <span className='text-[11px]'>{tText(typeLabel)}</span>
          </div>
        )}

        <span className='bg-background/90 text-foreground absolute top-2 left-2 inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-medium backdrop-blur'>
          <InstagramLogoIcon aria-hidden='true' className='size-3' />
          Instagram
        </span>

        {isReel || isCarousel ? (
          <span className='bg-foreground/70 text-background absolute top-2 right-2 inline-flex size-6 items-center justify-center rounded-full backdrop-blur'>
            {isReel ? (
              <PlayIcon aria-hidden='true' className='size-3.5' weight='fill' />
            ) : (
              <StackIcon aria-hidden='true' className='size-3.5' weight='bold' />
            )}
          </span>
        ) : null}
      </div>

      <div className='flex flex-1 flex-col gap-2 p-3'>
        <p className='text-foreground line-clamp-2 text-xs leading-snug font-medium'>{title}</p>

        <div className='text-muted-foreground mt-auto flex items-center justify-between gap-2 text-[11px]'>
          <span className='truncate'>@{handle}</span>
          {item.published_at ? <span className='shrink-0 tabular-nums'>{relativeTime(item.published_at)}</span> : null}
        </div>

        <div className='border-border text-muted-foreground flex items-center gap-3 border-t pt-2 text-[11px] tabular-nums'>
          <span className='inline-flex items-center gap-1' title={t('Views')}>
            <EyeIcon aria-hidden='true' className='size-3.5' />
            {formatCount(item.views)}
          </span>
          <span className='inline-flex items-center gap-1' title={t('Likes')}>
            <HeartIcon aria-hidden='true' className='size-3.5' />
            {formatCount(item.likes)}
          </span>
          <span className='inline-flex items-center gap-1' title={t('Comments')}>
            <ChatCircleIcon aria-hidden='true' className='size-3.5' />
            {formatCount(item.comments)}
          </span>
        </div>
      </div>
    </button>
  )
}

export const ExternalMediaGrid = ({
  items,
  handleByAccountId,
  heading
}: {
  items: ExternalInstagramMedia[]
  handleByAccountId: Map<string, string>
  heading?: string
}) => {
  const { t, tText } = useLocale()
  const [selected, setSelected] = useState<ExternalInstagramMedia | null>(null)
  const [modalImgFailed, setModalImgFailed] = useState(false)

  if (items.length === 0) {
    return null
  }

  const selectedSrc = selected ? previewSrc(selected) : null
  const selectedHandle = selected ? (handleByAccountId.get(selected.account_id) ?? 'instagram') : ''

  return (
    <section className='flex flex-col gap-3'>
      {heading ? (
        <h2 className='text-foreground text-sm font-semibold'>{heading}</h2>
      ) : null}

      <div className='grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4'>
        {items.map((item) => (
          <ExternalMediaCard
            key={item.id}
            item={item}
            handle={handleByAccountId.get(item.account_id) ?? 'instagram'}
            onSelect={() => {
              setModalImgFailed(false)
              setSelected(item)
            }}
          />
        ))}
      </div>

      <Dialog open={selected !== null} onOpenChange={(open) => !open && setSelected(null)}>
        <DialogContent className='flex! h-[min(46rem,88svh)] max-h-[88svh] flex-col gap-0 overflow-hidden p-0 sm:max-w-lg'>
          {selected ? (
            <>
              <DialogHeader className='border-border shrink-0 border-b px-5 py-4 pr-12'>
                <div className='flex flex-wrap items-center gap-2'>
                  <DialogTitle className='text-base font-semibold'>@{selectedHandle}</DialogTitle>
                  <Badge variant='outline' className='gap-1 text-xs font-normal'>
                    <InstagramLogoIcon aria-hidden='true' className='size-3' />
                    {tText(mediaTypeLabel(selected))}
                  </Badge>
                  <Badge variant='secondary' className='text-xs font-normal'>
                    {t('Synced from Instagram')}
                  </Badge>
                </div>
                <DialogDescription className='text-xs'>
                  {selected.published_at ? relativeTime(selected.published_at) : t('Published on Instagram')}
                </DialogDescription>
              </DialogHeader>

              <ScrollArea className='min-h-0 flex-1 overflow-hidden'>
                <div className='flex flex-col gap-4 p-5'>
                  {selectedSrc && !modalImgFailed ? (
                    <div className='bg-muted mx-auto aspect-[4/5] w-full max-w-xs overflow-hidden rounded-lg'>
                      <img
                        src={selectedSrc}
                        alt=''
                        decoding='async'
                        referrerPolicy='no-referrer'
                        onError={() => setModalImgFailed(true)}
                        className='size-full object-cover'
                      />
                    </div>
                  ) : null}

                  <dl className='bg-muted/50 grid grid-cols-3 gap-3 rounded-lg p-3'>
                    {[
                      { label: 'Views', value: selected.views },
                      { label: 'Reach', value: selected.reach },
                      { label: 'Likes', value: selected.likes },
                      { label: 'Comments', value: selected.comments },
                      { label: 'Saved', value: selected.saved },
                      { label: 'Shares', value: selected.shares }
                    ].map((metric) => (
                      <div key={metric.label} className='flex flex-col gap-0.5'>
                        <dt className='text-muted-foreground text-xs'>{tText(metric.label)}</dt>
                        <dd className='font-mono text-base font-semibold tabular-nums'>
                          {formatCount(metric.value)}
                        </dd>
                      </div>
                    ))}
                  </dl>

                  {selected.caption ? (
                    <p className='text-foreground text-sm leading-relaxed break-words whitespace-pre-line'>
                      {selected.caption}
                    </p>
                  ) : (
                    <p className='text-muted-foreground text-sm'>{t('No caption')}</p>
                  )}
                </div>
              </ScrollArea>

              {selected.permalink ? (
                <div className='border-border flex shrink-0 justify-end border-t px-5 py-3'>
                  <Button
                    size='sm'
                    nativeButton={false}
                    render={<a href={selected.permalink} target='_blank' rel='noopener noreferrer' />}
                  >
                    <InstagramLogoIcon aria-hidden='true' className='size-4' />
                    {t('Open in Instagram')}
                  </Button>
                </div>
              ) : null}
            </>
          ) : null}
        </DialogContent>
      </Dialog>
    </section>
  )
}

export default ExternalMediaGrid
