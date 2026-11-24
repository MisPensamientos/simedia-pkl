import { useEffect, useRef, useState } from 'react'

import { router } from '@inertiajs/react'

import { useLocale } from '@/components/LocaleProvider'
import AiProcessView from '@/components/simedia/create/AiProcessView'
import { useCreate } from '@/components/simedia/create/CreateProvider'
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog'
import { contentRequest, generateContent } from '@/lib/content-generation'
import { articleStanceInstructions, stanceInstructions } from '@/lib/sentiment'
import { draftFromContent } from '@/lib/wizard'
import type { Content } from '@/types/narvia-types'
import type { SentimentGenerationRequest } from '@/types/sentiment'

type Status = 'running' | 'done' | 'failed'

/**
 * The AI wizard lives in its own dialog, separate from the detail that started it.
 *
 * A seed is written once; retries reuse its content id so a failed provider call cannot leave a
 * second draft behind. The detail is already closed by the time this mounts.
 */
export const GenerationDialog = ({
  request,
  onClose
}: {
  request: SentimentGenerationRequest
  onClose: () => void
}) => {
  const { openCreate } = useCreate()
  const { t } = useLocale()
  const [status, setStatus] = useState<Status>('running')
  const [phase, setPhase] = useState<'writing' | 'drawing' | null>('writing')
  const [error, setError] = useState<string | null>(null)
  const content = useRef<Content | null>(null)
  const started = useRef(false)
  const mounted = useRef(true)

  const title = request.kind === 'post' ? request.post.handle ?? t('Instagram post') : request.article.title
  const sourceTitle = request.kind === 'post' ? title : request.article.title
  const instructions =
    request.kind === 'post'
      ? stanceInstructions(request.stance, {
          platform: request.post.platform,
          customPrompt: request.promptMode === 'custom' ? request.customPrompt : undefined
        })
      : articleStanceInstructions(request.stance, request.article)

  const run = async () => {
    setStatus('running')
    setPhase('writing')
    setError(null)

    try {
      if (content.current === null) {
        if (request.kind === 'post') {
          const response = await contentRequest<{ data: { content: Content } }>(
            'POST',
            `/api/v1/sentiment-posts/${request.post.id}/contents`,
            {
              stance: request.stance,
              account_id: request.accountId,
              slides: request.slides
            }
          )
          content.current = response.data.content
        } else {
          const response = await contentRequest<{ data: Content }>(
            'POST',
            `/api/v1/news/${request.article.id}/contents`,
            {
              stance: request.stance,
              account_id: request.accountId,
              slides: request.slides
            }
          )
          content.current = response.data
        }
      }

      const seeded = content.current

      if (seeded === null || seeded.selected_version_id === null) {
        throw new Error(t('The draft was saved without a text version.'))
      }

      await generateContent({
        contentId: seeded.id,
        versionId: seeded.selected_version_id,
        slides: request.slides,
        seedMedia: seeded.media_url === null ? [] : [seeded.media_url],
        onPhase: setPhase,
        instructions,
        stance: request.stance
      })

      const fresh = await contentRequest<{ data: Content }>('GET', `/api/v1/contents/${seeded.id}`)
      content.current = fresh.data

      if (mounted.current) {
        setStatus('done')
        setPhase(null)

        if (request.kind === 'post') {
          router.reload({ only: ['posts'] })
        }
      }
    } catch (caught) {
      if (mounted.current) {
        setStatus('failed')
        setPhase(null)
        setError(caught instanceof Error ? caught.message : t('The draft could not be generated.'))
      }
    }
  }

  useEffect(() => {
    mounted.current = true

    if (!started.current) {
      started.current = true
      void run()
    }

    return () => {
      mounted.current = false
    }
    // The request is fixed for the life of this dialog.
  }, [])

  const openDraft = () => {
    if (content.current === null) {
      return
    }

    sessionStorage.setItem(
      `simedia:edit-draft:${content.current.id}`,
      JSON.stringify(draftFromContent(content.current, request.accountHandle))
    )
    sessionStorage.setItem(`simedia:open-at:${content.current.id}`, 'media')
    onClose()
    openCreate(content.current.id)
  }

  return (
    <Dialog open onOpenChange={(open) => !open && onClose()}>
      <DialogContent className='w-[770px]! max-w-[calc(100vw-2rem)]! gap-0 p-0'>
        <div className='border-border flex flex-col gap-1 border-b px-5 pt-5 pr-12 pb-3'>
          <DialogTitle className='font-heading text-2xl leading-8 font-semibold'>{t('Generate with AI')}</DialogTitle>
          <DialogDescription className='sr-only'>{t('Writing the draft from “{title}”.', { title: sourceTitle })}</DialogDescription>
        </div>

        <AiProcessView
          sourceTitle={sourceTitle}
          status={status === 'done' ? 'completed' : status === 'failed' ? 'failed' : 'processing'}
          error={error}
          activeStage={status === 'done' ? 5 : status === 'failed' ? 0 : phase === 'drawing' ? 3 : 2}
          onDone={openDraft}
          onCancel={onClose}
          onRetry={() => void run()}
        />
      </DialogContent>
    </Dialog>
  )
}
