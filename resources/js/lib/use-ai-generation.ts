import { useCallback, useEffect, useRef, useState } from 'react'

import type {
  AiGenerationStatus,
  ContentGeneration,
  ImageGenerationBatch,
  InstagramPost,
  NewsItem
} from '@/types/narvia-types'

/** How often the dialog asks the server whether the generation has moved on. */
const POLL_MS = 1500

/**
 * How long one generation may stay `pending` or `processing` before the wait is called off.
 *
 * Every endpoint here only reads a row that a queue worker advances. With no worker running the row
 * never moves, and the dialog sat on "writing the draft" forever — which reads as slow rather than
 * broken. The ceiling is longer than the job's own timeout so a slow provider still finishes; past
 * it, the operator is told what is actually wrong.
 */
const GENERATION_WAIT_MS = 3 * 60 * 1000

type GeneratedDraft = {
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
}

/** The wire shape of a saved content, cut down to what this flow needs. */
type SavedContent = { id: number; selected_version_id: number | null }

/**
 * One JSON call, tagged so Laravel's CSRF middleware accepts it.
 *
 * The token is read from the cookie the server set; Inertia's own router does the same, but these
 * calls happen inside a dialog that must not navigate.
 */
const request = async <T,>(method: string, url: string, body?: unknown): Promise<T> => {
  const response = await fetch(url, {
    method,
    headers: {
      Accept: 'application/json',
      'X-Requested-With': 'XMLHttpRequest',
      // `(?:^|;\s*)` anchors the name so the logout cookie `XSRF-TOKEN-DELETED` is not read instead.
      'X-XSRF-TOKEN': decodeURIComponent(document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/)?.[1] ?? ''),
      ...(body === undefined ? {} : { 'Content-Type': 'application/json' })
    },
    ...(body === undefined ? {} : { body: JSON.stringify(body) })
  })

  if (!response.ok) {
    const payload = (await response.json().catch(() => null)) as { message?: string } | null

    throw new Error(payload?.message ?? `Request failed (HTTP ${response.status}).`)
  }

  return (await response.json()) as T
}

const sleep = (ms: number) => new Promise((resolve) => window.setTimeout(resolve, ms))

