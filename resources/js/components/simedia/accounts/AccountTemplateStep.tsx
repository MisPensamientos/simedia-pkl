import { useLocale } from '@/components/LocaleProvider'
import { useState } from 'react'

import { CheckIcon } from '@phosphor-icons/react'

import TemplateSlide from '@/components/simedia/wizard/TemplateSlide'
import { ScrollArea } from '@/components/ui/scroll-area'
import { TEMPLATE_SAMPLE_PHOTO_URL } from '@/configs/templates'
import { DEFAULT_TEXT_STYLE } from '@/lib/text-style'
import { DEFAULT_FRAMING, displayAccountHandle } from '@/lib/wizard'
import { cn } from '@/lib/utils'
import type { NarviaTemplate } from '@/types/narvia-types'
import type { WizardAspect } from '@/types/wizard'

/** The same 4:5 every account previews at, so the cards compare like with like. */
const PREVIEW_ASPECT: WizardAspect = '4/5'

/**
 * The template picker, each option shown at the size it will be judged at.
 *
 * A row of names would ask the operator to imagine the design; a canvas shows it. The preview is a
 * cover slide on the template's own synthetic backdrop, so the colours and the type are the ones
 * the post will really use — and the backdrop says it is not a photograph.
 */
export const AccountTemplateStep = ({
  templates,
  handle,
  value,
  onChange
}: {
  templates: NarviaTemplate[]
  handle: string
  value: string | null
  onChange: (id: string) => void
}) => {
  const { t } = useLocale()
  const [active, setActive] = useState(0)

  return (
    <div className='flex min-h-0 flex-1 flex-col'>
      <ScrollArea className='min-h-0 flex-1'>
        <div className='px-5 py-4'>
        <ul className='grid grid-cols-2 gap-3 sm:grid-cols-3' role='listbox' aria-label={t('Templates')}>
          {templates.map((template, index) => {
            const selected = template.id === value

            return (
              <li key={template.id}>
                <button
                  type='button'
                  role='option'
                  aria-selected={selected}
                  onClick={() => {
                    setActive(index)
                    onChange(template.id)
                  }}
                  className={cn(
                    'focus-visible:ring-ring group flex w-full flex-col gap-2 rounded-lg border p-2 text-left transition-colors focus-visible:ring-2 focus-visible:outline-none',
                    selected ? 'border-primary bg-muted/50' : 'border-border hover:bg-muted/40'
                  )}
                >
                  {/* The canvas is decorative here: the card's own label names the template. Its
                      width comes from the column and its height from the 4:5 ratio, so no fixed
                      height is set — a fixed height stretched the frame and shrank the type. */}
                  <span aria-hidden='true' className='block w-full overflow-hidden rounded-md'>
                    <TemplateSlide
                      aspect={PREVIEW_ASPECT}
                      layout={template.layout}
                      customConfig={template.customConfig ?? null}
                      accent={template.accent}
                      tagBackground={template.tagBackground}
                      footerBackground={template.footerBackground}
                      backdrop={template.backdrop}
                      imageUrl={TEMPLATE_SAMPLE_PHOTO_URL}
                      framing={DEFAULT_FRAMING}
                      headline={template.name}
                      opening={template.description}
                      handle={displayAccountHandle(handle)}
                      textStyle={DEFAULT_TEXT_STYLE}
                      role='single'
                      className='w-full!'
                    />
                  </span>

                  <span className='flex items-start gap-1.5'>
                    <span className='min-w-0 flex-1'>
                      <span className='block truncate text-sm font-medium'>{template.name}</span>
                      <span className='text-muted-foreground line-clamp-2 block text-xs leading-5'>
                        {template.description}
                      </span>
                    </span>
                    {selected ? <CheckIcon aria-hidden='true' className='text-primary mt-0.5 size-4 shrink-0' /> : null}
                  </span>
                </button>
              </li>
            )
          })}
        </ul>
        </div>
      </ScrollArea>

      <p className='text-muted-foreground border-border border-t px-5 py-3 text-xs'>
        {value
          ? `Template: ${templates.find((template) => template.id === value)?.name ?? value}`
          : `Showing ${active + 1} of ${templates.length} — choose the design this account publishes with.`}
      </p>
    </div>
  )
}

export default AccountTemplateStep
