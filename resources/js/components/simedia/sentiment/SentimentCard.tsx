import { ChatCircleIcon, HeartIcon, ImageSquareIcon, TrendDownIcon, TrendUpIcon } from '@phosphor-icons/react'

import { Badge } from '@/components/ui/badge'
import { formatCount } from '@/lib/analytics'
import { relativeTime } from '@/lib/relative-time'
import { SENTIMENT_LABEL, captionHeadline } from '@/lib/sentiment'
import { cn } from '@/lib/utils'
import type { SentimentPost } from '@/types/sentiment'

/**
 * One searched post, read as evidence: the class is the first thing on the card, the picture
 * second, the account and the caption below.
 */
export const SentimentCard = ({ post, onOpen }: { post: SentimentPost; onOpen: () => void }) => {
  const picture = post.image_urls[0] ?? null
  const headline = captionHeadline(post.caption)
  const positive = post.sentiment === 'positive'
  const StatusIcon = positive ? TrendUpIcon : TrendDownIcon

  return (
    <button
      type='button'
      onClick={onOpen}
      aria-label={`Open ${post.handle ?? 'this post'}: ${SENTIMENT_LABEL[post.sentiment]}. ${headline}`}
      className='group bg-card border-border hover:border-foreground/30 focus-visible:ring-ring flex h-full flex-col overflow-hidden rounded-xl border text-left transition-[transform,border-color] duration-200 focus-visible:ring-2 focus-visible:outline-none motion-safe:hover:-translate-y-0.5'
    >
      <div className='bg-muted relative aspect-[4/3] w-full shrink-0 overflow-hidden'>
        {picture === null ? (
          <span className='text-muted-foreground flex size-full flex-col items-center justify-center gap-1.5 text-xs'>
            <ImageSquareIcon aria-hidden='true' className='size-5' />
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
        <Badge
          variant='outline'
          className={cn(
            'absolute top-2 left-2 gap-1 border-0 px-2',
            positive ? 'bg-brand text-brand-foreground' : 'bg-destructive text-destructive-foreground'
          )}
        >
          <StatusIcon aria-hidden='true' className='size-3.5' weight='bold' />
          {SENTIMENT_LABEL[post.sentiment]}
        </Badge>
      </div>

      <div className='flex grow flex-col gap-2 p-4'>
        <p className='truncate text-sm font-medium'>{post.handle ?? 'Unknown account'}</p>
        <p className='text-muted-foreground line-clamp-2 text-sm'>{headline}</p>
        <div className='text-muted-foreground border-border mt-auto flex items-center gap-3 border-t pt-2.5 text-xs'>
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
        </div>
      </div>
    </button>
  )
}
