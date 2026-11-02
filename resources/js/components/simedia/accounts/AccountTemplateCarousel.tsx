import { useState } from 'react'

import { ArrowLeftIcon, ArrowRightIcon } from '@phosphor-icons/react'

import TemplateSlide from '@/components/simedia/wizard/TemplateSlide'
import { Button } from '@/components/ui/button'
import { DEFAULT_TEXT_STYLE } from '@/lib/text-style'
import { cn } from '@/lib/utils'
import { DEFAULT_FRAMING, displayAccountHandle } from '@/lib/wizard'
import type { NarviaTemplate } from '@/types/narvia-types'

const SLIDES = [
  { role: 'cover', label: 'Cover', headline: 'A sample headline for the cover slide', opening: 'The opening line that sets up the story.' },
  { role: 'content', label: 'Content 1', headline: 'A sample point title', opening: 'A short explanation that makes this point easy to follow.' },
  { role: 'cta', label: 'CTA', headline: 'Follow', opening: 'Follow for more stories like this.' }
] as const

/** One 14rem slide plus the 1rem gap is one 15rem step. */
const STEP = '15rem'

/**
 * Preview of the chosen template as three slides: cover, content, cta. The preview is forced square
 * to save space; the template's own aspect still sets the published ratio in the wizard.
 *
 * The frame clips to one slide and the track moves one step per index, so the arrows and the
 * thumbnails always agree with what is shown.
 */
export const AccountTemplateCarousel = ({
  template,
  handle
}: {
  template: NarviaTemplate
  handle: string
}) => {
  const [active, setActive] = useState(0)

  return (
    <div
      role='group'
      aria-roledescription='carousel'
      aria-label='Template preview'
      className='mx-auto w-fit'
    >
      <div className='bg-muted relative mx-auto aspect-square w-56 overflow-hidden'>
        <div
          className='flex h-full gap-4 transition-transform duration-200 motion-reduce:transition-none'
          style={{ transform: `translateX(calc(${-active} * ${STEP}))` }}
        >
          {SLIDES.map((slide) => (
            <div key={slide.role} className='flex h-full w-56 shrink-0 items-center justify-center'>
              <TemplateSlide
                aspect='1/1'
                accent={template.accent}
                imageUrl='/mock/news-1-a.svg'
                framing={DEFAULT_FRAMING}
                headline={slide.headline}
                opening={slide.opening}
                handle={displayAccountHandle(handle)}
                textStyle={DEFAULT_TEXT_STYLE}
                role={slide.role}
              />
            </div>
          ))}
        </div>

        <Button
          type='button'
          variant='secondary'
          size='icon'
          aria-label='Previous slide'
          disabled={active === 0}
          onClick={() => setActive((value) => Math.max(0, value - 1))}
          className='bg-background/80 hover:bg-background absolute top-1/2 left-1 z-10 -translate-y-1/2 rounded-full shadow-sm backdrop-blur'
        >
          <ArrowLeftIcon aria-hidden='true' className='size-4' />
        </Button>

        <Button
          type='button'
          variant='secondary'
          size='icon'
          aria-label='Next slide'
          disabled={active === SLIDES.length - 1}
          onClick={() => setActive((value) => Math.min(SLIDES.length - 1, value + 1))}
          className='bg-background/80 hover:bg-background absolute top-1/2 right-1 z-10 -translate-y-1/2 rounded-full shadow-sm backdrop-blur'
        >
          <ArrowRightIcon aria-hidden='true' className='size-4' />
        </Button>
      </div>

      <p aria-live='polite' aria-atomic='true' className='sr-only'>
        Slide {active + 1} of {SLIDES.length}
      </p>

      <div className='mt-3 flex justify-center gap-2'>
        {SLIDES.map((slide, index) => (
          <button
            key={slide.role}
            type='button'
            onClick={() => setActive(index)}
            aria-current={index === active ? 'true' : undefined}
            aria-label={`Show ${slide.label} slide`}
            className='group flex flex-col items-center gap-1'
          >
            <div
              className={cn(
                'bg-muted aspect-square w-14 overflow-hidden group-focus-visible:ring-2 group-focus-visible:ring-ring',
                index === active ? 'ring-2 ring-foreground' : 'ring-1 ring-foreground/10'
              )}
            >
              <TemplateSlide
                aspect='1/1'
                accent={template.accent}
                imageUrl='/mock/news-1-a.svg'
                framing={DEFAULT_FRAMING}
                headline={slide.headline}
                opening={slide.opening}
                handle={displayAccountHandle(handle)}
                textStyle={DEFAULT_TEXT_STYLE}
                role={slide.role}
              />
            </div>
            <span className='text-muted-foreground whitespace-nowrap text-xs'>{slide.label}</span>
          </button>
        ))}
      </div>
    </div>
  )
}

export default AccountTemplateCarousel
