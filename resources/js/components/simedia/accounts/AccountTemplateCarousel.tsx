import { useState } from 'react'

import { ArrowLeftIcon, ArrowRightIcon } from '@phosphor-icons/react'

import SlideDots from '@/components/simedia/SlideDots'
import SlideTrack from '@/components/simedia/SlideTrack'
import TemplateSlide from '@/components/simedia/wizard/TemplateSlide'
import { useSlideSwipe } from '@/hooks/use-slide-swipe'
import { DEFAULT_TEXT_STYLE } from '@/lib/text-style'
import { cn } from '@/lib/utils'
import { DEFAULT_FRAMING, displayAccountHandle } from '@/lib/wizard'
import type { NarviaTemplate } from '@/types/narvia-types'
import type { WizardAspect } from '@/types/wizard'

const SLIDES = [
  { role: 'cover', label: 'Cover', headline: 'A sample headline for the cover slide', opening: 'The opening line that sets up the story.' },
  { role: 'content', label: 'Content 1', headline: 'A sample point title', opening: 'A short explanation that makes this point easy to follow.' },
  { role: 'cta', label: 'CTA', headline: 'Follow', opening: 'Follow for more stories like this.' }
] as const

/** The default output ratio, shared by every account preview regardless of template. */
const PREVIEW_ASPECT: WizardAspect = '4/5'

/**
 * Preview of the chosen template as three slides: cover, content, cta.
 *
 * The frame is the left column of the detail dialog, not a fixed square floating in a panel: the
 * picture is what the account publishes with, so it takes the room the dialog has and the facts sit
 * beside it.
 *
 * Every account previews at the default 4:5. A template is a design system, not a ratio — the same
 * arrangement renders at any ratio the draft asks for — so the preview shows the one shape every
 * account is measured against, and changing the template never changes the frame.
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
      ref={swipe.viewportRef}
      role='group'
      aria-roledescription='carousel'
      aria-label='Template preview'
      onTouchStart={swipe.onTouchStart}
      onTouchEnd={swipe.onTouchEnd}
      className='bg-muted relative h-full w-full overflow-hidden'
    >
      <SlideTrack index={active}>
        {SLIDES.map((slide) => (
          <TemplateSlide
            key={slide.role}
            aspect={PREVIEW_ASPECT}
            accent={template.accent}
            tagBackground={template.tagBackground}
            footerBackground={template.footerBackground}
            backdrop={template.backdrop}
            // No sample photo: the preview shows the template's own canvas and type, which is what
            // the operator is choosing between. A stock picture would hide the design behind it.
            imageUrl={null}
            framing={DEFAULT_FRAMING}
            headline={slide.headline}
            opening={slide.opening}
            handle={displayAccountHandle(handle)}
            textStyle={DEFAULT_TEXT_STYLE}
            role={slide.role}
            className='h-full! w-full!'
          />
        ))}
      </SlideTrack>

      <button
        type='button'
        aria-label='Previous slide'
        disabled={active === 0}
        onClick={() => setActive((value) => Math.max(0, value - 1))}
        className='group absolute inset-y-0 left-0 z-20 flex w-16 items-center justify-start pl-3 focus-visible:outline-none disabled:cursor-default'
      >
        <span
          className={cn(
            'bg-background/80 flex size-11 items-center justify-center rounded-full shadow-sm backdrop-blur group-focus-visible:ring-2 group-focus-visible:ring-ring',
            active === 0 && 'opacity-40'
          )}
        >
          <ArrowLeftIcon aria-hidden='true' className='size-4' />
        </span>
      </button>

      <button
        type='button'
        aria-label='Next slide'
        disabled={active === SLIDES.length - 1}
        onClick={() => setActive((value) => Math.min(SLIDES.length - 1, value + 1))}
        className='group absolute inset-y-0 right-0 z-20 flex w-16 items-center justify-end pr-3 focus-visible:outline-none disabled:cursor-default'
      >
        <span
          className={cn(
            'bg-background/80 flex size-11 items-center justify-center rounded-full shadow-sm backdrop-blur group-focus-visible:ring-2 group-focus-visible:ring-ring',
            active === SLIDES.length - 1 && 'opacity-40'
          )}
        >
          <ArrowRightIcon aria-hidden='true' className='size-4' />
        </span>
      </button>

      {/* Bottom-centred, the same place the content detail puts them: one position for slide
          position across the app. */}
      <div
        aria-live='polite'
        aria-atomic='true'
        className='bg-foreground/60 text-background absolute bottom-3 left-1/2 flex -translate-x-1/2 items-center rounded-full px-2.5 py-2 backdrop-blur'
      >
        <span className='sr-only'>
          Slide {active + 1} of {SLIDES.length}
        </span>
        <SlideDots count={SLIDES.length} index={active} className='px-0.5' />
      </div>
    </div>
  )
}

export default AccountTemplateCarousel
