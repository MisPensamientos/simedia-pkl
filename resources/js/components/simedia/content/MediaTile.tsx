import { ChatCircleIcon, EyeIcon, HeartIcon, ImageSquareIcon } from '@phosphor-icons/react'

import { formatCount } from '@/lib/analytics'
import { cn } from '@/lib/utils'

/**
 * The picture is the card: no footer, no title line under the frame. The facts live in the corners
 * and on a band over the picture.
 *
 * The reference darkens the picture with a black gradient; a fixed dark colour is forbidden by the
 * token rules, so the chips are light token surfaces instead.
 *
 * `stats` is optional and changes the card's job. The Content card answers "what is this and where
 * is it" — status, time, account. A tile carrying counts answers "how did it do", so the status
 * pill, the time pill, and the handle are dropped and the counts take the centre of the picture.
 *
 * shortcut: error state is unreachable without the API, add it with the fetch.
 */
export const MediaTile = ({
  title,
  imageUrl,
  stateLabel,
  time,
  meta,
  stats,
  onOpen
}: {
  title: string
  imageUrl: string | null
  stateLabel: string
  time: string
  meta: string
  stats?: { likes: number; comments: number; views: number }
  onOpen: () => void
}) => {
  const published = stateLabel === 'Published'

  return (
    <button
      type='button'
      aria-haspopup='dialog'
      aria-label={[title, stats ? '' : stateLabel, stats ? '' : time, stats ? '' : meta, stats ? `${stats.views} views, ${stats.likes} likes, ${stats.comments} comments` : '']
        .filter(Boolean)
        .join(', ')}
      onClick={onOpen}
      className='group block bg-card ring-foreground/10 focus-visible:ring-ring relative isolate aspect-[4/5] w-full overflow-hidden rounded-xl text-left ring-1 focus-visible:ring-2 focus-visible:outline-none'
    >
      {imageUrl ? (
        <img
          src={imageUrl}
          alt=''
          loading='lazy'
          decoding='async'
          className='h-full w-full object-cover transition-transform duration-200 group-hover:scale-[1.02] motion-reduce:transform-none'
        />
      ) : (
        <span className='bg-muted text-muted-foreground flex h-full w-full items-center justify-center'>
          <ImageSquareIcon aria-hidden='true' className='size-6' />
        </span>
      )}

      {!stats && (
        <span className='absolute inset-x-0 top-0 z-20 flex items-start justify-between gap-2 p-2'>
          <span className='bg-background/90 inline-flex h-6 items-center gap-1.5 rounded-full px-2 text-xs shadow-sm'>
            <span className={cn('size-1.5 rounded-full', published ? 'bg-brand' : 'bg-muted-foreground')} />
            {stateLabel}
          </span>

          {time ? (
            <span className='bg-background/90 text-muted-foreground rounded-full px-2 py-1 text-xs shadow-sm'>{time}</span>
          ) : null}
        </span>
      )}

      {stats ? (
        <span className='pointer-events-none absolute inset-0 z-20 flex items-center justify-center p-2'>
          {/* A phone column is 138px wide at 320px, narrower than three counts in one row. The chip
              therefore wraps and tightens below `sm` instead of hanging out of the frame, where
              `overflow-hidden` used to cut the third number off. */}
          <span className='bg-background/90 text-foreground flex max-w-full flex-wrap items-center justify-center gap-x-2 gap-y-1 rounded-lg px-2 py-1.5 text-xs font-medium shadow-sm opacity-0 transition-opacity duration-150 group-hover:opacity-100 group-focus-visible:opacity-100 motion-reduce:transition-none pointer-coarse:opacity-100 sm:gap-x-3 sm:px-3'>
            <span className='flex items-center gap-1 tabular-nums sm:gap-1.5'>
              <EyeIcon aria-hidden='true' className='size-3.5 shrink-0 sm:size-4' weight='fill' />
              {formatCount(stats.views)}
            </span>

            <span className='flex items-center gap-1 tabular-nums sm:gap-1.5'>
              <HeartIcon aria-hidden='true' className='size-3.5 shrink-0 sm:size-4' weight='fill' />
              {formatCount(stats.likes)}
            </span>

            <span className='flex items-center gap-1 tabular-nums sm:gap-1.5'>
              <ChatCircleIcon aria-hidden='true' className='size-3.5 shrink-0 sm:size-4' weight='fill' />
              {formatCount(stats.comments)}
            </span>
          </span>
        </span>
      ) : (
        <span className='pointer-events-none absolute inset-x-0 bottom-0 z-20 flex flex-col items-start gap-1 p-2'>
          <span className='bg-background/90 text-foreground line-clamp-2 rounded-lg px-2 py-1.5 text-xs shadow-sm opacity-0 transition-opacity duration-150 group-hover:opacity-100 group-focus-visible:opacity-100 motion-reduce:transition-none pointer-coarse:opacity-100'>
            {meta}
          </span>
        </span>
      )}
    </button>
  )
}

export default MediaTile
