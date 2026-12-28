import { apiHeaders, uploadMediaBlob } from '@/lib/http'
import { snapshotSlide, snapshotTemplateOverlay } from '@/lib/slide-snapshot'
import { captureVideoCover } from '@/lib/video'
import { DEFAULT_COVER_CATEGORY, DEFAULT_FRAMING, isSlideShowSource, isSlideTemplateEnabled, slideHiddenSlots, slideNewsSource } from '@/lib/wizard'
import type { InstagramAccount, NarviaTemplate } from '@/types/narvia-types'
import type { WizardDraft, WizardSavePayload } from '@/types/wizard'

/**
 * A local picture as a file the server accepts.
 *
 * Everything the wizard holds locally is already a photograph, except the seeded sample art, which
 * is SVG. SVG is refused by the upload endpoint because it runs script on this origin, so it is
 * drawn to a canvas and sent as JPEG instead.
 */
export const blobForUpload = async (url: string, name: string): Promise<Blob> => {
  const blob = await (await fetch(url)).blob()

  if (blob.type !== 'image/svg+xml') {
    return blob
  }

  const image = new Image()
  image.src = url
  await image.decode()

  const canvas = document.createElement('canvas')
  canvas.width = image.naturalWidth
  canvas.height = image.naturalHeight
  canvas.getContext('2d')?.drawImage(image, 0, 0)

  return new Promise((resolve, reject) =>
    canvas.toBlob(
      (jpeg) => (jpeg ? resolve(jpeg) : reject(new Error(`${name} could not be converted.`))),
      'image/jpeg',
      0.9
    )
  )
}

/**
 * Send every locally held picture to the server and answer with the URLs the payload may carry.
 *
 * A photo the operator dropped in is a `blob:` preview and a seeded one may be a relative path; the
 * save request accepts neither, so both are uploaded here. A URL that is already absolute https —
 * a drawn slide, a publisher's photo — is passed through untouched.
 */
export const uploadMedia = async (
  draft: WizardDraft
): Promise<Pick<WizardSavePayload, 'media_url' | 'slide_media_urls'>> => {
  const urls = await Promise.all(
    draft.media.map(async (item) => {
      if (item.url.startsWith('https://')) {
        return item.url
      }

      if (item.url.startsWith('/storage/')) {
        return `${window.location.origin}${item.url}`
      }

      if (item.url.startsWith('http://') && item.url.includes('/storage/')) {
        const idx = item.url.indexOf('/storage/')

        return `${window.location.origin}${item.url.slice(idx)}`
      }

      const body = new FormData()

      if (item.kind === 'video' && item.file) {
        // The reel is the video itself; converting it through the image canvas would drop the audio
        // and the motion.
        body.append('file', item.file, item.name)
      } else {
        body.append('file', await blobForUpload(item.url, item.name), `${item.name}.jpg`)
      }

      const uploaded = await fetch('/api/v1/media', {
        method: 'POST',
        headers: apiHeaders(false),
        body
      })

      if (!uploaded.ok) {
        throw new Error(item.kind === 'video' ? 'The video could not be uploaded.' : 'The photo could not be uploaded.')
      }

      return ((await uploaded.json()) as { data: { url: string } }).data.url
    })
  )

  return { media_url: urls[0] ?? null, slide_media_urls: urls }
}

/** Copy a picture from another host onto this origin, so the export canvas can read it. */
export const proxied = async (url: string | null): Promise<string | null> => {
  // The caller passes uploaded https URLs; anything else (a blob: preview) is not fetchable by the
  // server and would be refused by the endpoint's own rule.
  if (url === null || !/^https?:\/\//i.test(url) || url.startsWith(window.location.origin)) {
    return url
  }

  const response = await fetch('/api/v1/media/proxy', {
    method: 'POST',
    headers: apiHeaders(),
    body: JSON.stringify({ url })
  })

  if (!response.ok) {
    throw new Error('A picture on the slide could not be read.')
  }

  return ((await response.json()) as { data: { url: string } }).data.url
}

/** Send one PNG to the server and answer its public URL. */
const uploadBlob = (blob: Blob, name: string): Promise<string> =>
  uploadMediaBlob(blob, name, 'A rendered slide could not be uploaded.')

/**
 * Draw every slide of the draft as the template shows it and answer their public URLs.
 *
 * This is the picture Instagram actually receives: the canvas, not the photograph underneath it.
 * A slide is drawn with the same role the wizard gave it — cover, content slide, or the closing
 * call to action — so the published carousel is the one the operator approved.
 */
