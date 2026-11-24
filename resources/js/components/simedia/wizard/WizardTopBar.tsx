import { useLocale } from '@/components/LocaleProvider'
import { CaretLeftIcon, CaretRightIcon, XIcon } from '@phosphor-icons/react'

import { Button } from '@/components/ui/button'
import { DialogTitle } from '@/components/ui/dialog'
import { cn } from '@/lib/utils'

/**
 * Wizard header.
 *
 * Movement is two arrows, not words: one on each side of the pipeline, so the eye travels left to
 * right through the steps and the arrows sit where that movement happens. The step title is not
 * shown — the pipeline already names the current step — but it stays in the DOM as the dialog's
 * accessible name.
 *
 * On the final step the right arrow becomes the save action, matching the flow it was modelled on:
 * the same place that moved the operator forward now finishes the job.
 */
export const WizardTopBar = ({
  title,
  onBack,
  onNext,
  nextLabel = 'Next',
  nextDisabled = false,
  nextLoading = false,
  overlay = false,
  onClose,
  children
}: {
  title: string
  onBack?: () => void
  onNext?: () => void
  nextLabel?: string
  nextDisabled?: boolean
  nextLoading?: boolean
  overlay?: boolean
  /** Shown in the header on small screens, where the pinned corner button would overlap it. */
  onClose?: () => void
  children?: React.ReactNode
}) => {
  const { t } = useLocale()
  const label = nextLabel === 'Next' ? t('Next') : nextLabel

  return (
  <header
    className={cn(
      'relative z-10 grid h-14 shrink-0 grid-cols-[56px_minmax(0,1fr)_56px] md:h-16 md:grid-cols-[88px_minmax(0,1fr)_88px] items-center px-4 bg-background',
      overlay && 'bg-overlay text-foreground backdrop-blur-sm'
    )}
  >
    <DialogTitle className='sr-only'>{title}</DialogTitle>

    <div className='flex items-center justify-start'>
      <Button
        type='button'
        variant='ghost'
        size='icon-sm'
        className='text-foreground size-8 shrink-0 rounded-full'
        aria-label={t('Previous step')}
        disabled={!onBack}
        onClick={onBack}
      >
        <CaretLeftIcon aria-hidden='true' className='size-4' />
      </Button>
    </div>

    <div className='flex min-w-0 flex-1 items-center justify-center px-4 min-h-[52px]'>{children}</div>

    {/* The right side keeps one width in every step, so the pipeline never shifts when the arrow
        becomes the save action. */}
    <div className='flex items-center justify-end gap-1'>
      {/* A named action states its name; the generic Next stays an arrow. */}
      {label !== t('Next') ? (
        <Button
          type='button'
          variant='ghost'
          size='sm'
          className='text-primary h-8 w-full px-2 text-sm font-semibold disabled:opacity-50'
          disabled={nextDisabled || nextLoading}
          onClick={onNext}
        >
          {nextLoading ? t('Saving…') : label}
        </Button>
      ) : (
        <Button
          type='button'
          variant='ghost'
          size='icon-sm'
          className='text-foreground size-8 shrink-0 rounded-full'
          aria-label={t('Next step')}
          disabled={nextDisabled || nextLoading || !onNext}
          onClick={onNext}
        >
          <CaretRightIcon aria-hidden='true' className='size-4' />
        </Button>
      )}

      {/* Shown whenever the caller offers a close, at either width. It used to be `md:hidden`,
          which hid it everywhere the bar itself is visible — the bar is already `max-md:hidden`. */}
      {onClose ? (
        <Button
          type='button'
          variant='ghost'
          size='icon-sm'
          className='text-foreground size-8 shrink-0 rounded-full'
          aria-label={t('Close')}
          onClick={onClose}
        >
          <XIcon aria-hidden='true' className='size-4' />
        </Button>
      ) : null}
    </div>

  </header>
  )
}

/** Rendered outside the dialog: pinned to the viewport corner, above the overlay. */
export const WizardCloseButton = ({ onClose }: { onClose: () => void }) => {
  const { t } = useLocale()

  return (
  <Button
    type='button'
    variant='ghost'
    size='icon-sm'
    className='text-foreground hover:bg-muted size-8 shrink-0 rounded-full'
    aria-label={t('Close')}
    onClick={onClose}
  >
    <XIcon aria-hidden='true' className='size-4' />
  </Button>
  )
}

export default WizardTopBar
