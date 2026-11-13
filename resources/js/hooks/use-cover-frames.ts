import { useEffect, useRef, useState } from 'react'

import type { WizardMedia } from '@/types/wizard'

const frameTimes = (start: number, end: number, count: number): number[] => {
  const span = Math.max(0, end - start)

  return Array.from({ length: count }, (_, index) => start + (span * index) / Math.max(1, count - 1))
}

/** Frames for the cover strip, sampled from the current trim range. */
export const useCoverFrames = (
  media: WizardMedia | null,
  count = 5
): { frames: { url: string; time: number }[]; loading: boolean } => {
  const [frames, setFrames] = useState<{ url: string; time: number }[]>([])
  const [loading, setLoading] = useState(false)
  const timer = useRef<number | null>(null)

  useEffect(() => {
    if (media?.kind !== 'video' || !media.duration) {
      setFrames([])
      setLoading(false)

      return
    }

    const start = media.clipStart ?? 0
    const end = Math.min(media.clipEnd ?? media.duration, media.duration)
    let cancelled = false
    let video: HTMLVideoElement | null = null

    setLoading(true)

    timer.current = window.setTimeout(() => {
      const element = document.createElement('video')
      video = element
      element.src = media.url
      element.muted = true
      element.playsInline = true
      element.preload = 'auto'

      const canvas = document.createElement('canvas')
      canvas.width = 200
      canvas.height = 250
      const context = canvas.getContext('2d')

      const seek = (time: number) =>
        new Promise<void>((resolve) => {
          const done = () => {
            element.removeEventListener('seeked', done)
            resolve()
          }

          element.addEventListener('seeked', done)
          element.currentTime = time
        })

      const capture = async () => {
        if (!context) {
          return
        }

        await new Promise<void>((resolve, reject) => {
          const ready = () => {
            element.removeEventListener('loadedmetadata', ready)
            resolve()
          }

          element.addEventListener('loadedmetadata', ready)
          element.addEventListener('error', () => reject(new Error('Video could not be read.')), { once: true })
        })

        const next: { url: string; time: number }[] = []

        for (const time of frameTimes(start, end, count)) {
          const at = Math.min(time, Math.max(0, element.duration - 0.05))
          await seek(at)
          context.drawImage(element, 0, 0, canvas.width, canvas.height)
          next.push({ url: canvas.toDataURL('image/jpeg', 0.72), time: at })
        }

        if (!cancelled) {
          setFrames(next)
          setLoading(false)
        }
      }

      capture().catch(() => {
        if (!cancelled) {
          setFrames([])
          setLoading(false)
        }
      })

    }, 160)

    return () => {
      cancelled = true

      if (timer.current !== null) {
        window.clearTimeout(timer.current)
      }

      if (video) {
        video.removeAttribute('src')
        video.load()
      }
    }
  }, [media?.id, media?.url, media?.duration, media?.clipStart, media?.clipEnd, media?.kind, count])

  return { frames, loading }
}

export default useCoverFrames
