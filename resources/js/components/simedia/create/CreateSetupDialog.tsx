import { useState } from 'react'

import { ArrowLeftIcon, ArrowRightIcon, XIcon } from '@phosphor-icons/react'

import CreateAccountDialog from '@/components/simedia/create/CreateAccountDialog'
import CreateModeDialog, { type CreateMode } from '@/components/simedia/create/CreateModeDialog'
import CreatePickDialog from '@/components/simedia/create/CreatePickDialog'
import CreateSourceDialog, { type ReferenceKind } from '@/components/simedia/create/CreateSourceDialog'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog'
import { flowSetupCount, flowSteps } from '@/lib/wizard'
import { cn } from '@/lib/utils'
import type { InstagramAccount, InstagramPost, NewsItem } from '@/types/narvia-types'
import type { WizardReference } from '@/types/wizard'

export type SetupStep = 'account' | 'how' | 'source' | 'reference'

export type SetupResult = {
  account: InstagramAccount
  mode: CreateMode
  kind: ReferenceKind | null
  slideCount: number
  scope: 'national' | 'local'
  reference: WizardReference
}

const STEP_ORDER: SetupStep[] = ['account', 'how', 'source', 'reference']

const STEP_COPY: Record<SetupStep, { title: string; description: string }> = {
  account: {
    title: 'Choose the account',
    description: 'This post will be published to the account you pick.'
  },
  how: {
    title: 'How will this post be made?',
    description: 'Write it yourself, or let AI draft it from a reference.'
  },
  source: {
    title: 'Choose a source',
    description: 'Start the draft from an article or an Instagram post.'
  },
  reference: {
    title: 'Pick a reference',
    description: 'Choose the story this post will work from, or start from scratch.'
  }
}

/** A manual draft never needs a source or a reference, so its path is two questions long. */
const manualSteps: SetupStep[] = ['account', 'how']

/**
 * Everything a draft needs before it is written, one question per screen.
 *
 * The four entry decisions that used to be four dialogs are now four steps with one question on
 * screen at a time: the operator always knows what is being asked, what is answered, and how much is
 * left. The step indicator is the wizard's own, so the setup and the wizard read as one flow.
 *
 * Manual work shortens the path to two steps in place: choosing it visibly removes the source and
 * reference questions instead of silently skipping them.
 */
