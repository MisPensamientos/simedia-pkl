import { PauseIcon, PlayIcon } from '@phosphor-icons/react'

import { cn } from '@/lib/utils'

/**
 * A centered play/pause target over a video canvas.
 *
 * The whole canvas is the button so a click anywhere toggles playback. While playing, the pause
 * glyph stays in the middle instead of moving to a corner.
 */
export const VideoPlayToggle = ({
  playing,
  onToggle,
  showPlay = true,
  className
}: {
  playing: boolean
  onToggle: () => void
  showPlay?: boolean
  className?: string
}) => (
  <button
    type='button'
    aria-label={playing ? 'Pause video' : 'Play video'}
    onClick={(event) => {
      event.stopPropagation()
      onToggle()
    }}
    className={cn('absolute inset-0 z-20 flex items-center justify-center', className)}
  >
    <span className='text-[var(--template-ink)] flex size-16 items-center justify-center drop-shadow-lg'>
      {playing ? (
        <PauseIcon aria-hidden='true' className='size-16' weight='fill' />
      ) : showPlay ? (
        <PlayIcon aria-hidden='true' className='size-16' weight='fill' />
      ) : null}
    </span>
  </button>
)

export default VideoPlayToggle
