import { useEffect } from 'react'

import { CheckIcon, SpinnerIcon, WarningCircleIcon } from '@phosphor-icons/react'

import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog'
import { AI_PROCESS_STAGES, aiProcessProgress } from '@/lib/ai-process'
import { cn } from '@/lib/utils'
import type { AiGenerationStatus } from '@/types/narvia-types'

/**
 * Generated draft in progress, driven by the server.
 *
 * The five stages are a reading of the generation's status rather than a timer: the bar cannot
 * reach the end before the model has answered, and a failed generation says so instead of opening a
 * wizard on an empty draft. There is no timeout: the operator is watching, and pretending to finish
 * would be worse than waiting.
 */
export const CreateAiProcessDialog = ({
  sourceTitle,
  status,
  error,
  onDone,
  onCancel,
  onRetry
}: {
  /** The chosen article or post, named in the description so the operator knows what is being read. */
  sourceTitle: string
  status: AiGenerationStatus | 'idle'
  error: string | null
  onDone: () => void
  onCancel: () => void
  onRetry: () => void
}) => {
  const failed = status === 'failed'
  const finished = status === 'completed'

  // The wizard opens one frame after the last stage, so the operator sees every tick.
  useEffect(() => {
    if (!finished) {
      return
    }

    const timer = window.setTimeout(onDone, 400)

    return () => window.clearTimeout(timer)
  }, [finished, onDone])

  // A pending request has not started producing text yet; anything past that is mid-write.
  const stageIndex = failed || finished ? AI_PROCESS_STAGES.length : status === 'idle' ? 0 : 2

  return (
    <Dialog open disablePointerDismissal onOpenChange={(open) => !open && onCancel()}>
      <DialogContent className='w-[770px]! max-w-[calc(100vw-2rem)]! gap-0 p-0'>
        <div className='flex flex-col gap-1 px-5 pt-5 pb-4'>
          <DialogTitle className='font-heading text-2xl leading-8 font-semibold'>Generate with AI</DialogTitle>
          <DialogDescription className='text-muted-foreground text-sm'>Writing the draft from “{sourceTitle}”.</DialogDescription>
        </div>

        {failed ? (
          <div className='border-border flex items-start gap-3 border-t px-5 py-4'>
            <WarningCircleIcon aria-hidden='true' className='text-destructive mt-0.5 size-5 shrink-0' />
            <div className='flex flex-col gap-1'>
              <p className='text-sm font-medium'>The draft could not be generated</p>
              <p className='text-muted-foreground text-sm'>{error ?? 'The provider did not answer. Try again.'}</p>
            </div>
          </div>
        ) : (
          <ol className='border-border flex flex-col border-t' aria-label='Generation stages'>
            {AI_PROCESS_STAGES.map((stage, index) => {
              const complete = finished || index < stageIndex
              const current = !finished && index === stageIndex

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
                    {stage.label}
                  </span>

                  <span className='text-muted-foreground shrink-0 text-xs'>
                    {complete ? 'Done' : current ? 'In progress' : null}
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
            aria-valuemax={AI_PROCESS_STAGES.length}
            aria-valuenow={Math.min(failed ? 0 : stageIndex, AI_PROCESS_STAGES.length)}
            aria-valuetext={`${Math.min(stageIndex, AI_PROCESS_STAGES.length)} of ${AI_PROCESS_STAGES.length} stages`}
            aria-label='Draft generation progress'
            className='bg-muted h-1.5 overflow-hidden rounded-full'
          >
            <div
              className='bg-primary h-full rounded-full transition-[width] duration-500 ease-out motion-reduce:transition-none'
              style={{ width: `${aiProcessProgress(failed ? 0 : stageIndex)}%` }}
            />
          </div>

          <span className='text-muted-foreground text-xs'>
            {Math.min(stageIndex, AI_PROCESS_STAGES.length)} of {AI_PROCESS_STAGES.length} stages
          </span>
        </div>

        <div className='border-border flex items-center justify-between border-t px-5 py-3'>
          <Button type='button' variant='ghost' size='sm' className='h-8 px-2 text-sm' onClick={onCancel}>
            Cancel
          </Button>

          {failed ? (
            <Button type='button' size='sm' className='h-8 px-3 text-sm' onClick={onRetry}>
              Try again
            </Button>
          ) : null}
        </div>
      </DialogContent>
    </Dialog>
  )
}

export default CreateAiProcessDialog
