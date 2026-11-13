import { useEffect, useState } from 'react'

import type { WizardMedia } from '@/types/wizard'

const frameTimes = (start: number, end: number, count: number): number[] => {
  const span = Math.max(0, end - start)

  return Array.from({ length: count }, (_, index) => start + (span * index) / Math.max(1, count - 1))
}

/** One decode pass for the cover strip and the trim filmstrip. */
export const useVideoFrames = (
  media: WizardMedia | null,
  count = 5
): { frames: string[]; loading: boolean } => {
  const [frames, setFrames] = useState<string[]>([])
  const [loading, setLoading] = useState(false)

  useEffect(() => {
    if (media?.kind !== 'video') {
      setFrames([])
      setLoading(false)

      return
    }

    let cancelled = false
    const video = document.createElement('video')
    video.src = media.url
    video.muted = true
    video.playsInline = true
    video.preload = 'auto'

    const canvas = document.createElement('canvas')
    canvas.width = 200
    canvas.height = 250
    const context = canvas.getContext('2d')

    setLoading(true)

    const seek = (time: number) =>
      new Promise<void>((resolve) => {
        const done = () => {
          video.removeEventListener('seeked', done)
          resolve()
        }

        video.addEventListener('seeked', done)
        video.currentTime = time
      })

    const capture = async () => {
      if (!context) {
        return
      }

      await new Promise<void>((resolve, reject) => {
        const ready = () => {
          video.removeEventListener('loadedmetadata', ready)
          resolve()
        }

        video.addEventListener('loadedmetadata', ready)
        video.addEventListener('error', () => reject(new Error('Video could not be read.')), { once: true })
      })

      const next: string[] = []

      for (const time of frameTimes(0, video.duration, count)) {
        await seek(Math.min(time, Math.max(0, video.duration - 0.05)))
        context.drawImage(video, 0, 0, canvas.width, canvas.height)
        next.push(canvas.toDataURL('image/jpeg', 0.72))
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

    return () => {
      cancelled = true
      video.removeAttribute('src')
      video.load()
    }
  }, [media?.id, media?.url, media?.duration, media?.kind, count])

  return { frames, loading }
}

export default useVideoFrames