/**
 * The generated draft, from a real text generation and a real image batch.
 *
 * The order is: save a draft, let the model write it, pick that version, then draw the slides that
 * have no picture yet. Each step needs the one before it — the AI version hangs from the content,
 * and the image batch writes into the version the content has selected.
 *
 * An image provider that fails does not throw the text away: the draft opens with the copy the model
 * wrote and the Media step asks for the missing photos. That is why the batch is the only step whose
 * errors are swallowed here.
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
  reference: { kind: 'news' | 'instagram'; id: string } | null
  slideCount: number
  onGenerated: (draft: Partial<Record<string, unknown>>) => void
  onContentCreated: (contentId: number) => void
}) => {
  const [status, setStatus] = useState<AiGenerationStatus | 'idle'>('idle')
  const [error, setError] = useState<string | null>(null)
  const running = useRef(false)
  // Bumped by `reset`, so a run the operator cancelled cannot write its result into the wizard.
  const run = useRef(0)

  // The caller starts the flow in the same handler that picked the reference, so state has not
  // committed yet; the picked value is passed in rather than read from the stale closure.
  const start = useCallback(async (
    picked?: { kind: 'news' | 'instagram'; id: string } | null,
    existingContentId?: number | null
  ) => {
    const chosen = picked ?? reference

    if (running.current) {
      return
    }

    running.current = true
    setStatus('pending')
    setError(null)

    const runId = run.current
    const cancelled = () => runId !== run.current

    const article = chosen?.kind === 'news' ? news.find((item) => String(item.id) === chosen.id) ?? null : null
    // A post works like an article: its first picture is the cover. Its other pictures are drawn
    // instead, because a reference's own slides rarely match the copy the model writes.
    const post = chosen?.kind === 'instagram' ? posts.find((entry) => String(entry.id) === chosen.id) ?? null : null
    const title = article?.title ?? post?.headline ?? 'Untitled draft'
    const isCarousel = slideCount > 1
    // The save validator accepts two to five slides on a carousel; every slot gets a placeholder
    // the model fills, so the request never has to be padded up.
    const slides = isCarousel ? Math.max(2, slideCount) : 1
    // Only an absolute https picture may reach the save payload; a seeded relative asset is not one,
    // so a single-image draft opens on Media asking for the photo the way a manual draft does.
    const cover = article?.imageUrl ?? post?.image_urls[0] ?? null
    const seedMedia = cover !== null && cover.startsWith('https://') ? [cover] : []

    try {
      // 1. A draft to hang the AI version from. The slide arrays are placeholders: the model
      //    rewrites them, but the server needs the slot count before it is asked. A retry reuses
      //    the draft an earlier attempt already saved instead of leaving it behind as an orphan.
      const seed = {
        title,
        content_type: isCarousel ? 'Carousel' : 'Single Image',
        aspect: '4/5',
        headline: title,
        // An Instagram reference has no article summary and the save endpoint requires a caption.
        caption: article?.summary || post?.caption || title,
        hashtags: post?.hashtags ?? [],
        media_url: seedMedia[0] ?? null,
        news_source: article?.source ?? null,
        news_url: article?.url ?? null,
        supporting_text: article?.summary ?? post?.opening ?? null,
        cover_handle: null,
        slide_headlines: isCarousel ? Array.from({ length: slides }, () => '') : [],
        slide_bodies: isCarousel ? Array.from({ length: slides }, () => '') : [],
        slide_media_urls: isCarousel ? Array.from({ length: slides }, (_, index) => seedMedia[index] ?? '') : [],
        targets:
          accountId === null
            ? []
            : [{ account_id: accountId, template_id: templateId, media_urls: seedMedia }],
        draft_ready: false
      }
      const created = await request<{ data: SavedContent }>(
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

      // 2. Ask the model to write it.
      const started = await request<{ data: ContentGeneration }>(
        'POST',
        `/api/v1/contents/${contentId}/generations`,
        { version_id: versionId, scope: 'all' }
      )

      // 3. Wait for the answer. The deadline is real time, not a poll count: the interval is fixed,
      //    but a slow network must not be able to stretch the wait.
      let generation = started.data
      const deadline = Date.now() + GENERATION_WAIT_MS

      while (generation.status === 'pending' || generation.status === 'processing') {
        if (cancelled()) {
          return
        }

        const timedOut = Date.now() >= deadline

        if (timedOut) {
          throw new Error(
            'The generation did not start. The queue worker is probably not running; ask an operator to start it.'
          )
        }

        await sleep(POLL_MS)
        generation = (
          await request<{ data: ContentGeneration }>(
            'GET',
            `/api/v1/contents/${contentId}/generations/${generation.id}`
          )
        ).data
      }

      if (generation.status === 'failed' || generation.output === null || generation.version_id === null) {
        throw new Error(generation.error ?? 'The provider returned no draft.')
      }

      const aiVersionId = generation.version_id

      // 4. Choosing is the operator's act everywhere else, so the flow performs it explicitly
      //    rather than letting the job select its own output.
      await request('PATCH', `/api/v1/contents/${contentId}/selected-version`, { version_id: aiVersionId })

      // 5. Draw the slides that have no picture, then merge the batch's results over the seed.
      const mediaUrls: (string | null)[] = Array.from({ length: slides }, (_, index) => seedMedia[index] ?? null)
      const missing = mediaUrls.map((url, index) => (url === null ? index : -1)).filter((index) => index >= 0)

      if (isCarousel && missing.length > 0) {
        try {
          const startedBatch = await request<{ data: ImageGenerationBatch }>(
            'POST',
            `/api/v1/contents/${contentId}/image-generations/batches`,
            { version_id: aiVersionId, slide_indexes: missing }
          )

          let batch = startedBatch.data

          while (batch.status !== 'completed' && batch.status !== 'partial' && batch.status !== 'failed') {
            if (cancelled()) {
              return
            }

            await sleep(POLL_MS)
            batch = (
              await request<{ data: ImageGenerationBatch }>(
                'GET',
                `/api/v1/contents/${contentId}/image-generations/batches/${batch.id}`
              )
            ).data
          }

          batch.items.forEach((item) => {
            if (item.url !== null) {
              mediaUrls[item.slide_index] = item.url
            }
          })
        } catch {
          // The text is already written and saved; a picture provider outage must not discard it.
        }
      }

      if (cancelled()) {
        return
      }

      const output = generation.output
      const draft: GeneratedDraft = {
        title: output.headline,
        headline: output.headline,
        opening: output.supporting_text ?? '',
        caption: output.caption,
        hashtags: output.hashtags.join(' '),
        slideHeadlines: output.slide_headlines,
        slideBodies: output.slide_bodies,
        category: output.cover_category,
        mediaUrls
      }

      setStatus('completed')
      onGenerated(draft as Partial<Record<string, unknown>>)
    } catch (caught) {
      setStatus('failed')
      setError(caught instanceof Error ? caught.message : 'The draft could not be generated.')
    } finally {
      // Only the current run releases the guard; a cancelled run that finishes late must not let a
      // third start run beside the one already in flight.
      if (run.current === runId) {
        running.current = false
      }
    }
  }, [accountId, templateId, news, posts, reference, slideCount, onGenerated, onContentCreated])

  // Starting twice for one mount is the common React reflex bug, so the ref guards it; `start` is
  // also the retry action, which is why it is returned.
  useEffect(() => {
    return () => {
      running.current = false
    }
  }, [])

  // Cancels the active run: the dialog's Cancel and a retry both call this, so a late answer from
  // the run the operator abandoned never opens the wizard on the wrong article.
  const reset = useCallback(() => {
    run.current += 1
    running.current = false
    setStatus('idle')
    setError(null)
  }, [])

  return { status, error, start, reset }
}
