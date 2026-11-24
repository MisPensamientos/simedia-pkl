import { memo, useRef } from 'react'

import { useLocale } from '@/components/LocaleProvider'
import { VIDEO_MIN_SECONDS } from '@/lib/video-limits'

const clamp = (value: number, min: number, max: number): number => Math.min(max, Math.max(min, value))

export const formatClipTime = (seconds: number): string => {
  const safe = Math.max(0, seconds)
  const minutes = Math.floor(safe / 60)
  const rest = Math.round(safe % 60)

  return `${minutes}:${String(rest).padStart(2, '0')}`
}

const Filmstrip = memo(({ frames }: { frames: string[] }) => (
  <div className='absolute inset-0 flex'>
    {frames.length > 0 ? (
      frames.map((frame, index) => (
        <img key={`${index}-${frame.slice(0, 12)}`} src={frame} alt='' className='h-full min-w-0 flex-1 object-cover' />
      ))
    ) : (
      <div className='bg-muted h-full w-full' />
    )}
  </div>
))

Filmstrip.displayName = 'Filmstrip'

/** Filmstrip with two trim handles and a movable selected region. */
export const VideoTimeline = ({
  duration,
  start,
  end,
  maxSeconds,
  frames = [],
  playhead,
  onScrubStart,
  onScrub,
  onScrubEnd,
  onChange
}: {
  duration: number
  start: number
  end: number
  maxSeconds: number
  frames?: string[]
  playhead?: number
  onScrubStart?: (time: number) => void
  onScrub?: (time: number) => void
  onScrubEnd?: (time: number) => void
  onChange: (range: { clipStart: number; clipEnd: number }) => void
}) => {
  const { t } = useLocale()
  const timeline = useRef<HTMLDivElement>(null)
  const drag = useRef<
    | { kind: 'start' | 'end'; pointerId: number }
    | { kind: 'move'; pointerId: number; originX: number; originStart: number; length: number }
    | null
  >(null)

  const secondsAt = (clientX: number): number => {
    const rect = timeline.current?.getBoundingClientRect()

    if (!rect || rect.width === 0 || duration === 0) {
      return start
    }

    return clamp(((clientX - rect.left) / rect.width) * duration, 0, duration)
  }

  const commitStart = (value: number) => {
    onChange({ clipStart: clamp(value, 0, Math.max(0, end - VIDEO_MIN_SECONDS)), clipEnd: end })
  }

  const commitEnd = (value: number) => {
    onChange({
      clipStart: start,
      clipEnd: clamp(value, start + VIDEO_MIN_SECONDS, Math.min(duration, maxSeconds))
    })
  }

  const move = (kind: 'start' | 'end', clientX: number) => {
    const value = secondsAt(clientX)
    onScrub?.(value)

    if (kind === 'start') {
      commitStart(value)
    } else {
      commitEnd(value)
    }
  }

  const begin = (kind: 'start' | 'end', event: React.PointerEvent<HTMLDivElement>) => {
    event.preventDefault()
    event.stopPropagation()
    const value = secondsAt(event.clientX)
    drag.current = { kind, pointerId: event.pointerId }
    event.currentTarget.setPointerCapture(event.pointerId)
    onScrubStart?.(value)
    move(kind, event.clientX)
  }

  const beginMove = (event: React.PointerEvent<HTMLDivElement>) => {
    const rect = timeline.current?.getBoundingClientRect()

    if (!rect) {
      return
    }

    event.preventDefault()
    event.stopPropagation()
    drag.current = {
      kind: 'move',
      pointerId: event.pointerId,
      originX: event.clientX,
      originStart: start,
      length: end - start
    }
    event.currentTarget.setPointerCapture(event.pointerId)
    onScrubStart?.(start)
  }

  const onPointerMove = (event: React.PointerEvent<HTMLDivElement>) => {
    const current = drag.current

    if (!current) {
      return
    }

    if (current.kind === 'move') {
      const rect = timeline.current?.getBoundingClientRect()

      if (!rect || duration === 0) {
        return
      }

      const delta = ((event.clientX - current.originX) / rect.width) * duration
      const room = Math.min(duration, maxSeconds) - current.length
      const nextStart = clamp(current.originStart + delta, 0, Math.max(0, room))
      onScrub?.(nextStart)
      onChange({ clipStart: nextStart, clipEnd: nextStart + current.length })

      return
    }

    move(current.kind, event.clientX)
  }

  const onPointerUp = (event: React.PointerEvent<HTMLDivElement>) => {
    if (drag.current) {
      drag.current = null
      event.currentTarget.releasePointerCapture(event.pointerId)
      onScrubEnd?.(start)
    }
  }

  const onKeyDown = (kind: 'start' | 'end', event: React.KeyboardEvent<HTMLDivElement>) => {
    const step = event.shiftKey ? 1 : 0.1
    const current = kind === 'start' ? start : end
    let next: number | null = null

    if (event.key === 'ArrowLeft' || event.key === 'ArrowDown') {
      next = current - step
    } else if (event.key === 'ArrowRight' || event.key === 'ArrowUp') {
      next = current + step
    } else if (event.key === 'Home') {
      next = kind === 'start' ? 0 : start + VIDEO_MIN_SECONDS
    } else if (event.key === 'End') {
      next = kind === 'start' ? end - VIDEO_MIN_SECONDS : Math.min(duration, maxSeconds)
    }

    if (next === null) {
      return
    }

    event.preventDefault()
    onScrubStart?.(next)
    onScrub?.(next)

    if (kind === 'start') {
      commitStart(next)
    } else {
      commitEnd(next)
    }

    window.setTimeout(() => onScrubEnd?.(kind === 'start' ? next : end), 120)
  }

  const onSelectionKeyDown = (event: React.KeyboardEvent<HTMLDivElement>) => {
    const step = event.shiftKey ? 1 : 0.1
    let delta: number | null = null

    if (event.key === 'ArrowLeft' || event.key === 'ArrowDown') {
      delta = -step
    } else if (event.key === 'ArrowRight' || event.key === 'ArrowUp') {
      delta = step
    } else if (event.key === 'Home') {
      delta = -start
    } else if (event.key === 'End') {
      delta = Math.min(duration, maxSeconds) - end
    }

    if (delta === null) {
      return
    }

    event.preventDefault()
    const nextStart = clamp(start + delta, 0, Math.min(duration, maxSeconds) - (end - start))
    onScrubStart?.(nextStart)
    onScrub?.(nextStart)
    onChange({ clipStart: nextStart, clipEnd: nextStart + (end - start) })
    window.setTimeout(() => onScrubEnd?.(nextStart), 120)
  }

  const toPercent = (value: number) => (duration > 0 ? `${(value / duration) * 100}%` : '0%')
  const startPercent = toPercent(start)
  const endPercent = toPercent(end)
  const width = duration > 0 ? `${((end - start) / duration) * 100}%` : '0%'
  const mid = duration > 0 ? duration / 2 : 0
  const ticks = [1, 2, 3, 4].map((step) => (duration * step) / 5)

  return (
    <div className='flex flex-col gap-2'>
      <div
        ref={timeline}
        className='relative h-20 touch-none select-none overflow-hidden rounded-md'
        onPointerDown={(event) => {
          const value = secondsAt(event.clientX)
          begin(Math.abs(value - start) <= Math.abs(value - end) ? 'start' : 'end', event)
        }}
      >
        <Filmstrip frames={frames} />

        <div
          className='bg-background/60 pointer-events-none absolute inset-y-0 left-0 w-full origin-left'
          style={{ transform: `scaleX(${duration > 0 ? start / duration : 0})` }}
        />
        <div
          className='bg-background/60 pointer-events-none absolute inset-y-0 right-0 w-full origin-right'
          style={{ transform: `scaleX(${duration > 0 ? 1 - end / duration : 1})` }}
        />

        <div
          role='slider'
          tabIndex={0}
          aria-label={t('Move clip')}
          aria-valuemin={0}
          aria-valuemax={Math.max(0, Math.min(duration, maxSeconds) - (end - start))}
          aria-valuenow={start}
          aria-valuetext={`${formatClipTime(start)} to ${formatClipTime(end)}`}
          onPointerDown={beginMove}
          onPointerMove={onPointerMove}
          onPointerUp={onPointerUp}
          onPointerCancel={onPointerUp}
          onKeyDown={onSelectionKeyDown}
          className='absolute inset-y-0 z-10 cursor-grab active:cursor-grabbing'
          style={{ left: startPercent, width }}
        />

        {playhead !== undefined ? (
          <div
            className='bg-foreground pointer-events-none absolute inset-y-0 z-20 w-0.5'
            style={{ left: toPercent(playhead) }}
          />
        ) : null}

        <div
          role='slider'
          tabIndex={0}
          aria-label={t('Clip start')}
          aria-valuemin={0}
          aria-valuemax={Math.max(0, end - VIDEO_MIN_SECONDS)}
          aria-valuenow={start}
          aria-valuetext={formatClipTime(start)}
          onPointerDown={(event) => begin('start', event)}
          onPointerMove={onPointerMove}
          onPointerUp={onPointerUp}
          onPointerCancel={onPointerUp}
          onKeyDown={(event) => onKeyDown('start', event)}
          className='bg-foreground border-background focus-visible:ring-ring absolute inset-y-0 z-30 w-2.5 -translate-x-1/2 cursor-ew-resize rounded-sm border outline-none focus-visible:ring-2'
          style={{ left: startPercent }}
        />

        <div
          role='slider'
          tabIndex={0}
          aria-label={t('Clip end')}
          aria-valuemin={start + VIDEO_MIN_SECONDS}
          aria-valuemax={Math.min(duration, maxSeconds)}
          aria-valuenow={end}
          aria-valuetext={formatClipTime(end)}
          onPointerDown={(event) => begin('end', event)}
          onPointerMove={onPointerMove}
          onPointerUp={onPointerUp}
          onPointerCancel={onPointerUp}
          onKeyDown={(event) => onKeyDown('end', event)}
          className='bg-foreground border-background focus-visible:ring-ring absolute inset-y-0 z-30 w-2.5 -translate-x-1/2 cursor-ew-resize rounded-sm border outline-none focus-visible:ring-2'
          style={{ left: endPercent }}
        />
      </div>

      <div className='flex items-center justify-between text-[11px] text-muted-foreground tabular-nums'>
        <span>{formatClipTime(0)}</span>
        <span>{formatClipTime(mid)}</span>
        <span>{formatClipTime(duration)}</span>
      </div>

      <div className='flex items-center justify-between px-0.5'>
        {ticks.map((tick) => (
          <span key={tick} className='bg-muted-foreground/50 size-1 rounded-full' />
        ))}
      </div>
    </div>
  )
}

export default VideoTimeline
