import { useEffect, useRef, useState } from 'react'

import { useLocale } from '@/components/LocaleProvider'
import { Button } from '@/components/ui/button'
import { formatClipTime } from '@/components/simedia/wizard/VideoTimeline'
import { cn } from '@/lib/utils'
import type { WizardMedia } from '@/types/wizard'

/** Cover frames sampled from the clip; the selected tile can be dragged across the strip. */
export const VideoCoverPicker = ({
  media,
  frames,
  loading,
  onChange,
  onClear,
  onPreview
}: {
  media: WizardMedia
  frames: { url: string; time: number }[]
  loading: boolean
  onChange: (coverUrl: string, coverFrameTime?: number) => void
  onClear: () => void
  onPreview: (time: number) => void
}) => {
  const { t } = useLocale()
  const strip = useRef<HTMLDivElement>(null)
  const input = useRef<HTMLInputElement>(null)
  const customUrl = useRef<string | null>(null)
  const dragging = useRef(false)
  const [active, setActive] = useState(-1)

  const nearest = (time: number): number =>
    frames.reduce((best, frame, index) => (Math.abs(frame.time - time) < Math.abs(frames[best].time - time) ? index : best), 0)

  useEffect(() => {
    if (frames.length === 0) {
      return
    }

    if (media.coverFrameTime === undefined) {
      setActive(-1)

      return
    }

    setActive(nearest(media.coverFrameTime))
  }, [frames, media.coverFrameTime])

  useEffect(() => () => {
    if (customUrl.current) {
      URL.revokeObjectURL(customUrl.current)
    }
  }, [])

  const indexAt = (clientX: number): number => {
    const rect = strip.current?.getBoundingClientRect()

    if (!rect || frames.length === 0) {
      return active
    }

    return Math.min(frames.length - 1, Math.max(0, Math.floor(((clientX - rect.left) / rect.width) * frames.length)))
  }

  const commit = (index: number) => {
    const frame = frames[index]

    if (index < 0) {
      return
    }

    if (!frame) {
      return
    }

    setActive(index)
    onPreview(frame.time)
    onChange(frame.url, frame.time)
  }

  const customCover =
    media.coverSelected && media.coverUrl && active < 0 ? media.coverUrl : null

  return (
    <div className='flex flex-col gap-3'>
      <div className='flex items-center justify-between gap-3'>
        <p className='text-sm font-medium'>{t('Cover photo')}</p>
        <Button type='button' variant='link' size='sm' className='h-auto p-0 text-xs' onClick={() => input.current?.click()}>
          Choose from computer
        </Button>
      </div>

      <p className='text-muted-foreground text-[11px]'>
        {t('Frames from')} {formatClipTime(media.clipStart ?? 0)}–{formatClipTime(media.clipEnd ?? media.duration ?? 0)}
      </p>

      {loading && frames.length === 0 ? (
        <div className='bg-muted text-muted-foreground flex h-20 items-center justify-center rounded-md text-xs'>
          {t('Reading video…')}
        </div>
      ) : (
        <div
          ref={strip}
          role='slider'
          tabIndex={0}
          aria-label={t('Cover frame')}
          aria-valuemin={0}
          aria-valuemax={Math.max(0, frames.length - 1)}
          aria-valuenow={Math.max(0, active)}
          aria-valuetext={
            active < 0 ? (customCover ? t('Custom cover') : t('No cover selected')) : formatClipTime(frames[active]?.time ?? 0)
          }
          className='no-scrollbar relative flex h-24 touch-none select-none items-center gap-1 overflow-x-auto rounded-md py-2'
          onPointerDown={(event) => {
            event.preventDefault()
            dragging.current = true
            event.currentTarget.setPointerCapture(event.pointerId)
            commit(indexAt(event.clientX))
          }}
          onPointerMove={(event) => {
            if (dragging.current) {
              const index = indexAt(event.clientX)

              if (index !== active) {
                commit(index)
              }
            }
          }}
          onPointerUp={(event) => {
            dragging.current = false
            event.currentTarget.releasePointerCapture(event.pointerId)
          }}
          onPointerCancel={() => {
            dragging.current = false
          }}
          onKeyDown={(event) => {
            let next = active

            if (event.key === 'ArrowLeft' || event.key === 'ArrowDown') {
              next = Math.max(0, active - 1)
            } else if (event.key === 'ArrowRight' || event.key === 'ArrowUp') {
              next = Math.min(frames.length - 1, active + 1)
            } else if (event.key === 'Home') {
              next = 0
            } else if (event.key === 'End') {
              next = frames.length - 1
            } else if (event.key === ' ' || event.key === 'Enter') {
              event.preventDefault()
              commit(active)

              return
            }

            if (next !== active) {
              event.preventDefault()
              commit(next)
            }
          }}
        >
          {frames.map((frame, index) => (
            <div
              key={`${media.id}-cover-${index}`}
              aria-hidden='true'
              className={cn(
                'h-full min-w-0 flex-1 overflow-hidden rounded-md border-2 transition-transform duration-150',
                'hover:border-foreground/60',
                media.coverSelected && index === active
                  ? '-translate-y-1 scale-105 border-[3px] border-foreground shadow-md'
                  : 'border-transparent'
              )}
            >
              <img
                src={media.coverSelected && index === active ? (media.coverUrl ?? frame.url) : frame.url}
                alt=''
                className='size-full object-cover'
              />
            </div>
          ))}
        </div>
      )}

      {customCover ? (
        <div className='border-border flex items-center gap-2 rounded-md border px-2 py-1.5'>
          <img src={customCover} alt='' className='size-10 rounded object-cover' />
          <span className='text-muted-foreground flex-1 text-xs'>{t('Custom cover')}</span>
          <Button
            type='button'
            variant='link'
            size='sm'
            className='h-auto p-0 text-xs'
            onClick={() => {
              if (customUrl.current) {
                URL.revokeObjectURL(customUrl.current)
                customUrl.current = null
              }

              setActive(-1)
              onClear()
            }}
          >
            Remove
          </Button>
        </div>
      ) : null}

      <input
        ref={input}
        type='file'
        accept='image/*'
        hidden
        onChange={(event) => {
          const file = event.target.files?.[0]

          if (!file) {
            return
          }

          if (customUrl.current) {
            URL.revokeObjectURL(customUrl.current)
          }

          customUrl.current = URL.createObjectURL(file)
          setActive(-1)
          onChange(customUrl.current)
          event.target.value = ''
        }}
      />
    </div>
  )
}

export default VideoCoverPicker
