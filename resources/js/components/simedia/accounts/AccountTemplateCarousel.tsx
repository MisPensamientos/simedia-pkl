import { useState } from 'react'

import { ArrowLeftIcon, ArrowRightIcon } from '@phosphor-icons/react'

import SlideDots from '@/components/simedia/SlideDots'
import TemplateSlide from '@/components/simedia/wizard/TemplateSlide'
import { Button } from '@/components/ui/button'
import { useSlideSwipe } from '@/hooks/use-slide-swipe'
import { DEFAULT_TEXT_STYLE } from '@/lib/text-style'
import { DEFAULT_FRAMING, displayAccountHandle } from '@/lib/wizard'
import type { NarviaTemplate } from '@/types/narvia-types'

const SLIDES = [
  { role: 'cover', label: 'Cover', headline: 'A sample headline for the cover slide', opening: 'The opening line that sets up the story.' },
  { role: 'content', label: 'Content 1', headline: 'A sample point title', opening: 'A short explanation that makes this point easy to follow.' },
  { role: 'cta', label: 'CTA', headline: 'Follow', opening: 'Follow for more stories like this.' }
] as const

/** One frame plus the gap is one step, so the track lands exactly on a slide. */
const FRAME = 'w-[22rem]'
const GAP = 'gap-4'

/**
 * Preview of the chosen template as three slides: cover, content, cta.
 *
 * One preview, not a preview plus a thumbnail strip: the strip repeated the same three pictures at
 * 56px and cost 96px of height, and a picture you cannot read is not a preview. The frame is now
 * large enough to judge the design, the arrows stay on its edges, and dots say where the reader is.
 *
 * The frame clips to one slide and the track moves one step per index, so the arrows, the dots, and
 * the swipe always agree with what is shown.
 */
export const AccountTemplateCarousel = ({
  template,
  handle
}: {
  template: NarviaTemplate
  handle: string
}) => {
  const [active, setActive] = useState(0)
  const swipe = useSlideSwipe({ count: SLIDES.length, index: active, onChange: setActive })

  return (
    <div
      role='group'
      aria-roledescription='carousel'
      aria-label='Template preview'
      className='mx-auto flex w-fit flex-col items-center gap-3'
    >
      <div ref={swipe.viewportRef} className='relative'>
        <div
          className={`bg-muted relative aspect-square overflow-hidden ${FRAME}`}
          onTouchStart={swipe.onTouchStart}
          onTouchEnd={swipe.onTouchEnd}
        >
          <div
            className={`flex h-full transition-transform duration-300 ease-out motion-reduce:transition-none ${GAP}`}
            style={{ transform: `translateX(calc(${-active} * (100% + 1rem)))` }}
          >
            {SLIDES.map((slide) => (
              <div key={slide.role} className='flex h-full w-full shrink-0 items-center justify-center'>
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
        </div>

        <Button
          type='button'
          variant='secondary'
          size='icon'
          aria-label='Previous slide'
          disabled={active === 0}
          onClick={() => setActive((value) => Math.max(0, value - 1))}
          className='bg-background/80 hover:bg-background absolute top-1/2 left-3 z-10 -translate-y-1/2 rounded-full shadow-sm backdrop-blur'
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
          className='bg-background/80 hover:bg-background absolute top-1/2 right-3 z-10 -translate-y-1/2 rounded-full shadow-sm backdrop-blur'
        >
          <ArrowRightIcon aria-hidden='true' className='size-4' />
        </Button>
      </div>

      <p aria-live='polite' aria-atomic='true' className='text-foreground flex items-center gap-2 text-xs'>
        <span className='sr-only'>Slide {active + 1} of {SLIDES.length}</span>
        <SlideDots count={SLIDES.length} index={active} />
        <span className='text-muted-foreground'>{SLIDES[active].label}</span>
      </p>
    </div>
  )
}

export default AccountTemplateCarousel
