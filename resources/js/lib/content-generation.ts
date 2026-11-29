import type { ContentGeneration, ImageGenerationBatch } from '@/types/narvia-types'

/** How often the dialog asks the server whether the generation has moved on. */
export const GENERATION_POLL_MS = 1500

/** A queued row that never moves usually means no worker is running. */
export const GENERATION_WAIT_MS = 3 * 60 * 1000

export type GenerationProgress = {
  /** 0 = reading, 1 = sending, 2 = writing, 3 = images, 4 = applying. */
  stageIndex: number
  imageProgress?: { completed: number; total: number } | null
}

export type GeneratedContent = {
  versionId: number
  title: string
  headline: string
  opening: string
  caption: string
  hashtags: string
  slideHeadlines: string[] | null
  slideBodies: string[] | null
  category: string | null
  /** One URL per slide, by position; `null` where the provider drew nothing. */
  mediaUrls: (string | null)[]
  /** Text was saved, but the image batch failed; the wizard must not silently drop slides. */
  imageError: string | null
}

import { apiHeaders } from '@/lib/http'

/** One JSON call, tagged so Laravel's CSRF middleware accepts it. */
export const contentRequest = async <T,>(method: string, url: string, body?: unknown, signal?: AbortSignal): Promise<T> => {
  const response = await fetch(url, {
    method,
    credentials: 'same-origin',
    headers: apiHeaders(body !== undefined),
    ...(body === undefined ? {} : { body: JSON.stringify(body) }),
    ...(signal === undefined ? {} : { signal })
  })

  if (!response.ok) {
    if (response.status === 401 || response.status === 419) {
      throw new Error('Your session has expired. Refresh the page and sign in again.')
    }

    const payload = (await response.json().catch(() => null)) as { message?: string } | null

    throw new Error(payload?.message ?? `Request failed (HTTP ${response.status}).`)
  }

  return (await response.json()) as T
}

const sleep = (ms: number) => new Promise((resolve) => window.setTimeout(resolve, ms))

/**
 * Draw exactly one slide, on demand, from the media tab.
 *
 * Same endpoint the create flow uses, narrowed to one index and marked `replace` because the
 * operator is deliberately overwriting the picture that slide already has.
 */
export const drawSlideImage = async ({
  contentId,
  versionId,
  slideIndex,
  style
}: {
  contentId: number
  versionId: number
  slideIndex: number
  style?: string
}): Promise<string> => {
  const started = await contentRequest<{ data: ImageGenerationBatch }>(
    'POST',
    `/api/v1/contents/${contentId}/image-generations/batches`,
    {
      version_id: versionId,
      slide_indexes: [slideIndex],
      replace: true,
      ...(style === undefined ? {} : { style })
    }
  )

  let batch = started.data
  const deadline = Date.now() + GENERATION_WAIT_MS

  while (batch.status !== 'completed' && batch.status !== 'partial' && batch.status !== 'failed') {
    if (Date.now() >= deadline) {
      throw new Error('This image is taking longer than usual. Check the slide again in a moment.')
    }

    await sleep(GENERATION_POLL_MS)
    batch = (
      await contentRequest<{ data: ImageGenerationBatch }>(
        'GET',
        `/api/v1/contents/${contentId}/image-generations/batches/${batch.id}`
      )
    ).data
  }

  const url = batch.items.find((item) => item.slide_index === slideIndex && item.url !== null)?.url ?? null

  if (url === null) {
    throw new Error(batch.error ?? 'The slide image could not be generated.')
  }

  return url
}

/**
 * Draw one slide image directly from the wizard's live text/prompt, without requiring a saved draft.
 *
 * Works for manual mode, Single Image posts, and unsaved Carousel slides alike.
 */
export const generateSlideImage = async ({
  prompt,
  headline,
  body,
  caption,
  aspect,
  style,
  role,
  slideIndex
}: {
  prompt?: string
  headline?: string
  body?: string
  caption?: string
  aspect: string
  style?: string
  role: 'single' | 'cover' | 'content' | 'cta'
  slideIndex: number
}): Promise<string> => {
  const response = await contentRequest<{ data: { url: string } }>(
    'POST',
    '/api/v1/images/generate',
    {
      ...(prompt !== undefined && prompt.trim() !== '' ? { prompt: prompt.trim() } : {}),
      ...(headline !== undefined && headline.trim() !== '' ? { headline: headline.trim() } : {}),
      ...(body !== undefined && body.trim() !== '' ? { body: body.trim() } : {}),
      ...(caption !== undefined && caption.trim() !== '' ? { caption: caption.trim() } : {}),
      aspect,
      role,
      slide_index: slideIndex,
      ...(style === undefined ? {} : { style })
    }
  )

  return response.data.url
}

/**
 * The expensive half of Create: ask the model for a full version, select it, then draw the slides
 * that have no picture. Shared with Sentiment so both surfaces spend the same calls and obey the
 * same timeout.
 *
 * Image generation is the only step whose errors are swallowed: the text is already saved, and a
 * provider outage must not throw it away.
 */