export const renderSlides = async (
  draft: WizardDraft,
  account: InstagramAccount | null,
  mediaUrls: (string | null)[],
  newsSource: string | null,
  templates: NarviaTemplate[]
): Promise<string[]> => {
  const reel = draft.format === 'Reels'
  const total = reel ? 1 : Math.max(1, draft.media.length)
  const handle = account?.handle ? `@${account.handle.replace(/^@/, '')}` : ''

  let reelCover: string | null = reel ? await proxied(draft.media[0]?.coverUrl ?? null) : null

  if (reel && reelCover === null) {
    try {
      reelCover = await captureVideoCover(draft.media[0]?.url ?? '', draft.aspect)
    } catch {
      // The template backdrop still gives the cover a designed ground.
      reelCover = null
    }
  }

  try {
    const imageUrls = reel
      ? [reelCover]
      : await Promise.all(
          Array.from({ length: total }, async (_, index) => {
            const media = draft.media[index]

            if (media?.kind === 'video') {
              // A video cannot enter the image proxy. Prefer its poster. Capturing a frame from a
              // cross-origin Instagram video would taint the canvas before snapshot; only capture
              // from a local/blob video that the browser already owns.
              const localVideo = media.url.startsWith('blob:') || media.url.startsWith(window.location.origin)
              const cover = media.coverUrl ?? (localVideo ? await captureVideoCover(media.url, draft.aspect) : null)

              if (cover === null) {
                throw new Error('The video needs a cover image before this slide can be rendered.')
              }

              return proxied(cover)
            }

            return proxied(mediaUrls[index] ?? media?.url ?? null)
          })
        )

    // Snapshot and upload each slide independently; the previous serial loop made a carousel wait
    // for every image before starting the next one.
    return await Promise.all(
      Array.from({ length: total }, async (_, index) => {
        const cover = index === 0
        const closing = draft.format === 'Carousel' && index === total - 1
        const row = draft.slides[index] ?? null
        const media = draft.media[index]
        const blob = await snapshotSlide({
          aspect: draft.aspect,
          templateId: draft.templateId,
          slideIndex: index,
          slideCount: draft.media.length,
          showCategory: draft.showCategory !== false,
          hiddenSlots: slideHiddenSlots(row),
          showSource: isSlideShowSource(draft, index),
          newsSource: slideNewsSource(draft, index, newsSource),
          imageUrl: imageUrls[index] ?? null,
          framing: media?.framing ?? DEFAULT_FRAMING,
          category: (draft.category ?? '').trim() || DEFAULT_COVER_CATEGORY,
          headline: cover || closing ? draft.headline : (row?.headline ?? ''),
          body: cover ? draft.opening : (row?.body ?? ''),
          handle,
          textStyle: draft.textStyle,
          role: closing ? 'cta' : cover ? (draft.format === 'Carousel' ? 'cover' : 'single') : 'content',
          templateEnabled: isSlideTemplateEnabled(row),
          customConfig: (templates.find((entry) => entry.id === draft.templateId) ?? templates[0])?.customConfig ?? null
        })

        return uploadBlob(blob, `slide-${index + 1}.jpg`)
      })
    )
  } catch (caught) {
    // Publishing cannot fall back to the photographs: the server requires rendered slides or it
    // refuses the publication. Stop before the save so the draft's existing render is not erased.
    throw caught instanceof Error ? caught : new Error('The slides could not be drawn.')
  }
}

/**
 * Draw the template alone, without the video frame, for every video slide.
 *
 * The publish renderer overlays these transparent PNGs after it crops and clips the video. Image
 * slides keep `null` so the array stays positional.
 */
export const uploadVideoOverlays = async (
  draft: WizardDraft,
  account: InstagramAccount | null,
  newsSource: string | null,
  templates: NarviaTemplate[]
): Promise<(string | null)[]> => {
  const handle = account?.handle ? `@${account.handle.replace(/^@/, '')}` : ''

  return Promise.all(
    draft.media.map(async (media, index) => {
      if (media.kind !== 'video' || !isSlideTemplateEnabled(draft.slides[index])) {
        return null
      }

      const row = draft.slides[index] ?? null
      const cover = index === 0
      const closing = draft.format === 'Carousel' && index === draft.media.length - 1
      const blob = await snapshotTemplateOverlay({
        aspect: draft.aspect,
        templateId: draft.templateId,
        slideIndex: index,
        slideCount: draft.media.length,
        showCategory: draft.showCategory !== false,
        hiddenSlots: slideHiddenSlots(row),
        showSource: isSlideShowSource(draft, index),
        newsSource: slideNewsSource(draft, index, newsSource),
        category: (draft.category ?? '').trim() || DEFAULT_COVER_CATEGORY,
        headline: cover || closing ? draft.headline : (row?.headline ?? ''),
        body: cover ? draft.opening : (row?.body ?? ''),
        handle,
        textStyle: draft.textStyle,
        role: closing ? 'cta' : cover ? (draft.format === 'Carousel' ? 'cover' : 'single') : 'content',
        customConfig: (templates.find((entry) => entry.id === draft.templateId) ?? templates[0])?.customConfig ?? null
      })

      return uploadBlob(blob, `overlay-${index + 1}.png`)
    })
  )
}

/**
 * Upload the raw first frame of every video, without the template.
 *
 * The preview card draws the template itself, so it needs the frame underneath, not the rendered
 * cover that already contains the design. `null` keeps the array positional for image slides.
 */
export const uploadVideoCovers = async (draft: WizardDraft): Promise<(string | null)[]> =>
  Promise.all(
    draft.media.map(async (media, index) => {
      if (media.kind !== 'video' || !media.coverUrl) {
        return null
      }

      if (media.coverUrl.startsWith('https://')) {
        return media.coverUrl
      }

      return uploadBlob(await blobForUpload(media.coverUrl, `cover-${index + 1}`), `cover-${index + 1}.png`)
    })
  )
