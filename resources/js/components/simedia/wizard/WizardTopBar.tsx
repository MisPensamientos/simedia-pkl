import { ArrowLeftIcon, XIcon } from '@phosphor-icons/react'

import { Button } from '@/components/ui/button'
import { DialogTitle } from '@/components/ui/dialog'
import { cn } from '@/lib/utils'

/**
 * Wizard header.
 *
 * Navigation is spelled out rather than drawn: `Prev` and `Next` are text buttons, so the operator
 * never has to decode an arrow. The title is the dialog's accessible name and shrinks with an
 * ellipsis instead of being centred absolutely, so it can never overlap the buttons beside it.
 *
 * `overlay` paints a solid ground rather than a gradient: white text over a light photo would
 * disappear if the bar let the image through.
 */
export const WizardTopBar = ({
  title,
  onBack,
  onNext,
  nextLabel = 'Next',
  nextDisabled = false,
  nextLoading = false,
  overlay = false,
  onClose
}: {
  title: string
  onBack?: () => void
  onNext?: () => void
  nextLabel?: string
  nextDisabled?: boolean
  nextLoading?: boolean
  overlay?: boolean
  onClose: () => void
}) => (
  <header
    className={cn(
      'grid h-11 shrink-0 grid-cols-[auto_minmax(0,1fr)_auto] items-center gap-1 px-1',
      overlay && 'bg-overlay text-foreground backdrop-blur-sm'
    )}
  >
    <div className='flex min-w-0 items-center'>
      {onBack ? (
        <Button
          type='button'
          variant='ghost'
          size='sm'
          className='text-foreground h-11 shrink-0 px-2 text-sm font-medium'
          onClick={onBack}
        >
          <ArrowLeftIcon aria-hidden='true' className='size-4' />
          Prev
        </Button>
      ) : (
        <span className='h-11 w-14 shrink-0' aria-hidden='true' />
      )}
    </div>

    <DialogTitle className='min-w-0 truncate text-center text-base leading-5 font-semibold'>
      {title}
    </DialogTitle>

    <div className='flex min-w-0 shrink-0 items-center justify-end gap-0.5'>
      {onNext && (
        <Button
          type='button'
          variant='ghost'
          size='sm'
          className='text-primary h-11 px-2 text-sm font-medium disabled:text-muted-foreground disabled:opacity-70'
          disabled={nextDisabled || nextLoading}
          onClick={onNext}
        >
          {nextLoading ? 'Saving…' : nextLabel}
        </Button>
      )}

      <Button
        type='button'
        variant='ghost'
        size='icon-sm'
        className='size-11 shrink-0 rounded-full'
        aria-label='Close'
        onClick={onClose}
      >
        <XIcon aria-hidden='true' className='size-[18px]' />
      </Button>
    </div>
  </header>
)

export default WizardTopBar