export type ImageSource = 'ai' | 'google_image'

export const generateContent = async ({
  contentId,
  versionId,
  slides,
  seedMedia,
  style,
  imageSource,
  onPhase,
  onProgress,
  instructions,
  stance
}: {
  contentId: number
  versionId: number
  slides: number
  seedMedia: string[]
  /** The style chosen in the reference step; the server falls back to the content's own. */
  style?: string
  /** Where slide images come from: AI artwork (`ai`) or Serper Google Images (`google_image`). */
  imageSource?: ImageSource
  onPhase?: (phase: 'writing' | 'drawing') => void
  onProgress?: (progress: GenerationProgress) => void
  instructions?: string
  stance?: 'contra' | 'pro'
}): Promise<GeneratedContent> => {
  onPhase?.('writing')
  onProgress?.({ stageIndex: 1, imageProgress: null })
  const started = await contentRequest<{ data: ContentGeneration }>(
    'POST',
    `/api/v1/contents/${contentId}/generations`,
    {
      version_id: versionId,
      scope: 'all',
      ...(instructions === undefined ? {} : { instructions }),
      ...(stance === undefined ? {} : { stance })
    }
  )

  let generation = started.data
  if (generation.status === 'processing') {
    onProgress?.({ stageIndex: 2, imageProgress: null })
  }
  const deadline = Date.now() + GENERATION_WAIT_MS

  while (generation.status === 'pending' || generation.status === 'processing') {
    if (Date.now() >= deadline) {
      throw new Error(
        'The generation did not start. The queue worker is probably not running; ask an operator to start it.'
      )
    }

    await sleep(GENERATION_POLL_MS)
    generation = (
      await contentRequest<{ data: ContentGeneration }>(
        'GET',
        `/api/v1/contents/${contentId}/generations/${generation.id}`
      )
    ).data

    if (generation.status === 'processing') {
      onProgress?.({ stageIndex: 2, imageProgress: null })
    }
  }

  if (generation.status === 'failed' || generation.output === null || generation.version_id === null) {
    throw new Error(generation.error ?? 'The provider returned no draft.')
  }

  const aiVersionId = generation.version_id
  onPhase?.('drawing')

  const isCarousel = slides > 1
  const mediaUrls: (string | null)[] = Array.from({ length: slides }, (_, index) => seedMedia[index] ?? null)
  const missing = mediaUrls.map((url, index) => (url === null ? index : -1)).filter((index) => index >= 0)
  const needsImages = (isCarousel || imageSource === 'google_image') && missing.length > 0

  if (needsImages) {
    onProgress?.({ stageIndex: 3, imageProgress: { completed: 0, total: missing.length } })
  } else {
    onProgress?.({ stageIndex: 4, imageProgress: null })
  }

  await contentRequest('PATCH', `/api/v1/contents/${contentId}/selected-version`, { version_id: aiVersionId })

  let imageError: string | null = null

  if (needsImages) {
    try {
      const startedBatch = await contentRequest<{ data: ImageGenerationBatch }>(
        'POST',
        `/api/v1/contents/${contentId}/image-generations/batches`,
        {
          version_id: aiVersionId,
          slide_indexes: missing,
          ...(imageSource === undefined ? {} : { image_source: imageSource }),
          ...(style === undefined || imageSource === 'google_image' ? {} : { style })
        }
      )

      let batch = startedBatch.data
      const reportBatch = (current: ImageGenerationBatch) => {
        const done = current.items.filter((item) => item.status === 'completed' || item.status === 'failed').length
        onProgress?.({ stageIndex: 3, imageProgress: { completed: done, total: missing.length } })
      }
      reportBatch(batch)

      while (batch.status !== 'completed' && batch.status !== 'partial' && batch.status !== 'failed') {
        await sleep(GENERATION_POLL_MS)
        batch = (
          await contentRequest<{ data: ImageGenerationBatch }>(
            'GET',
            `/api/v1/contents/${contentId}/image-generations/batches/${batch.id}`
          )
        ).data
        reportBatch(batch)
      }

      batch.items.forEach((item) => {
        if (item.url !== null) {
          mediaUrls[item.slide_index] = item.url
        }
      })

      if (batch.status === 'failed' || batch.status === 'partial') {
        imageError = batch.error ?? 'Some slide images could not be generated.'
      }
    } catch (caught) {
      // The text version is already saved; report the image failure without discarding it.
      imageError = caught instanceof Error ? caught.message : 'The slide images could not be generated.'
    }
  }

  onProgress?.({ stageIndex: 4, imageProgress: null })

  const output = generation.output

  return {
    versionId: aiVersionId,
    title: output.headline,
    headline: output.headline,
    opening: output.supporting_text ?? '',
    caption: output.caption,
    hashtags: output.hashtags.join(' '),
    slideHeadlines: output.slide_headlines,
    slideBodies: output.slide_bodies,
    category: output.cover_category,
    mediaUrls,
    imageError
  }
}
