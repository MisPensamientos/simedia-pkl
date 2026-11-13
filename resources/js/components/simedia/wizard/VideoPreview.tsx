import { useRef, useState } from 'react'
import type { RefObject } from 'react'

import { PlayIcon } from '@phosphor-icons/react'

import type { WizardMedia } from '@/types/wizard'

/** Large video with a centered play mark; native controls are intentionally absent. */
export const VideoPreview = ({
  media,
  videoRef,
  onTimeUpdate
}: {
  media: WizardMedia
  videoRef?: RefObject<HTMLVideoElement | null>
  onTimeUpdate?: (time: number) => void
}) => {
  const local = useRef<HTMLVideoElement>(null)
  const video = videoRef ?? local
  const [playing, setPlaying] = useState(false)

  const toggle = () => {
    const element = video.current

    if (!element) {
      return
    }

    if (element.paused) {
      if (element.currentTime < (media.clipStart ?? 0) || element.currentTime >= (media.clipEnd ?? Infinity)) {
        element.currentTime = media.clipStart ?? 0
      }

      void element.play()
    } else {
      element.pause()
    }
  }

  return (
    <div className='relative h-full w-full'>
      <video
        ref={video}
        src={media.url}
        poster={media.coverUrl ?? undefined}
        muted={media.keepAudio === false}
        playsInline
        preload='metadata'
        tabIndex={0}
        aria-label={playing ? 'Pause video' : 'Play video'}
        className='h-full w-full bg-background object-contain'
        onClick={toggle}
        onKeyDown={(event) => {
          if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault()
            toggle()
          }
        }}
        onPlay={() => setPlaying(true)}
        onPause={() => setPlaying(false)}
        onLoadedMetadata={(event) => {
          event.currentTarget.currentTime = media.clipStart ?? 0
        }}
        onTimeUpdate={(event) => {
          onTimeUpdate?.(event.currentTarget.currentTime)

          if (media.clipEnd !== undefined && event.currentTarget.currentTime >= media.clipEnd) {
            event.currentTarget.pause()
            event.currentTarget.currentTime = media.clipEnd
          }
        }}
      />

      {!playing ? (
        <button
          type='button'
          aria-label='Play video'
          onClick={toggle}
          className='absolute inset-0 flex items-center justify-center'
        >
          <span className='text-[var(--template-ink)] flex size-16 items-center justify-center drop-shadow-lg'>
            <PlayIcon aria-hidden='true' className='size-16' weight='fill' />
          </span>
        </button>
      ) : null}
    </div>
  )
}

export default VideoPreview
