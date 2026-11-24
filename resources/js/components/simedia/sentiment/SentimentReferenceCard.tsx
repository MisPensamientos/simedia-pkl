import { useLocale } from '@/components/LocaleProvider'
import {
  ChatCircleIcon,
  HeartIcon,
  ImageSquareIcon,
  NewspaperClippingIcon,
  PlayIcon
} from '@phosphor-icons/react'

import { CardIconBadge, SourcePlatformIcon, sourcePlatformLabel } from '@/components/simedia/CardIconBadge'
import { formatCount } from '@/lib/analytics'
import { relativeTime } from '@/lib/relative-time'
import { captionHeadline } from '@/lib/sentiment'
import { cn } from '@/lib/utils'
import type { SentimentReference } from '@/types/sentiment'

/**
 * One reference, whether it came from Instagram or from a publisher.
 *
 * The grid has a single card shape: the source badge is the only thing that changes its reading.
 * Posts keep their class and engagement; articles show their publisher and publication time.
 */
export const SentimentReferenceCard = ({
  reference,
  onOpen
}: {
  reference: SentimentReference
  onOpen: () => void
}) => {
  const { t } = useLocale()
  const article = reference.kind === 'article' ? reference.article : null
  const post = reference.kind === 'post' ? reference.post : null
  const picture = article?.imageUrl ?? post?.image_urls[0] ?? null
  const title = article?.title ?? (post === null ? '' : captionHeadline(post.caption))
  const isVideo = post !== null && (post.type === 'Reels' || post.type === 'Video')

  return (
    <button
      type='button'
      onClick={onOpen}
      aria-label={t('Open {kind}: {title}', { kind: article === null ? (post?.handle ?? t('this post')) : t('article'), title })}
      className='group bg-card border-border hover:border-foreground/30 focus-visible:ring-ring flex h-full flex-col overflow-hidden rounded-xl border text-left transition-[transform,border-color] duration-200 focus-visible:ring-2 focus-visible:outline-none motion-safe:hover:-translate-y-0.5'
    >
      <div className='bg-muted relative aspect-[4/3] w-full shrink-0 overflow-hidden'>
        {picture === null ? (
          <span className='text-muted-foreground flex size-full flex-col items-center justify-center gap-1.5 text-xs'>
            {article === null ? <ImageSquareIcon aria-hidden='true' className='size-5' /> : <NewspaperClippingIcon aria-hidden='true' className='size-5' />}
            No image
          </span>
        ) : (
          <img
            src={picture}
            alt=''
            width={640}
            height={480}
            loading='lazy'
            decoding='async'
            className='size-full object-cover transition-transform duration-300 group-hover:scale-[1.02]'
          />
        )}

        {isVideo ? (
          <CardIconBadge label='Video' className='absolute right-2 bottom-2'>
            <PlayIcon aria-hidden='true' className='size-4' weight='fill' />
          </CardIconBadge>
        ) : null}

        <CardIconBadge
          label={article !== null ? 'Article' : sourcePlatformLabel(post?.platform ?? 'web')}
          className='absolute top-2 right-2'
        >
          <SourcePlatformIcon platform={article !== null ? 'article' : (post?.platform ?? 'web')} className='size-4' />
        </CardIconBadge>
      </div>

      <div className='flex grow flex-col gap-2 p-4'>
        <p className={cn('text-sm font-medium', article === null ? 'truncate' : 'line-clamp-2')}>
          {article === null ? post?.handle ?? 'Unknown account' : title}
        </p>
        <p className='text-muted-foreground line-clamp-2 text-sm'>{article === null ? title : article.source}</p>
        <div className='text-muted-foreground border-border mt-auto flex items-center gap-3 border-t pt-2.5 text-xs'>
          {post === null ? (
            <span>{relativeTime(article?.publishedAt ?? '')}</span>
          ) : (
            <>
              <span className='inline-flex items-center gap-1'>
                <HeartIcon aria-hidden='true' className='size-3.5' />
                <span className='font-mono tabular-nums'>{formatCount(post.likes)}</span>
                <span className='sr-only'>{t('likes')}</span>
              </span>
              <span className='inline-flex items-center gap-1'>
                <ChatCircleIcon aria-hidden='true' className='size-3.5' />
                <span className='font-mono tabular-nums'>{formatCount(post.comments)}</span>
                <span className='sr-only'>{t('comments')}</span>
              </span>
              {post.published_at !== null ? <span className='ml-auto'>{relativeTime(post.published_at)}</span> : null}
            </>
          )}
        </div>
      </div>
    </button>
  )
}
