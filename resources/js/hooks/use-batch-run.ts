import { useEffect, useState } from 'react'

import { toast } from 'sonner'

import { apiRequest } from '@/lib/http'
import type { BatchRun } from '@/components/simedia/batch/types'
import { CONTENT_BANK_ACCOUNT_ID } from '@/components/simedia/create/CreatePickDialog'
import { formatLabelForUploads } from '@/components/simedia/create/CreateUploadStep'
import type { SetupResult } from '@/components/simedia/create/CreateSetupDialog'
import type { InstagramPost, NewsItem } from '@/types/narvia-types'

const BATCH_POLL_INTERVAL_MS = 2_500

type BatchAssignmentPayload = {
  account_id: number | null
  reference_id?: number
  reference_label: string
  reference_source: string | null
  reference_url: string | null
  reference_image: string | null
  reference_summary: string
}

const buildBatchAssignments = (
  result: SetupResult,
  news: NewsItem[],
  instagramPosts: InstagramPost[]
): BatchAssignmentPayload[] =>
  result.assignments.flatMap<BatchAssignmentPayload>(({ accountId, reference: ref }) => {
    const isContentBank = accountId === CONTENT_BANK_ACCOUNT_ID
    const acct = isContentBank ? null : result.accounts.find((entry) => entry.id === accountId) ?? null

    if (!isContentBank && !acct) {
      return []
    }

    const resolvedAccountId = acct ? Number(acct.id) : null

    if (ref.kind === 'news') {
      const item = news.find((entry) => String(entry.id) === ref.id)

      if (!item) {
        return []
      }

      return [
        {
          account_id: resolvedAccountId,
          reference_id: item.id,
          reference_label: item.title,
          reference_source: item.source,
          reference_url: item.url,
          reference_image: item.imageUrl,
          reference_summary: item.summary || item.title
        }
      ]
    }

    if (ref.kind === 'instagram') {
      const post = instagramPosts.find((entry) => String(entry.id) === ref.id)

      if (!post) {
        return []
      }

      return [
        {
          account_id: resolvedAccountId,
          reference_id: post.id,
          reference_label: post.headline,
          reference_source: post.handle ?? 'Instagram',
          reference_url: post.short_code ? `https://www.instagram.com/p/${post.short_code}/` : null,
          reference_image: post.preview_urls[0] ?? post.image_urls[0] ?? null,
          reference_summary: post.caption || post.headline
        }
      ]
    }

    if (ref.kind !== 'url') {
      return []
    }

    return [
      {
        account_id: resolvedAccountId,
        reference_label: ref.scraped.title,
        reference_source: ref.scraped.source,
        reference_url: ref.scraped.url,
        reference_image: ref.scraped.imageUrl,
        reference_summary: ref.scraped.summary || ref.scraped.title
      }
    ]
  })

/**
 * Manages multi-account / multi-reference batch submission, status polling, and retry.
 */
