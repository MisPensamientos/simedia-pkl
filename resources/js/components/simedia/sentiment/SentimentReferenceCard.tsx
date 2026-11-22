import {
  ChatCircleIcon,
  HeartIcon,
  ImageSquareIcon,
  NewspaperClippingIcon,
  TrendDownIcon,
  TrendUpIcon
} from '@phosphor-icons/react'

import { Badge } from '@/components/ui/badge'
import { formatCount } from '@/lib/analytics'
import { relativeTime } from '@/lib/relative-time'
import { SENTIMENT_LABEL, captionHeadline } from '@/lib/sentiment'
import { cn } from '@/lib/utils'
import type { SentimentReference } from '@/types/sentiment'

const PLATFORM_LABEL: Record<string, string> = {
  instagram: 'Instagram',
  tiktok: 'TikTok',
  youtube: 'YouTube',
  x: 'X',
  facebook: 'Facebook',
  threads: 'Threads',
  vimeo: 'Vimeo',
  web: 'Web'
}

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
  const article = reference.kind === 'article' ? reference.article : null
  const post = reference.kind === 'post' ? reference.post : null
  const picture = article?.imageUrl ?? post?.image_urls[0] ?? null
  const title = article?.title ?? (post === null ? '' : captionHeadline(post.caption))
  const positive = (article === null ? post?.sentiment : article.sentiment) === 'positive'
  const StatusIcon = positive ? TrendUpIcon : TrendDownIcon
  const articleStatus = article === null ? null : article.sentiment ?? null

  return (
    <button
      type='button'
      onClick={onOpen}
      aria-label={
        article === null
          ? `Open ${post?.handle ?? 'this post'}: ${SENTIMENT_LABEL[post?.sentiment ?? 'negative']}. ${title}`
          : `Open article: ${title}. ${articleStatus === null ? 'Unrated' : SENTIMENT_LABEL[articleStatus]}`
      }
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

        {articleStatus === null && article === null ? (
          <Badge
            variant='outline'
            className={cn(
              'absolute top-2 left-2 gap-1 border-0 px-2',
              positive ? 'bg-brand text-brand-foreground' : 'bg-destructive text-destructive-foreground'
            )}
          >
            <StatusIcon aria-hidden='true' className='size-3.5' weight='bold' />
            {SENTIMENT_LABEL[post?.sentiment ?? 'negative']}
          </Badge>
        ) : articleStatus === null ? (
          <Badge variant='outline' className='bg-background text-foreground absolute top-2 left-2 gap-1 px-2'>
            Unrated
          </Badge>
        ) : (
          <Badge
            variant='outline'
            className={cn(
              'absolute top-2 left-2 gap-1 border-0 px-2',
              positive ? 'bg-brand text-brand-foreground' : 'bg-destructive text-destructive-foreground'
            )}
          >
            <StatusIcon aria-hidden='true' className='size-3.5' weight='bold' />
            {SENTIMENT_LABEL[articleStatus]}
          </Badge>
        )}
        {article !== null ? (
          <Badge variant='outline' className='bg-background text-foreground absolute top-2 right-2 gap-1 px-2'>
            <NewspaperClippingIcon aria-hidden='true' className='size-3.5' />
            Article
          </Badge>
        ) : (
          <Badge variant='outline' className='bg-background text-foreground absolute top-2 right-2 gap-1 px-2'>
            {PLATFORM_LABEL[post?.platform ?? 'web'] ?? post?.platform}
          </Badge>
        )}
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
                <span className='sr-only'>likes</span>
              </span>
              <span className='inline-flex items-center gap-1'>
                <ChatCircleIcon aria-hidden='true' className='size-3.5' />
                <span className='font-mono tabular-nums'>{formatCount(post.comments)}</span>
                <span className='sr-only'>comments</span>
              </span>
              {post.published_at !== null ? <span className='ml-auto'>{relativeTime(post.published_at)}</span> : null}
            </>
          )}
        </div>
      </div>
    </button>
  )
}
