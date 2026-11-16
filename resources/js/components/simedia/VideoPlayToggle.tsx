import { PauseIcon, PlayIcon } from '@phosphor-icons/react'

import { cn } from '@/lib/utils'

/**
 * A centered play/pause target over a video canvas.
 *
 * Only the glyph is a button: the surrounding canvas stays free for pan, crop, swipe, or card flip.
 */
export const VideoPlayToggle = ({
  playing,
  onToggle,
  className
}: {
  playing: boolean
  onToggle: () => void
  className?: string
}) => (
  <button
    type='button'
    aria-label={playing ? 'Pause video' : 'Play video'}
    onPointerDown={(event) => event.stopPropagation()}
    onClick={(event) => {
      event.stopPropagation()
      onToggle()
    }}
    className={cn(
      'absolute top-1/2 left-1/2 z-20 flex size-16 -translate-x-1/2 -translate-y-1/2 items-center justify-center',
      className
    )}
  >
    <span className='text-[var(--template-ink)] flex size-16 items-center justify-center drop-shadow-lg'>
      {playing ? (
        <PauseIcon aria-hidden='true' className='size-16' weight='fill' />
      ) : (
        <PlayIcon aria-hidden='true' className='size-16' weight='fill' />
      )}
    </span>
  </button>
)

export default VideoPlayToggle
