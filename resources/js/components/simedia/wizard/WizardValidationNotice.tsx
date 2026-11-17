import { CaretDownIcon } from '@phosphor-icons/react'

import { cn } from '@/lib/utils'
import { locksStaticFields } from '@/lib/wizard'
import type { WizardDraft, WizardStep } from '@/types/wizard'

export type DetailTabKey = 'text' | 'caption' | 'crop'

/** A field that still needs filling, with where to send the operator when they click it. */
export type MissingField = {
  label: string
  fieldId: string
  /** Every field states its tab; without it, a click leaves the other tab open and misses. */
  tab: DetailTabKey
  /** Zero-based slide index, matching what the active-slide setter expects. */
  slideIndex?: number
}

/** What is still missing before the operator can leave a step, in plain words. */
export const missingForStep = (step: WizardStep, draft: WizardDraft): MissingField[] => {
  const missing: MissingField[] = []

  if (step === 0) {
    if (draft.media.length === 0) {
      missing.push({ label: 'Add a photo or video', fieldId: 'media-upload', tab: 'text' })
    }

    return missing
  }

  if (step === 1) {
    if (!draft.title.trim()) {
      missing.push({ label: 'Title', fieldId: 'content-title', tab: 'text', slideIndex: 0 })
    }

    const locked = locksStaticFields(draft.templateId)

    if (!locked && !draft.category.trim()) {
      missing.push({ label: 'Category', fieldId: 'content-category', tab: 'text', slideIndex: 0 })
    }

    if (!draft.caption.trim()) {
      missing.push({ label: 'Caption', fieldId: 'text-field-caption', tab: 'caption' })
    }

    if (!draft.hashtags.trim()) {
      missing.push({ label: 'Hashtags', fieldId: 'content-hashtags', tab: 'caption' })
    }

    // Opening text and the cover title are drawn on the cover in both formats, so both are required
    // either way. They must be listed before the format check, or a one-slide draft blocks Next
    // without naming the field that is missing.
    if (!locked && !draft.opening.trim()) {
      missing.push({ label: 'Opening text', fieldId: 'text-field-cover_opening', tab: 'text', slideIndex: 0 })
    }

    if (!draft.headline.trim()) {
      missing.push({ label: 'Cover title', fieldId: 'text-field-cover_title', tab: 'text', slideIndex: 0 })
    }

    if (draft.format === 'Single Image') {
      return missing
    }

    const cover = draft.slides[0]
    const closing = draft.slides[draft.slides.length - 1]
    const middle = draft.slides.slice(1, -1)

    middle.forEach((slide, index) => {
      const position = index + 2

      if (!slide.headline.trim()) {
        missing.push({
          label: `Slide ${position} title`,
          fieldId: `text-field-slide_title-${position}`,
          tab: 'text',
          slideIndex: position - 1
        })
      }

      if (!slide.body.trim()) {
        missing.push({
          label: `Slide ${position} explanation`,
          fieldId: `text-field-slide_body-${position}`,
          tab: 'text',
          slideIndex: position - 1
        })
      }
    })

    if (closing && closing !== cover && !closing.headline.trim()) {
      const position = draft.slides.length

      missing.push({
        label: 'Conclusion title',
        fieldId: `text-field-slide_title-${position}`,
        tab: 'text',
        slideIndex: position - 1
      })
    }

    if (closing && closing !== cover && !closing.body.trim()) {
      const position = draft.slides.length

      missing.push({
        label: 'Closing text',
        fieldId: `text-field-cta_text-${position}`,
        tab: 'text',
        slideIndex: position - 1
      })
    }

    return missing
  }

  return missing
}

/**
 * A notice above the wizard, outside it, listing what still needs filling.
 *
 * Each item is a chip: clicking it takes the operator to that exact field — including switching the
 * Detail tab when the field lives in another one — and the field is outlined in the destructive
 * colour until it is filled. The notice closes itself once nothing is missing, so it never lingers
 * after the problem is gone.
 */
export const WizardValidationNotice = ({
  missing,
  onDismiss,
  onFocusField
}: {
  missing: MissingField[]
  onDismiss: () => void
  onFocusField: (field: MissingField) => void
}) => {
  if (missing.length === 0) {
    return null
  }

  return (
    <div
      role='alert'
      className='bg-popover text-popover-foreground ring-foreground/10 fixed top-6 left-1/2 z-[60] flex max-w-[calc(100vw-2rem)] -translate-x-1/2 items-start gap-3 rounded-lg px-3 py-2 text-sm shadow-lg ring-1'
    >
      <div className='flex min-w-0 flex-col gap-1.5'>
        <span className='font-medium'>Finish this step first</span>

        <div className='flex flex-wrap gap-1.5'>
          {missing.map((field) => (
            <button
              key={`${field.label}-${field.fieldId}`}
              type='button'
              onClick={() => onFocusField(field)}
              className={cn(
                'border-destructive/40 text-destructive hover:bg-destructive/10 rounded-full border px-2 py-0.5 text-xs transition-colors',
                'focus-visible:ring-destructive/40 focus-visible:ring-2 focus-visible:outline-none'
              )}
            >
              {field.label}
            </button>
          ))}
        </div>
      </div>

      <button
        type='button'
        aria-label='Dismiss'
        onClick={onDismiss}
        className='text-muted-foreground hover:text-foreground mt-0.5 shrink-0 transition-colors'
      >
        <CaretDownIcon aria-hidden='true' className='size-4' />
      </button>
    </div>
  )
}

export default WizardValidationNotice
