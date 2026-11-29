import { useLocale } from '@/components/LocaleProvider'
import { useEffect } from 'react'

import { CheckIcon, SpinnerIcon, WarningCircleIcon } from '@phosphor-icons/react'

import { Button } from '@/components/ui/button'
import { aiProcessProgress, aiProcessStages } from '@/lib/ai-process'
import { cn } from '@/lib/utils'
import type { AiGenerationStatus } from '@/types/narvia-types'

/**
 * Generated draft in progress, driven by the server.
 *
 * A view, not a dialog: it replaces the setup's own content so the flow never stacks one dialog on
 * another. The five stages are a reading of the generation's status rather than a timer: the bar
 * cannot reach the end before the model has answered, and a failed generation says so instead of
 * opening a wizard on an empty draft. There is no timeout: the operator is watching, and pretending
 * to finish would be worse than waiting.
 */
export const AiProcessView = ({
  sourceTitle,
  status,
  error,
  onDone,
  onCancel,
  onRetry,
  onMinimize,
  activeStage,
  imageSource = 'ai',
  imageProgress = null
}: {
  /** The chosen article or post, named in the description so the operator knows what is being read. */
  sourceTitle: string
  status: AiGenerationStatus | 'idle'
  error: string | null
  onDone: () => void
  onCancel: () => void
  onRetry: () => void
  /** Hides the modal while generation continues in the background. */
  onMinimize?: () => void
  /** Server-driven stage index (0..4). */
  activeStage?: number
  /** Distinguishes AI-drawn artwork from Serper Google Images search. */
  imageSource?: 'ai' | 'google_image'
  /** Live slide image counter while stage 4 (images) is running. */
  imageProgress?: { completed: number; total: number } | null
}) => {
  const { t, tText } = useLocale()
  const failed = status === 'failed'
  const finished = status === 'completed'
  const stages = aiProcessStages(imageSource)

  // The wizard opens one frame after the last stage, so the operator sees every tick.
  useEffect(() => {
    if (!finished) {
      return
    }

    const timer = window.setTimeout(onDone, 400)

    return () => window.clearTimeout(timer)
  }, [finished, onDone])

  // A pending request has not started producing text yet; anything past that is mid-write.
  const stageIndex =
    failed || finished ? stages.length : (activeStage ?? (status === 'idle' ? 0 : 2))

  return (
    <>
      <div className='border-border flex flex-col gap-2 border-t px-5 py-4'>
        <p className='text-sm font-medium'>
          {t(imageSource === 'google_image' ? 'AI + Google Images' : 'Generate with AI')}
        </p>
        <p className='text-muted-foreground text-sm'>{t('Writing the draft from “{title}”.', { title: sourceTitle })}</p>
      </div>

      {failed ? (
        <div className='border-border flex items-start gap-3 border-t px-5 py-4'>
          <WarningCircleIcon aria-hidden='true' className='text-destructive mt-0.5 size-5 shrink-0' />
          <div className='flex flex-col gap-1'>
            <p className='text-sm font-medium'>{t('The draft could not be generated')}</p>
            <p className='text-muted-foreground text-sm'>{error ?? t('The provider did not answer. Try again.')}</p>
          </div>
        </div>
      ) : (
        <ol className='border-border flex flex-col border-t' aria-label={t('Generation stages')}>
          {stages.map((stage, index) => {
            const complete = finished || index < stageIndex
            const current = !finished && index === stageIndex
            const imageCounter =
              current && stage.id === 'images' && imageProgress && imageProgress.total > 0
                ? t('{completed} / {total} images', {
                    completed: imageProgress.completed,
                    total: imageProgress.total
                  })
                : null

            return (
              <li
                key={stage.id}
                className='border-border flex items-center gap-3 border-b px-5 py-2.5 last:border-b-0'
              >
                <span
                  aria-hidden='true'
                  className={cn(
                    'flex size-7 shrink-0 items-center justify-center rounded-full border text-xs font-medium transition-colors',
                    complete && 'border-primary bg-primary text-primary-foreground',
                    current && 'border-primary text-primary',
                    !complete && !current && 'border-border text-muted-foreground'
                  )}
                >
                  {complete ? (
                    <CheckIcon className='size-3.5' weight='bold' />
                  ) : current ? (
                    <SpinnerIcon className='size-4 animate-spin motion-reduce:animate-none' />
                  ) : (
                    index + 1
                  )}
                </span>

                <span className={cn('min-w-0 flex-1 text-sm', !complete && !current && 'text-muted-foreground')}>
                  {tText(stage.label)}
                </span>

                <span className='text-muted-foreground shrink-0 text-xs tabular-nums'>
                  {complete ? t('Done') : imageCounter ?? (current ? t('In progress') : null)}
                </span>
              </li>
            )
          })}
        </ol>
      )}

      <div className='border-border flex flex-col gap-2 border-t px-5 py-4'>
        <div
          role='progressbar'
          aria-valuemin={0}
          aria-valuemax={stages.length}
          aria-valuenow={Math.min(failed ? 0 : stageIndex, stages.length)}
          aria-valuetext={t('{current} of {total} stages', { current: Math.min(stageIndex, stages.length), total: stages.length })}
          aria-label={t('Draft generation progress')}
          className='bg-muted h-1.5 overflow-hidden rounded-full'
        >
          <div
            className='bg-primary h-full rounded-full transition-[width] duration-500 ease-out motion-reduce:transition-none'
            style={{ width: `${aiProcessProgress(failed ? 0 : stageIndex, failed ? null : imageProgress)}%` }}
          />
        </div>

        <span className='text-muted-foreground text-xs'>
          {t('{current} of {total} stages', { current: Math.min(stageIndex, stages.length), total: stages.length })}
        </span>
      </div>

      <div className='border-border flex items-center justify-between border-t px-5 py-3'>
        <Button type='button' variant='ghost' size='sm' className='h-8 px-2 text-sm' onClick={onCancel}>
          {t('Cancel')}
        </Button>

        {failed ? (
          <Button type='button' size='sm' className='h-8 px-3 text-sm' onClick={onRetry}>
            {t('Try again')}
          </Button>
        ) : !finished && onMinimize ? (
          <Button type='button' variant='outline' size='sm' className='h-8 px-3 text-sm' onClick={onMinimize}>
            {t('Run in background')}
          </Button>
        ) : null}
      </div>
    </>
  )
}

export default AiProcessView
