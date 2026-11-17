import { useEffect, useState } from 'react'

import type { WizardMedia } from '@/types/wizard'

const frameTimes = (start: number, end: number, count: number): number[] => {
  const span = Math.max(0, end - start)

  return Array.from({ length: count }, (_, index) => start + (span * index) / Math.max(1, count - 1))
}

/**
 * The trim filmstrip and the cover strip from one decode pass.
 *
 * Both strips are only UI thumbnails. A chosen cover is recaptured from the source video at full
 * resolution, so these 200×250 frames never become the stored cover.
 */
export const useVideoFrames = (
  media: WizardMedia | null,
  count = 5
): { frames: string[]; coverFrames: { url: string; time: number }[]; loading: boolean; duration: number | null } => {
  const [frames, setFrames] = useState<string[]>([])
  const [coverFrames, setCoverFrames] = useState<{ url: string; time: number }[]>([])
  const [loading, setLoading] = useState(false)
  const [duration, setDuration] = useState<number | null>(null)

  useEffect(() => {
    if (media?.kind !== 'video') {
      setFrames([])
      setCoverFrames([])
      setLoading(false)
      setDuration(null)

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

      setDuration(Number.isFinite(video.duration) ? video.duration : null)

      const trim: string[] = []
      const cover: { url: string; time: number }[] = []
      const start = media.clipStart ?? 0
      const end = Math.min(media.clipEnd ?? media.duration ?? video.duration, video.duration)

      for (const time of frameTimes(0, video.duration, count)) {
        await seek(Math.min(time, Math.max(0, video.duration - 0.05)))
        context.drawImage(video, 0, 0, canvas.width, canvas.height)
        trim.push(canvas.toDataURL('image/jpeg', 0.72))
      }

      for (const time of frameTimes(start, end, count)) {
        await seek(Math.min(time, Math.max(0, video.duration - 0.05)))
        context.drawImage(video, 0, 0, canvas.width, canvas.height)
        cover.push({ url: canvas.toDataURL('image/jpeg', 0.72), time })
      }

      if (!cancelled) {
        setFrames(trim)
        setCoverFrames(cover)
        setLoading(false)
      }
    }

    capture().catch(() => {
      if (!cancelled) {
        const fallback = media.coverUrl ? [{ url: media.coverUrl, time: 0 }] : []

        setFrames(fallback.map((frame) => frame.url))
        setCoverFrames(fallback)
        setLoading(false)
      }
    })

    return () => {
      cancelled = true
      video.removeAttribute('src')
      video.load()
    }
  }, [media?.id, media?.url, media?.duration, media?.clipStart, media?.clipEnd, media?.coverUrl, media?.kind, count])

  return { frames, coverFrames, loading, duration }
}

export default useVideoFrames
