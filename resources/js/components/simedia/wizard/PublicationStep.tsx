import { useState } from 'react'

import { CheckCircleIcon, CircleDashedIcon } from '@phosphor-icons/react'

import TemplateSlide from '@/components/simedia/wizard/TemplateSlide'
import { Button } from '@/components/ui/button'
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
  <div className='flex flex-col gap-0.5'>
    <span className='text-muted-foreground text-xs'>{label}</span>
    <span className='text-foreground truncate text-sm'>{value}</span>
  </div>
)

/**
 * Publication step: the canvas leads, the facts sit beside it, and one action closes the flow.
 *
 * The source stacked a slide gallery, a format label, an account card, and the save button, which
 * at 736×439 would have pushed the canvas off the screen. This layout gives the canvas a fixed
 * column and states the account, format, slide count, template, and news source as label/value
 * pairs — no icon tiles, no repeated cards — so the operator can check the post before saving.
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
    <div className='flex h-full min-h-0 gap-4'>
      <div className='flex min-h-0 w-[300px] shrink-0 flex-col gap-2'>
        <div className='min-h-0 flex-1 overflow-hidden rounded-lg border'>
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
        </div>

        <div className='flex shrink-0 items-center justify-between gap-2'>
          <Button
            type='button'
            variant='ghost'
            size='sm'
            className='h-8 px-2 text-xs'
            disabled={safeIndex === 0}
            onClick={() => setActiveSlide(safeIndex - 1)}
          >
            Previous
          </Button>

          <span className='text-muted-foreground font-mono text-xs tabular-nums'>
            {safeIndex + 1} / {total}
          </span>

          <Button
            type='button'
            variant='ghost'
            size='sm'
            className='h-8 px-2 text-xs'
            disabled={safeIndex >= total - 1}
            onClick={() => setActiveSlide(safeIndex + 1)}
          >
            Next
          </Button>
        </div>
      </div>

      <div className='flex min-h-0 min-w-0 flex-1 flex-col justify-between gap-3'>
        <div className='flex flex-col gap-3'>
          <div className='flex items-center gap-2'>
            {connected ? (
              <CheckCircleIcon aria-hidden='true' className='text-primary size-4 shrink-0' weight='fill' />
            ) : null}
            <span className='text-sm font-medium'>{accountLabel}</span>
            <span className='text-muted-foreground text-xs'>{connected ? 'Connected' : 'Not connected'}</span>
          </div>

          <Separator />

          <div className='grid grid-cols-2 gap-3'>
            <DetailRow label='Format' value={draft.format === 'Single Image' ? 'Single image' : 'Carousel'} />
            <DetailRow label='Ratio' value={draft.aspect} />
            <DetailRow label='Slides' value={String(total)} />
            <DetailRow label='Template' value={template?.name ?? 'Default'} />
          </div>

          <Separator />

          <DetailRow
            label='News source'
            value={news ? `${news.source} — ${news.title}` : 'No news source (manual)'}
          />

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
        </div>

        <p className='text-muted-foreground text-xs'>
          Saving keeps this post as a draft. Publishing and scheduling happen in the Publication panel.
        </p>
      </div>
    </div>
  )
}

export default PublicationStep
