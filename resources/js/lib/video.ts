import type { WizardAspect } from '@/types/wizard'

const aspectRatio = (aspect: WizardAspect): number =>
  aspect === '1/1' ? 1 : aspect === '9/16' ? 9 / 16 : aspect === '16/9' ? 16 / 9 : 4 / 5

/**
 * One frame of a local video as a full-resolution data URL.
 *
 * The picker strip uses 200×250 thumbnails; those are only UI. A chosen cover is captured here
 * from the video itself and cropped to the selected canvas ratio, so it stays sharp when the
 * card or publication canvas scales it up.
 */
export const captureVideoFrame = (
  url: string,
  time = 0.1,
  aspect?: WizardAspect
): Promise<string> => {
  const { promise, resolve, reject } = Promise.withResolvers<string>()

  if (!url) {
    reject(new Error('The reel has no video.'))

    return promise
  }

  const video = document.createElement('video')
  const cleanup = () => {
    video.removeAttribute('src')
    video.load()
  }

  video.muted = true
  video.playsInline = true
  video.preload = 'auto'

  video.onloadeddata = () => {
    video.currentTime = Math.min(Math.max(0.001, time), Math.max(0.001, (video.duration || 1) - 0.05))
  }

  video.onseeked = () => {
    try {
      const sourceWidth = video.videoWidth || 1080
      const sourceHeight = video.videoHeight || 1920
      const ratio = aspectRatio(aspect ?? '9/16')
      const targetWidth = Math.min(1080, sourceWidth)
      const targetHeight = Math.round(targetWidth / ratio)
      const canvas = document.createElement('canvas')
      canvas.width = targetWidth
      canvas.height = targetHeight
      const context = canvas.getContext('2d')

      if (context) {
        context.imageSmoothingEnabled = true
        context.imageSmoothingQuality = 'high'

        const sourceRatio = sourceWidth / sourceHeight
        let sx = 0
        let sy = 0
        let sw = sourceWidth
        let sh = sourceHeight

        if (sourceRatio > ratio) {
          sw = sourceHeight * ratio
          sx = (sourceWidth - sw) / 2
        } else if (sourceRatio < ratio) {
          sh = sourceWidth / ratio
          sy = (sourceHeight - sh) / 2
        }

        context.drawImage(video, sx, sy, sw, sh, 0, 0, targetWidth, targetHeight)
      }

      resolve(canvas.toDataURL('image/png'))
    } catch (error) {
      reject(error)
    } finally {
      cleanup()
    }
  }

  video.onerror = () => {
    cleanup()
    reject(new Error('The reel frame could not be read.'))
  }

  video.src = url

  return promise
}

/** The first useful frame, used when the operator has not chosen a cover yet. */
export const captureVideoCover = (url: string, aspect?: WizardAspect): Promise<string> =>
  captureVideoFrame(url, 0.1, aspect)
