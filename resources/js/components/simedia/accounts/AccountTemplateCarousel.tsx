import { useState } from 'react'
import type { CSSProperties } from 'react'

import { ArrowLeftIcon, ArrowRightIcon } from '@phosphor-icons/react'

import TemplateSlide from '@/components/simedia/wizard/TemplateSlide'
import { Button } from '@/components/ui/button'
import { DEFAULT_TEXT_STYLE } from '@/lib/text-style'
import { DEFAULT_FRAMING, displayAccountHandle } from '@/lib/wizard'
import type { NarviaTemplate } from '@/types/narvia-types'

const SLIDES = [
  { role: 'cover', headline: 'A sample headline for the cover slide', opening: 'The opening line that sets up the story.' },
  { role: 'content', headline: 'A sample point title', opening: 'A short explanation that makes this point easy to follow.' },
  { role: 'cta', headline: 'Follow', opening: 'Follow for more stories like this.' }
] as const

/** One 18rem slide plus the 1rem gap is one 19rem step; the track is centred, so `1 - active` steps. */
const STEP = '19rem'

/**
 * Preview of the chosen template as three slides: cover, content, cta. The track is centred on the
 * middle slide, so moving it one step per index leaves the neighbour peeking on the other side.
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
      className='relative mx-auto w-full max-w-[24rem]'
    >
      <div className='overflow-hidden'>
        <div
          className='flex w-full justify-center gap-4 transition-transform duration-200 motion-reduce:transition-none'
          style={{ transform: `translateX(calc(${1 - active} * ${STEP}))` }}
        >
          {SLIDES.map((slide) => (
            <div
              key={slide.role}
              className='flex h-[var(--slide-height)] w-[18rem] shrink-0 items-center justify-center'
              style={
                {
                  '--slide-height': template.aspect === '1/1' ? '18rem' : '22.5rem'
                } as CSSProperties
              }
            >
              <TemplateSlide
                aspect={template.aspect}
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
      </div>

      <Button
        type='button'
        variant='outline'
        size='icon'
        aria-label='Previous slide'
        disabled={active === 0}
        onClick={() => setActive((value) => Math.max(0, value - 1))}
        className='bg-background/90 absolute top-1/2 left-1 z-10 -translate-y-1/2 shadow-sm'
      >
        <ArrowLeftIcon aria-hidden='true' className='size-4' />
      </Button>

      <Button
        type='button'
        variant='outline'
        size='icon'
        aria-label='Next slide'
        disabled={active === SLIDES.length - 1}
        onClick={() => setActive((value) => Math.min(SLIDES.length - 1, value + 1))}
        className='bg-background/90 absolute top-1/2 right-1 z-10 -translate-y-1/2 shadow-sm'
      >
        <ArrowRightIcon aria-hidden='true' className='size-4' />
      </Button>

      <p aria-live='polite' aria-atomic='true' className='text-muted-foreground mt-3 text-center text-xs tabular-nums'>
        {active + 1} / {SLIDES.length}
      </p>
    </div>
  )
}

export default AccountTemplateCarousel
