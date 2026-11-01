import { useEffect, useState } from 'react'

import { CheckIcon, SpinnerIcon } from '@phosphor-icons/react'

import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog'
import { AI_PROCESS_STAGES, aiProcessProgress } from '@/lib/ai-process'
import { cn } from '@/lib/utils'

/** How long each stage is held before the next one starts. Sample speed, not a model's speed. */
const STAGE_MS = 700

/**
 * Generated draft in progress.
 *
 * One dialog that advances itself through the five stages, then hands the seed to the wizard. The
 * bar is flat: the design system allows no gradient, and the circle in each row already says which
 * stage is running.
 */
export const CreateAiProcessDialog = ({
  sourceTitle,
  onDone,
  onCancel
}: {
  /** The chosen article or post, named in the description so the operator knows what is being read. */
  sourceTitle: string
  onDone: () => void
  onCancel: () => void
}) => {
  const [stageIndex, setStageIndex] = useState(0)
  const finished = stageIndex >= AI_PROCESS_STAGES.length

  useEffect(() => {
    if (finished) {
      return
    }

    const timer = window.setTimeout(() => setStageIndex((current) => current + 1), STAGE_MS)

    return () => window.clearTimeout(timer)
  }, [stageIndex, finished])

  // The wizard opens one frame after the last stage, so the operator sees all five ticks.
  useEffect(() => {
    if (!finished) {
      return
    }

    const timer = window.setTimeout(onDone, STAGE_MS)

    return () => window.clearTimeout(timer)
  }, [finished, onDone])

  return (
    <Dialog open disablePointerDismissal onOpenChange={(open) => !open && onCancel()}>
      <DialogContent className='w-[770px]! max-w-[calc(100vw-2rem)]! gap-0 p-0'>
        <div className='flex flex-col gap-1 px-5 pt-5 pb-4'>
          <DialogTitle className='font-heading text-2xl leading-8 font-semibold'>Generate with AI</DialogTitle>
          <DialogDescription className='text-muted-foreground text-sm'>Writing the draft from “{sourceTitle}”.</DialogDescription>
        </div>

        <ol className='border-border flex flex-col border-t' aria-label='Generation stages'>
          {AI_PROCESS_STAGES.map((stage, index) => {
            const complete = index < stageIndex
            const current = index === stageIndex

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

        <div className='border-border flex flex-col gap-2 border-t px-5 py-4'>
          <div
            role='progressbar'
            aria-valuemin={0}
            aria-valuemax={AI_PROCESS_STAGES.length}
            aria-valuenow={Math.min(stageIndex, AI_PROCESS_STAGES.length)}
            aria-valuetext={`${Math.min(stageIndex, AI_PROCESS_STAGES.length)} of ${AI_PROCESS_STAGES.length} stages`}
            aria-label='Draft generation progress'
            className='bg-muted h-1.5 overflow-hidden rounded-full'
          >
            <div
              className='bg-primary h-full rounded-full transition-[width] duration-500 ease-out motion-reduce:transition-none'
              style={{ width: `${aiProcessProgress(stageIndex)}%` }}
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
        </div>
      </DialogContent>
    </Dialog>
  )
}

export default CreateAiProcessDialog
