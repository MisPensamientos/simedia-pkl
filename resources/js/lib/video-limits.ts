import type { WizardFormat } from '@/types/wizard'

export const VIDEO_MIN_SECONDS = 3
export const REEL_MAX_SECONDS = 900
export const CAROUSEL_VIDEO_MAX_SECONDS = 60
export const VIDEO_INPUT_MAX_SECONDS = 20 * 60

/** The longest clip Instagram accepts for the current format. */
export const videoMaxSeconds = (format: WizardFormat): number =>
  format === 'Reels' ? REEL_MAX_SECONDS : CAROUSEL_VIDEO_MAX_SECONDS

/**
 * Read a video's duration without putting a player on screen.
 *
 * The detached element downloads only metadata, then is torn down before the visible player can
 * paint a black frame. A timeout turns a stuck remote file into an error the UI can show.
 */
export const probeVideoDuration = (url: string, timeoutMs = 8000): Promise<number> =>
  new Promise((resolve, reject) => {
    const video = document.createElement('video')
    video.preload = 'metadata'
    video.muted = true
    video.playsInline = true

    let settled = false
    const timer = window.setTimeout(() => finish(() => reject(new Error('Video metadata timed out.'))), timeoutMs)

    const cleanup = () => {
      video.onloadedmetadata = null
      video.onerror = null
      video.src = ''
      video.load()
    }

    const finish = (callback: () => void) => {
      if (settled) {
        return
      }

      settled = true
      window.clearTimeout(timer)
      cleanup()
      callback()
    }

    video.onloadedmetadata = () => {
      const duration = video.duration

      finish(() => {
        if (Number.isFinite(duration) && duration > 0) {
          resolve(duration)
        } else {
          reject(new Error('Video duration is unavailable.'))
        }
      })
    }

    video.onerror = () => finish(() => reject(new Error('Video metadata could not be read.')))
    video.src = url
    video.load()
  })
