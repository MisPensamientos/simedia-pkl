import { PauseIcon, PlayIcon } from '@phosphor-icons/react'

import { cn } from '@/lib/utils'

/**
 * A centered play/pause target over a video canvas.
 *
 * The whole canvas is the button unless `iconOnly` is set for a card detail, where the glyph alone
 * toggles playback and the rest of the card stays free to flip.
 */
export const VideoPlayToggle = ({
  playing,
  onToggle,
  iconOnly = false,
  className
}: {
  playing: boolean
  onToggle: () => void
  /** Keep the hit area on the glyph; the surrounding canvas stays available for card flip. */
  iconOnly?: boolean
  className?: string
}) => (
  <button
    type='button'
    aria-label={playing ? 'Pause video' : 'Play video'}
    onClick={(event) => {
      event.stopPropagation()
      onToggle()
    }}
    className={cn(
      iconOnly
        ? 'absolute top-1/2 left-1/2 z-20 flex size-16 -translate-x-1/2 -translate-y-1/2 items-center justify-center'
        : 'absolute inset-0 z-20 flex items-center justify-center',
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
