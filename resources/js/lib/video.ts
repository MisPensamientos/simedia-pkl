/**
 * The first frame of a local video, as a data URL.
 *
 * The template cover needs a picture; a Reel's video is not an image, and drawing it directly into
 * an `<img>` produces a broken frame. The frame is captured in the browser so the cover can be
 * rendered over it without re-encoding the video.
 */
export const captureVideoCover = (url: string): Promise<string> => {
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
    video.currentTime = Math.min(0.1, (video.duration || 1) / 2)
  }

  video.onseeked = () => {
    try {
      const canvas = document.createElement('canvas')
      canvas.width = video.videoWidth || 1080
      canvas.height = video.videoHeight || 1920
      canvas.getContext('2d')?.drawImage(video, 0, 0, canvas.width, canvas.height)
      resolve(canvas.toDataURL('image/jpeg', 0.9))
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
