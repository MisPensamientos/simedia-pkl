import { useEffect, useRef, useState } from 'react'

import { CheckIcon, WarningCircleIcon } from '@phosphor-icons/react'
import { router } from '@inertiajs/react'

import { useCreate } from '@/components/simedia/create/CreateProvider'
import { GenerationProgress } from '@/components/simedia/sentiment/GenerationProgress'
import { Button } from '@/components/ui/button'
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
  const [status, setStatus] = useState<Status>('running')
  const [phase, setPhase] = useState<'writing' | 'drawing' | null>('writing')
  const [error, setError] = useState<string | null>(null)
  const content = useRef<Content | null>(null)
  const started = useRef(false)
  const mounted = useRef(true)

  const title = request.kind === 'post' ? request.post.handle ?? 'Instagram post' : request.article.title
  const sourceTitle = request.kind === 'post' ? title : request.article.title
  const instructions =
    request.kind === 'post'
      ? stanceInstructions(request.stance, null)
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
        throw new Error('The draft was saved without a text version.')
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
        setError(caught instanceof Error ? caught.message : 'The draft could not be generated.')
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
    onClose()
    openCreate(content.current.id)
  }

  return (
    <Dialog open onOpenChange={(open) => !open && onClose()}>
      <DialogContent className='max-h-[calc(100dvh-2rem)] overflow-y-auto p-0 sm:max-w-lg'>
        <div className='border-border flex flex-col gap-1 border-b p-6 pr-12'>
          <DialogTitle className='text-xl leading-7'>Generating content</DialogTitle>
          <DialogDescription className='line-clamp-2'>{sourceTitle}</DialogDescription>
        </div>

        <div className='flex flex-col gap-4 p-6'>
          {status === 'running' ? <GenerationProgress phase={phase} /> : null}

          {status === 'failed' ? (
            <div role='alert' className='border-border flex items-start gap-3 rounded-lg border p-4'>
              <WarningCircleIcon aria-hidden='true' className='text-destructive mt-0.5 size-5 shrink-0' />
              <div className='flex flex-col gap-1'>
                <p className='text-sm font-medium'>The draft could not be generated</p>
                <p className='text-muted-foreground text-sm'>{error ?? 'The provider did not answer. Try again.'}</p>
              </div>
            </div>
          ) : null}

          {status === 'done' ? (
            <div className='flex flex-col items-center gap-3 py-4 text-center'>
              <span className='bg-brand-soft text-brand flex size-10 items-center justify-center rounded-full'>
                <CheckIcon aria-hidden='true' className='size-5' weight='bold' />
              </span>
              <div className='flex flex-col gap-1'>
                <p className='text-sm font-medium'>Draft ready</p>
                <p className='text-muted-foreground text-sm'>Open it in Create to review the slides and publish.</p>
              </div>
            </div>
          ) : null}
        </div>

        <div className='border-border flex items-center justify-between gap-2 border-t p-4'>
          <Button type='button' variant='ghost' size='sm' onClick={onClose}>
            Cancel
          </Button>

          {status === 'failed' ? (
            <Button type='button' size='sm' onClick={() => void run()}>
              Try again
            </Button>
          ) : null}

          {status === 'done' ? (
            <Button type='button' size='sm' onClick={openDraft}>
              Open in Create
            </Button>
          ) : null}
        </div>
      </DialogContent>
    </Dialog>
  )
}
