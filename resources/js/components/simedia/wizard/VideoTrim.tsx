import { useEffect, useRef, useState } from 'react'

import { PlayIcon, VideoCameraIcon, XIcon } from '@phosphor-icons/react'

import { Button } from '@/components/ui/button'
import { VIDEO_MIN_SECONDS } from '@/lib/video-limits'
import type { WizardMedia } from '@/types/wizard'

const clamp = (value: number, min: number, max: number): number => Math.min(max, Math.max(min, value))

const formatDuration = (seconds: number): string => {
  const safe = Math.max(0, seconds)
  const minutes = Math.floor(safe / 60)
  const rest = Math.round(safe % 60)

  return `${minutes}:${String(rest).padStart(2, '0')}`
}

/** A clip range the operator can drag and still use from the keyboard. */
export const VideoTrim = ({
  media,
  maxSeconds,
  onRangeChange,
  onDurationChange,
  onRemove
}: {
  media: WizardMedia
  maxSeconds: number
  onRangeChange: (range: { clipStart: number; clipEnd: number }) => void
  onDurationChange: (duration: number) => void
  onRemove: () => void
}) => {
  const video = useRef<HTMLVideoElement>(null)
  const timeline = useRef<HTMLDivElement>(null)
  const activeHandle = useRef<'start' | 'end' | null>(null)
  const [playhead, setPlayhead] = useState(0)

  const duration = media.duration ?? 0
  const start = clamp(media.clipStart ?? 0, 0, Math.max(0, duration - VIDEO_MIN_SECONDS))
  const end = clamp(media.clipEnd ?? duration, Math.min(start + VIDEO_MIN_SECONDS, duration), Math.min(duration, maxSeconds))

  useEffect(() => {
    const element = video.current

    if (element) {
      element.currentTime = start
    }
  }, [media.id])

  const commitStart = (value: number) => {
    const next = clamp(value, 0, Math.max(0, end - VIDEO_MIN_SECONDS))
    onRangeChange({ clipStart: next, clipEnd: end })
  }

  const commitEnd = (value: number) => {
    const next = clamp(value, start + VIDEO_MIN_SECONDS, Math.min(duration, maxSeconds))
    onRangeChange({ clipStart: start, clipEnd: next })
  }

  const secondsAt = (clientX: number): number => {
    const rect = timeline.current?.getBoundingClientRect()

    if (!rect || rect.width === 0 || duration === 0) {
      return start
    }

    return clamp(((clientX - rect.left) / rect.width) * duration, 0, duration)
  }

  const moveHandle = (handle: 'start' | 'end', clientX: number) => {
    const value = secondsAt(clientX)

    if (handle === 'start') {
      commitStart(value)
    } else {
      commitEnd(value)
    }
  }

  const onPointerDown = (handle: 'start' | 'end', event: React.PointerEvent<HTMLDivElement>) => {
    event.preventDefault()
    event.stopPropagation()
    activeHandle.current = handle
    event.currentTarget.setPointerCapture(event.pointerId)
    moveHandle(handle, event.clientX)
  }

  const onPointerMove = (event: React.PointerEvent<HTMLDivElement>) => {
    if (activeHandle.current !== null) {
      moveHandle(activeHandle.current, event.clientX)
    }
  }

  const onPointerUp = (event: React.PointerEvent<HTMLDivElement>) => {
    if (activeHandle.current !== null) {
      event.currentTarget.releasePointerCapture(event.pointerId)
      activeHandle.current = null
    }
  }

  const onKeyDown = (handle: 'start' | 'end', event: React.KeyboardEvent<HTMLDivElement>) => {
    const step = event.shiftKey ? 1 : 0.1
    const current = handle === 'start' ? start : end
    let next: number | null = null

    if (event.key === 'ArrowLeft' || event.key === 'ArrowDown') {
      next = current - step
    } else if (event.key === 'ArrowRight' || event.key === 'ArrowUp') {
      next = current + step
    } else if (event.key === 'Home') {
      next = handle === 'start' ? 0 : start + VIDEO_MIN_SECONDS
    } else if (event.key === 'End') {
      next = handle === 'start' ? end - VIDEO_MIN_SECONDS : Math.min(duration, maxSeconds)
    }

    if (next === null) {
      return
    }

    event.preventDefault()

    if (handle === 'start') {
      commitStart(next)
    } else {
      commitEnd(next)
    }
  }

  const onTrackClick = (event: React.PointerEvent<HTMLDivElement>) => {
    const value = secondsAt(event.clientX)
    const nearer = Math.abs(value - start) <= Math.abs(value - end) ? 'start' : 'end'
    moveHandle(nearer, event.clientX)
  }

  const preview = () => {
    const element = video.current

    if (!element) {
      return
    }

    element.currentTime = start
    void element.play()
  }

  const selected = duration > 0 ? { left: `${(start / duration) * 100}%`, width: `${((end - start) / duration) * 100}%` } : { left: '0%', width: '0%' }
  const playheadPercent = duration > 0 ? `${(playhead / duration) * 100}%` : '0%'
  const tooShort = duration > 0 && duration < VIDEO_MIN_SECONDS

  return (
    <div className='bg-muted flex h-full min-h-0 flex-col gap-3 rounded-lg p-3'>
      <video
        ref={video}
        src={media.url}
        poster={media.coverUrl}
        controls
        playsInline
        preload='metadata'
        className='min-h-0 w-full flex-1 rounded-lg bg-background object-contain'
        onLoadedMetadata={(event) => {
          const nextDuration = event.currentTarget.duration

          onDurationChange(nextDuration)

          if (media.clipEnd === undefined || media.clipEnd > Math.min(nextDuration, maxSeconds)) {
            onRangeChange({ clipStart: media.clipStart ?? 0, clipEnd: Math.min(nextDuration, maxSeconds) })
          }
        }}
        onTimeUpdate={(event) => {
          const current = event.currentTarget.currentTime
          setPlayhead(current)

          if (current >= end) {
            event.currentTarget.pause()
          }
        }}
      />

      <div className='flex flex-col gap-2'>
        {tooShort ? (
          <p role='alert' className='text-destructive text-xs'>
            Video must be at least {VIDEO_MIN_SECONDS} seconds.
          </p>
        ) : null}

        <div className='flex items-center justify-between gap-3 text-xs'>
          <span className='flex items-center gap-1.5'>
            <VideoCameraIcon aria-hidden='true' className='size-3.5' />
            Reel video
          </span>
          <span className='text-muted-foreground tabular-nums'>
            {formatDuration(start)} – {formatDuration(end)} · max {formatDuration(maxSeconds)}
          </span>
        </div>

        <div
          ref={timeline}
          className='relative h-10 touch-none select-none'
          onPointerDown={onTrackClick}
        >
          <div className='bg-border absolute inset-x-0 top-1/2 h-1.5 -translate-y-1/2 rounded-full' />
          <div className='bg-primary/30 absolute top-1/2 h-1.5 -translate-y-1/2 rounded-full' style={selected} />
          <div className='bg-foreground absolute top-1/2 h-4 w-0.5 -translate-y-1/2 rounded-full' style={{ left: playheadPercent }} />

          {(['start', 'end'] as const).map((handle) => {
            const position = handle === 'start' ? start : end
            const left = duration > 0 ? `${(position / duration) * 100}%` : '0%'

            return (
              <div
                key={handle}
                role='slider'
                tabIndex={0}
                aria-label={handle === 'start' ? 'Clip start' : 'Clip end'}
                aria-valuemin={handle === 'start' ? 0 : start + VIDEO_MIN_SECONDS}
                aria-valuemax={handle === 'start' ? Math.max(0, end - VIDEO_MIN_SECONDS) : Math.min(duration, maxSeconds)}
                aria-valuenow={position}
                aria-valuetext={formatDuration(position)}
                onPointerDown={(event) => onPointerDown(handle, event)}
                onPointerMove={onPointerMove}
                onPointerUp={onPointerUp}
                onPointerCancel={onPointerUp}
                onKeyDown={(event) => onKeyDown(handle, event)}
                className='bg-background ring-ring focus-visible:ring-2 absolute top-1/2 size-5 -translate-x-1/2 -translate-y-1/2 cursor-ew-resize rounded-full border-2 border-foreground shadow-sm outline-none'
                style={{ left }}
              />
            )
          })}
        </div>

        <div className='flex items-center gap-2'>
          <Button type='button' variant='outline' size='sm' onClick={preview}>
            <PlayIcon aria-hidden='true' className='size-4' />
            Preview clip
          </Button>
          <Button type='button' variant='ghost' size='sm' onClick={onRemove}>
            <XIcon aria-hidden='true' className='size-4' />
            Remove video
          </Button>
        </div>
      </div>
    </div>
  )
}

export default VideoTrim
