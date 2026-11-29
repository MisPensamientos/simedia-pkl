import { useCallback, useEffect, useRef, useState } from 'react'

import { contentRequest, generateContent, type ImageSource } from '@/lib/content-generation'
import type { AiGenerationStatus, InstagramPost, NewsItem } from '@/types/narvia-types'
import type { WizardReference } from '@/types/wizard'

/** The wire shape of a saved content, cut down to what this flow needs. */
type SavedContent = { id: number; selected_version_id: number | null }

/**
 * The generated draft, from a real text generation and a real image batch.
 *
 * The order is: save a draft, let the model write it, pick that version, then draw the slides that
 * have no picture yet. The expensive half lives in `content-generation.ts`, shared with Sentiment.
 */
export const useAiGeneration = ({
  accountId,
  templateId,
  news,
  posts,
  reference,
  slideCount,
  onGenerated,
  onContentCreated
}: {
  accountId: number | null
  /** The design the chosen account publishes with, saved with the seed so the draft has one. */
  templateId: string | null
  news: NewsItem[]
  /** The reference posts the picker offers; an Instagram pick is looked up here. */
  posts: InstagramPost[]
  reference: WizardReference
  slideCount: number
  onGenerated: (draft: Partial<Record<string, unknown>>) => void
  onContentCreated: (contentId: number) => void
}) => {
  const [status, setStatus] = useState<AiGenerationStatus | 'idle'>('idle')
  const [activeStage, setActiveStage] = useState(0)
  const [imageProgress, setImageProgress] = useState<{ completed: number; total: number } | null>(null)
  const [error, setError] = useState<string | null>(null)
  const running = useRef(false)
  // Bumped by `reset`, so a run the operator cancelled cannot write its result into the wizard.
  const run = useRef(0)

  const start = useCallback(async (
    picked?: WizardReference,
    existingContentId?: number | null,
    imageStyle?: string | null,
    imageSource?: ImageSource,
    options?: { instructions?: string; stance?: 'pro' | 'contra' }
  ) => {
    const chosen = picked ?? reference

    if (running.current) {
      return
    }

    running.current = true
    setStatus('pending')
    setActiveStage(0)
    setImageProgress(null)
    setError(null)

    const runId = run.current
    const cancelled = () => runId !== run.current

    const article = chosen?.kind === 'news' ? news.find((item) => String(item.id) === chosen.id) ?? null : null
    const post = chosen?.kind === 'instagram' ? posts.find((entry) => String(entry.id) === chosen.id) ?? null : null
    const scraped = chosen?.kind === 'url' ? chosen.scraped : null
    const title = article?.title ?? scraped?.title ?? post?.headline ?? 'Untitled draft'
    const isValidMediaUrl = (url: string | null | undefined): url is string =>
      typeof url === 'string' && (url.startsWith('https://') || url.startsWith('http://') || url.startsWith('/'))
    const scrapedItems = (scraped?.mediaItems ?? []).filter((entry) => isValidMediaUrl(entry.url))
    const sourceVideoUrl =
      post?.type === 'Reels' && isValidMediaUrl(post.video_url)
        ? post.video_url
        : scrapedItems.length === 1 && scrapedItems[0].type === 'video'
          ? scrapedItems[0].url
          : isValidMediaUrl(scraped?.videoUrl)
            ? scraped.videoUrl
            : null
    const isReel = sourceVideoUrl !== null && scrapedItems.length <= 1
    const reelCarousel = isReel && slideCount > 1
    const isCarousel = slideCount > 1 || scrapedItems.length > 1
    const slides = isCarousel ? Math.max(2, slideCount, scrapedItems.length) : 1
    const scrapedImages = (scraped?.imageUrls ?? []).filter(isValidMediaUrl).slice(0, slides)
    const cover = article?.imageUrl ?? scrapedImages[0] ?? scraped?.imageUrl ?? post?.image_urls[0] ?? null
    const seedMedia = scrapedItems.length > 0
      ? scrapedItems.slice(0, slides).map((entry) => entry.url)
      : isReel
        ? [sourceVideoUrl]
        : scrapedImages.length > 0
          ? scrapedImages
          : isValidMediaUrl(cover)
            ? [cover]
            : []
    const slideMediaTypes = scrapedItems.length > 0
      ? Array.from({ length: slides }, (_, index) => scrapedItems[index]?.type ?? 'image')
      : undefined
    const slideCovers = scrapedItems.length > 0
      ? Array.from({ length: slides }, (_, index) => scrapedItems[index]?.coverUrl ?? '')
      : isReel && cover !== null
        ? [cover, ...Array.from({ length: Math.max(0, slides - 1) }, () => '')]
        : []

    try {
      const seed = {
        title,
        content_type: isReel && !reelCarousel ? 'Reels' : isCarousel ? 'Carousel' : 'Single Image',
        aspect: isReel && !reelCarousel ? '9/16' : '4/5',
        headline: title,
        caption: article?.summary || scraped?.summary || post?.caption || title,
        hashtags: post?.hashtags ?? [],
        media_url: seedMedia[0] ?? null,
        image_style: imageStyle ?? 'photo',
        news_source: article?.source ?? scraped?.source ?? null,
        news_url: article?.url ?? scraped?.url ?? null,
        supporting_text: article?.summary ?? scraped?.summary ?? post?.opening ?? null,
        cover_handle: null,
        slide_headlines: isCarousel ? Array.from({ length: slides }, () => '') : [],
        slide_bodies: isCarousel ? Array.from({ length: slides }, () => '') : [],
        slide_media_urls: isCarousel ? Array.from({ length: slides }, (_, index) => seedMedia[index] ?? '') : [],
        ...(slideMediaTypes ? { slide_media_types: slideMediaTypes } : {}),
        slide_covers: slideCovers,
        targets:
          accountId === null
            ? []
            : [{ account_id: accountId, template_id: templateId, media_urls: seedMedia }],
        draft_ready: false
      }
      const created = await contentRequest<{ data: SavedContent }>(
        existingContentId === null || existingContentId === undefined ? 'POST' : 'PATCH',
        existingContentId === null || existingContentId === undefined
          ? '/api/v1/contents'
          : `/api/v1/contents/${existingContentId}`,
        seed
      )

      if (cancelled()) {
        return
      }

      const contentId = created.data.id
      const versionId = created.data.selected_version_id ?? undefined

      onContentCreated(contentId)

      if (versionId === undefined) {
        throw new Error('The draft was saved without a text version.')
      }

      const draft = await generateContent({
        contentId,
        versionId,
        slides,
        seedMedia,
        style: imageStyle ?? undefined,
        imageSource,
        instructions: options?.instructions?.trim() || undefined,
        stance: options?.stance,
        onProgress: (progress) => {
          if (cancelled()) {
            return
          }

          setActiveStage(progress.stageIndex)
          setImageProgress(progress.imageProgress ?? null)
        }
      })

      if (cancelled()) {
        return
      }

      const imageError = (draft as { imageError?: string | null }).imageError ?? null

      if (imageError !== null) {
        setStatus('failed')
        setError('The text was saved, but the slide images could not be generated: '.concat(imageError))

        return
      }

      setStatus('completed')
      onGenerated(draft as Partial<Record<string, unknown>>)
    } catch (caught) {
      setStatus('failed')
      setError(caught instanceof Error ? caught.message : 'The draft could not be generated.')
    } finally {
      if (run.current === runId) {
        running.current = false
      }
    }
  }, [accountId, templateId, news, posts, reference, slideCount, onGenerated, onContentCreated])

  useEffect(() => {
    return () => {
      running.current = false
    }
  }, [])

  const reset = useCallback(() => {
    run.current += 1
    running.current = false
    setStatus('idle')
    setActiveStage(0)
    setImageProgress(null)
    setError(null)
  }, [])

  return { status, activeStage, imageProgress, error, start, reset }
}