export const useBatchRun = ({
  active,
  news,
  instagramPosts,
  onCompleted,
  messages
}: {
  active: boolean
  news: NewsItem[]
  instagramPosts: InstagramPost[]
  onCompleted: (run: BatchRun) => void
  messages: {
    pollError: string
    startError: string
    retryError: string
  }
}) => {
  const [batchRun, setBatchRun] = useState<BatchRun | null>(null)
  const [batchError, setBatchError] = useState<string | null>(null)
  const [retryingBatch, setRetryingBatch] = useState(false)

  useEffect(() => {
    if (!active || !batchRun) {
      return
    }

    if (!['queued', 'running'].includes(batchRun.status)) {
      return
    }

    let cancelled = false
    const timer = window.setTimeout(async () => {
      try {
        const payload = await apiRequest<{ data: BatchRun }>('GET', `/api/v1/batches/${batchRun.id}`)

        if (cancelled) {
          return
        }

        setBatchRun(payload.data)

        if (payload.data.status === 'completed') {
          onCompleted(payload.data)
        }
      } catch (caught) {
        if (!cancelled) {
          setBatchError(caught instanceof Error ? caught.message : messages.pollError)
        }
      }
    }, BATCH_POLL_INTERVAL_MS)

    return () => {
      cancelled = true
      window.clearTimeout(timer)
    }
  }, [active, batchRun])

  const startBatch = async (result: SetupResult): Promise<void> => {
    setBatchError(null)
    setBatchRun(null)

    if (result.mode === 'upload') {
      const uploaded = result.uploadedMedia ?? []
      const format = formatLabelForUploads(uploaded)
      const context = (result.uploadContext ?? '').trim()
      const derivedTitle =
        (result.uploadTitle ?? '').trim() ||
        context.split(/\r?\n/)[0]?.trim().slice(0, 120) ||
        'Uploaded post'
      const firstImage = uploaded[0]?.coverUrl ?? uploaded[0]?.url ?? null
      const targets: (number | null)[] = result.contentBank
        ? [null]
        : result.accounts.map((account) => Number(account.id))

      const uploadAssignments: BatchAssignmentPayload[] = targets.map((accountId) => ({
        account_id: accountId,
        reference_label: derivedTitle,
        reference_source: null,
        reference_url: null,
        reference_image: firstImage,
        reference_summary: context
      }))

      try {
        const payload = await apiRequest<{ data: BatchRun }>('POST', '/api/v1/batches', {
          reference_type: 'upload',
          format,
          slide_count: format === 'Carousel' ? uploaded.length : null,
          uploaded_media: uploaded.map((item) => ({
            url: item.url,
            kind: item.kind,
            cover_url: item.coverUrl
          })),
          apply_template: result.applyTemplate ?? false,
          auto_publish_mode: result.contentBank ? 'review' : (result.autoPublishMode ?? 'review'),
          stagger_minutes: result.autoPublishMode === 'stagger' ? (result.staggerMinutes ?? 10) : null,
          custom_instructions: result.customInstructions.trim() || null,
          stance: result.stance === 'neutral' ? null : result.stance,
          assignments: uploadAssignments
        })

        setBatchRun(payload.data)

        if (payload.data.status === 'completed') {
          onCompleted(payload.data)
        }
      } catch (caught) {
        const message = caught instanceof Error ? caught.message : messages.startError
        setBatchError(message)
        toast.error(message)
      }

      return
    }

    const apiAssignments = buildBatchAssignments(result, news, instagramPosts)

    try {
      const payload = await apiRequest<{ data: BatchRun }>('POST', '/api/v1/batches', {
        reference_type: 'multi',
        format: result.slideCount > 1 ? 'Carousel' : 'Single Image',
        slide_count: result.slideCount > 1 ? result.slideCount : null,
        image_style: result.slideCount > 1 && result.mode === 'ai' ? result.imageStyle : null,
        image_source: result.mode === 'google_image' ? 'google_image' : 'ai',
        custom_instructions: result.customInstructions.trim() || null,
        stance: result.stance === 'neutral' ? null : result.stance,
        assignments: apiAssignments
      })

      setBatchRun(payload.data)

      if (payload.data.status === 'completed') {
        onCompleted(payload.data)
      }
    } catch (caught) {
      const message = caught instanceof Error ? caught.message : messages.startError
      setBatchError(message)
      toast.error(message)
    }
  }

  const retryFailedBatch = async (): Promise<void> => {
    if (!batchRun) {
      return
    }

    setRetryingBatch(true)
    setBatchError(null)

    try {
      const payload = await apiRequest<{ data: BatchRun }>('POST', `/api/v1/batches/${batchRun.id}/retry`)
      setBatchRun(payload.data)
    } catch (caught) {
      const message = caught instanceof Error ? caught.message : messages.retryError
      setBatchError(message)
      toast.error(message)
    } finally {
      setRetryingBatch(false)
    }
  }

  const resetBatch = (): void => {
    setBatchRun(null)
    setBatchError(null)
  }

  return {
    batchRun,
    batchError,
    retryingBatch,
    startBatch,
    retryFailedBatch,
    resetBatch
  }
}