export const CreateSetupDialog = ({
  accounts,
  news,
  posts,
  account,
  mode,
  reference,
  kind,
  scope,
  slideCount,
  initialStep,
  onAccountChange,
  onModeChange,
  onSourceChange,
  onSlideCountChange,
  onReferenceChange,
  onScopeChange,
  onStart,
  onClose,
  onRefreshed
}: {
  accounts: InstagramAccount[]
  news: NewsItem[]
  posts: InstagramPost[]
  account: InstagramAccount | null
  mode: CreateMode | null
  reference: WizardReference
  kind: ReferenceKind | null
  scope: 'national' | 'local'
  slideCount: number
  /** The setup question to reopen when the wizard steps back; defaults to the first. */
  initialStep?: SetupStep
  onAccountChange: (account: InstagramAccount) => void
  onModeChange: (mode: CreateMode) => void
  onSourceChange: (kind: ReferenceKind) => void
  onSlideCountChange: (count: number) => void
  onReferenceChange: (reference: WizardReference) => void
  onScopeChange: (scope: 'national' | 'local') => void
  onStart: (result: SetupResult) => void
  onClose: () => void
  onRefreshed?: () => void
}) => {
  const [step, setStep] = useState<SetupStep>(initialStep ?? 'account')
  // A source chosen before the wizard opened is still an answer after the setup remounts.
  const [sourceAnswered, setSourceAnswered] = useState(kind !== null)

  // Until a mode is chosen the indicator shows the longest path, so the operator sees every
  // question the flow can ask; picking Manual visibly removes the two it will not.
  const aiPath = mode !== 'manual'
  const steps = mode === 'manual' ? manualSteps : STEP_ORDER
  const index = Math.max(0, steps.indexOf(step))
  const current = steps[index] ?? 'account'
  const isLast = index === steps.length - 1

  // The two labels the setup owns, followed by the wizard's three: one journey, not two steppers.
  const flow = flowSteps(aiPath)

  const complete = flow.map((label, position) => {
    if (position >= flowSetupCount(aiPath)) {
      return false
    }

    const entry = steps[position]

    if (entry === 'account') {
      return account !== null
    }

    if (entry === 'how') {
      return mode !== null
    }

    if (entry === 'source') {
      return sourceAnswered
    }

    return reference !== null
  })

  const canAdvance = complete[index] ?? false

  const next = () => {
    if (!canAdvance) {
      return
    }

    if (isLast) {
      finish()

      return
    }

    setStep(steps[index + 1] as SetupStep)
  }

  const back = () => {
    if (index === 0) {
      onClose()

      return
    }

    setStep(steps[index - 1] as SetupStep)
  }

  const finish = () => {
    if (account === null || mode === null) {
      return
    }

    onStart({ account, mode, kind, slideCount, scope, reference })
  }

  const copy = STEP_COPY[current]

  return (
    <Dialog open disablePointerDismissal onOpenChange={(open) => !open && onClose()}>
      {/* The phone header owns the close button, so the primitive's own X would sit on top of
          Next. */}
      <DialogContent
        showCloseButton={false}
        className={cn(
          // A phone gets a compact card, not a full screen: these steps hold two or three choices,
          // and stretching them to the viewport left most of it empty. Reference is the exception —
          // its two-column grid really does fill the screen.
          'max-w-[calc(100vw-2rem)]! max-h-[calc(100dvh-2rem)] gap-0 overflow-hidden p-0 max-md:flex! max-md:flex-col!',
          // Reference is judged from its pictures, so on desktop it matches the wizard's Detail
          // step rather than the setup's own width.
          current === 'reference' ? 'w-[920px]!' : 'w-[510px]!',
          // The account list is the only step that grows with data. A stable frame keeps the footer
          // in place; the list scrolls inside it once there are more rows than fit.
          current === 'account' && 'md:h-[540px]!',
          current === 'reference' &&
            'max-md:h-dvh! max-md:max-h-dvh! max-md:w-full! max-md:max-w-none! max-md:rounded-none! max-md:p-0!'
        )}
      >        {/* Phone header: the step names itself on the left, its action on the right, and a thin bar
            carries the progress. The desktop header keeps the stepper and the footer. */}
        <header className='border-border flex h-14 shrink-0 items-center gap-2 border-b px-2 md:hidden'>
          {/* Prev only exists once there is somewhere to go back to. A disabled arrow on the first
              step offered a control that could not act; the spacer keeps the title from shifting
              sideways when the arrow appears on the next step. */}
          {index > 0 ? (
            <Button
              type='button'
              variant='ghost'
              size='icon'
              className='size-10 shrink-0 rounded-full'
              aria-label='Previous step'
              onClick={back}
            >
              <ArrowLeftIcon aria-hidden='true' className='size-5' />
            </Button>
          ) : (
            <span aria-hidden='true' className='size-10 shrink-0' />
          )}

          <span className='text-foreground min-w-0 flex-1 truncate text-center text-base leading-5 font-semibold'>
            {flow[index]}
          </span>

          <Button
            type='button'
            variant='ghost'
            size='icon'
            className='text-muted-foreground size-10 shrink-0 rounded-full'
            aria-label='Close'
            onClick={onClose}
          >
            <XIcon aria-hidden='true' className='size-5' />
          </Button>

          <Button
            type='button'
            variant='ghost'
            size='sm'
            className='text-primary h-10 shrink-0 px-2 text-sm font-semibold'
            disabled={!canAdvance}
            onClick={next}
          >
            {isLast ? 'Start' : 'Next'}
          </Button>
        </header>

        <div className='bg-border h-0.5 shrink-0 md:hidden' aria-hidden='true'>
          <div
            className='bg-primary h-full transition-[width] duration-300 ease-out motion-reduce:transition-none'
            style={{ width: `${flow.length > 1 ? ((index + 1) / flow.length) * 100 : 0}%` }}
          />
        </div>

        <div className='flex flex-col gap-3 px-5 pt-5 pb-4 max-md:hidden'>
          <div className='flex items-start gap-3'>
            <div className='flex min-w-0 flex-1 flex-col gap-1'>
              {/* One title for the dialog: the phone header names the step visually, this keeps the
                  accessible name even when that header is hidden. */}
              <DialogTitle className='font-heading text-2xl leading-8 font-semibold'>{copy.title}</DialogTitle>
              <DialogDescription className='text-muted-foreground text-sm'>{copy.description}</DialogDescription>
            </div>

            <Button
              type='button'
              variant='ghost'
              size='icon-sm'
              className='text-muted-foreground shrink-0 rounded-full'
              aria-label='Close'
              onClick={onClose}
            >
              <XIcon aria-hidden='true' className='size-4' />
            </Button>
          </div>

          {/* The same thin progress bar the phone header carries, instead of the numbered
              pipeline: the title above already names the step, so seven dots only added noise. */}
          <div className='bg-border h-0.5 overflow-hidden rounded-full' aria-hidden='true'>
            <div
              className='bg-primary h-full transition-[width] duration-300 ease-out motion-reduce:transition-none'
              style={{ width: `${flow.length > 1 ? ((index + 1) / flow.length) * 100 : 0}%` }}
            />
          </div>
        </div>

        <div className='border-border flex min-h-0 min-w-0 flex-1 flex-col border-t max-md:overflow-y-auto'>
          {current === 'account' && (
            <CreateAccountDialog
              accounts={accounts}
              selectedId={account?.id ?? null}
              onSelect={onAccountChange}
            />
          )}

          {current === 'how' && (
            <CreateModeDialog
              selected={mode}
              slideCount={slideCount}
              onSelect={onModeChange}
              onSlideCountChange={onSlideCountChange}
            />
          )}

          {current === 'source' && (
            <CreateSourceDialog
              kind={kind}
              onChange={(nextKind) => {
                setSourceAnswered(true)
                onSourceChange(nextKind)
              }}
            />
          )}

          {/* The reference step is only reachable after a source was picked, so `kind` is set here
              even though the page holds it as nullable until then. */}
          {current === 'reference' && kind !== null && (
            <>
              <CreatePickDialog
                kind={kind}
                scope={scope}
                location={account?.location ?? null}
                news={news}
                posts={posts}
                selectedId={reference?.id ?? null}
                onSelect={onReferenceChange}
                onScopeChange={onScopeChange}
                onRefreshed={onRefreshed}
              />

              {/* The desktop footer carries this; the phone header has no room for a second action,
                  so the same escape hatch sits under the strip. */}
              <div className='border-border shrink-0 border-t px-4 py-2 md:hidden'>
                <Button
                  type='button'
                  variant='ghost'
                  size='sm'
                  className='h-9 w-full px-2 text-sm'
                  onClick={() => {
                    onReferenceChange(null)
                    finish()
                  }}
                >
                  Start from scratch
                </Button>
              </div>
            </>
          )}
        </div>

        <div className='border-border flex items-center justify-between border-t px-5 py-3 max-md:hidden'>
          <Button type='button' variant='ghost' size='sm' className='h-8 px-2 text-sm' onClick={back}>
            {index === 0 ? 'Cancel' : 'Back'}
          </Button>

          <div className='flex items-center gap-2'>
            {current === 'reference' && (
              <Button
                type='button'
                variant='ghost'
                size='sm'
                className='h-8 px-2 text-sm'
                onClick={() => {
                  // Starting from scratch is a complete answer to this step: no reference, then done.
                  onReferenceChange(null)
                  finish()
                }}
              >
                Start from scratch
              </Button>
            )}

            <Button
              type='button'
              size='sm'
              className='h-8 gap-1.5 px-3 text-sm font-semibold'
              disabled={!canAdvance}
              onClick={next}
            >
              {isLast ? 'Start' : 'Next'}
              <ArrowRightIcon aria-hidden='true' className='size-4' />
            </Button>
          </div>
        </div>
      </DialogContent>
    </Dialog>
  )
}

export default CreateSetupDialog
