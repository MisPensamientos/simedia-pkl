import { useState } from 'react'

import { CaretLeftIcon, CaretRightIcon, CheckCircleIcon, CircleDashedIcon } from '@phosphor-icons/react'

import TemplateSlide from '@/components/simedia/wizard/TemplateSlide'
import { Separator } from '@/components/ui/separator'
import { carouselSlideCount, displayAccountHandle } from '@/lib/wizard'
import { cn } from '@/lib/utils'
import type { InstagramAccount, NarviaTemplate } from '@/types/narvia-types'
import type { WizardDraft } from '@/types/wizard'

const slideLabel = (draft: WizardDraft, index: number, total: number): string => {
  if (draft.format === 'Single Image') {
    return 'Image'
  }

  if (index === 0) {
    return 'Cover'
  }

  if (index === total - 1) {
    return 'Closing'
  }

  return `Slide ${index + 1}`
}

const DetailRow = ({ label, value }: { label: string; value: string }) => (
  <div className='flex min-w-0 flex-col gap-0.5'>
    <span className='text-muted-foreground text-xs'>{label}</span>
    <span className='text-foreground truncate text-sm'>{value}</span>
  </div>
)

/**
 * Publication step.
 *
 * The canvas fills its column with no padding and carries its own slide arrows, the same way the
 * Detail step does. The facts sit in the narrow column beside it — account, format, ratio, slides,
 * template, news source — stated as label/value pairs rather than cards. That column scrolls with
 * its scrollbar hidden, because the panel height is fixed.
 */
export const PublicationStep = ({
  draft,
  template,
  news,
  accounts
}: {
  draft: WizardDraft
  template: NarviaTemplate | null
  news: { title: string; source: string } | null
  accounts: InstagramAccount[]
}) => {
  const [activeSlide, setActiveSlide] = useState(0)

  const accountLabel = draft.accountName
    ? displayAccountHandle(draft.accountName)
    : (accounts.find((account) => account.connected)?.handle ?? '')
  const total = carouselSlideCount(draft)
  const safeIndex = Math.min(activeSlide, total - 1)
  const slide = draft.slides[safeIndex] ?? null
  const media = draft.media[safeIndex] ?? null
  const isCover = safeIndex === 0
  const isClosing = draft.format === 'Carousel' && safeIndex === total - 1
  const connected = accounts.some((account) => account.connected)

  if (!accountLabel) {
    return (
      <div className='flex flex-col items-center justify-center gap-3 px-6 py-12 text-center'>
        <span className='bg-muted text-muted-foreground flex size-10 items-center justify-center rounded-full'>
          <CircleDashedIcon aria-hidden='true' className='size-5' />
        </span>
        <div className='flex flex-col gap-1'>
          <p className='text-sm font-medium'>No target account yet</p>
          <p className='text-muted-foreground text-sm'>Choose an account before publishing.</p>
        </div>
      </div>
    )
  }

  return (
    <div className='flex h-full min-h-0 flex-col gap-3 md:flex-row md:gap-4'>
      <div className='bg-background relative flex min-h-0 shrink-0 basis-[60%] items-center justify-center overflow-hidden md:h-full md:flex-1 md:basis-auto md:w-[452px] md:flex-none'>
        <TemplateSlide
          aspect={draft.aspect}
          accent={template?.accent ?? 'var(--template-accent)'}
          imageUrl={media?.url ?? null}
          framing={media?.framing ?? slide?.framing ?? { fit: 'cover', x: 50, y: 50, zoom: 1 }}
          category={draft.category || 'NEWS'}
          headline={isCover || isClosing ? draft.headline : (slide?.headline ?? '')}
          opening={isCover ? draft.opening : (slide?.body ?? '')}
          handle={accountLabel}
          textStyle={draft.textStyle}
          role={isClosing ? 'cta' : isCover ? (draft.format === 'Carousel' ? 'cover' : 'single') : 'content'}
        />

        {total > 1 && (
          <>
            <button
              type='button'
              aria-label='Previous slide'
              disabled={safeIndex === 0}
              onClick={() => setActiveSlide(safeIndex - 1)}
              className='bg-foreground/60 text-background hover:bg-foreground/80 absolute top-1/2 left-2 z-20 flex size-8 -translate-y-1/2 items-center justify-center rounded-full transition-colors disabled:opacity-30'
            >
              <CaretLeftIcon aria-hidden='true' className='size-4' />
            </button>

            <button
              type='button'
              aria-label='Next slide'
              disabled={safeIndex >= total - 1}
              onClick={() => setActiveSlide(safeIndex + 1)}
              className='bg-foreground/60 text-background hover:bg-foreground/80 absolute top-1/2 right-2 z-20 flex size-8 -translate-y-1/2 items-center justify-center rounded-full transition-colors disabled:opacity-30'
            >
              <CaretRightIcon aria-hidden='true' className='size-4' />
            </button>

            <span className='bg-foreground/60 text-background absolute bottom-2 left-1/2 z-20 -translate-x-1/2 rounded-full px-2 py-0.5 font-mono text-[11px] tabular-nums'>
              {safeIndex + 1} / {total}
            </span>
          </>
        )}
      </div>

      <div className='no-scrollbar flex min-h-0 w-full min-w-0 flex-1 flex-col gap-3 overflow-y-auto md:flex-none md:w-[274px]'>
        <div className='flex items-center gap-2'>
          {connected ? (
            <CheckCircleIcon aria-hidden='true' className='text-primary size-4 shrink-0' weight='fill' />
          ) : null}
          <span className='truncate text-sm font-medium'>{accountLabel}</span>
          <span className='text-muted-foreground shrink-0 text-xs'>{connected ? 'Connected' : 'Not connected'}</span>
        </div>

        <Separator />

        <div className='grid grid-cols-2 gap-3'>
          <DetailRow label='Format' value={draft.format === 'Single Image' ? 'Single image' : 'Carousel'} />
          <DetailRow label='Ratio' value={draft.aspect} />
          <DetailRow label='Slides' value={String(total)} />
          <DetailRow label='Template' value={template?.name ?? 'Default'} />
        </div>

        <Separator />

        <DetailRow label='News source' value={news ? `${news.source} — ${news.title}` : 'No news source (manual)'} />

        <div className='flex flex-col gap-1'>
          <span className='text-muted-foreground text-xs'>Slides in this post</span>
          <div className='flex flex-wrap gap-1'>
            {Array.from({ length: total }, (_, index) => (
              <span
                key={index}
                className={cn(
                  'rounded-md border px-2 py-0.5 text-xs',
                  index === safeIndex ? 'border-primary text-foreground' : 'border-border text-muted-foreground'
                )}
              >
                {slideLabel(draft, index, total)}
              </span>
            ))}
          </div>
        </div>

        <p className='text-muted-foreground mt-auto text-xs'>
          Saving keeps this post as a draft. Publishing and scheduling happen in the Publication panel.
        </p>
      </div>
    </div>
  )
}

export default PublicationStep
