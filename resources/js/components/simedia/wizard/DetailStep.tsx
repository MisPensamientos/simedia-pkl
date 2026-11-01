import { CaretLeftIcon, CaretRightIcon, CircleDashedIcon, ImageSquareIcon, WarningIcon } from '@phosphor-icons/react'

import TemplateSlide, { type TemplateRole } from '@/components/simedia/wizard/TemplateSlide'
import TextField from '@/components/simedia/wizard/TextField'
import { Alert, AlertDescription } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'
import { Label } from '@/components/ui/label'
import { carouselSlideCount, displayAccountHandle } from '@/lib/wizard'
import { cn } from '@/lib/utils'
import type { NarviaTemplate } from '@/types/narvia-types'
import type { DetailTabKey } from '@/components/simedia/wizard/WizardValidationNotice'
import type { TextStyleKey, WizardDraft } from '@/types/wizard'

const DETAIL_TABS = [
  { id: 'text', label: 'Text' },
  { id: 'caption', label: 'Caption' }
] as const

/** Conservative check: does the copy look longer than the space it has? */
const estimateOverflow = (headline: string, opening: string, aspect: WizardDraft['aspect']): boolean =>
  headline.trim().length + opening.trim().length > (aspect === '1/1' ? 150 : 190)

const EmptyState = ({ title, description }: { title: string; description: string }) => (
  <div className='flex flex-col items-center justify-center gap-3 px-6 py-12 text-center'>
    <div className='bg-muted text-muted-foreground flex size-10 items-center justify-center rounded-full'>
      <CircleDashedIcon aria-hidden='true' className='size-5' />
    </div>
    <div className='flex flex-col gap-1'>
      <p className='text-sm font-medium'>{title}</p>
      <p className='text-muted-foreground max-w-md text-sm text-balance'>{description}</p>
    </div>
  </div>
)

/**
 * Detail step.
 *
 * The canvas fills its column edge to edge — no padding, no border — and the photo fills the
 * canvas, matching the create flow it was measured against. Slide movement happens on the canvas
 * itself: two arrows float over its middle edges when there is more than one slide, and the counter
 * sits at the foot. There are no Previous/Next buttons below.
 *
 * The copy column is narrow on purpose (274px, the width of the reference's caption column), so the
 * canvas stays the largest thing on screen. Each field's size slider sits beneath its textarea at
 * the same width; the column scrolls with its scrollbar hidden.
 */
export const DetailStep = ({
  draft,
  template,
  activeSlide,
  onActiveSlide,
  onField,
  onHashtags,
  onSlideField,
  onTextStyle,
  tab,
  onTabChange,
  invalidFields = []
}: {
  draft: WizardDraft
  template: NarviaTemplate | null
  activeSlide: number
  onActiveSlide: (index: number) => void
  onField: (field: 'title' | 'category' | 'headline' | 'opening' | 'caption', value: string) => void
  onHashtags: (value: string) => void
  onSlideField: (slideId: string, field: 'headline' | 'body', value: string) => void
  onTextStyle: (key: TextStyleKey, percent: number) => void
  tab: DetailTabKey
  onTabChange: (tab: DetailTabKey) => void
  /** Ids of fields that are still empty after a blocked Next. */
  invalidFields?: string[]
}) => {
  const setTab = onTabChange
  const isInvalid = (fieldId: string) => invalidFields.includes(fieldId)
  const total = carouselSlideCount(draft)
  const safeIndex = Math.min(activeSlide, total - 1)
  const slide = draft.slides[safeIndex] ?? null
  const media = draft.media[safeIndex] ?? null
  const isCoverSlide = safeIndex === 0
  const isCtaSlide = draft.format === 'Carousel' && safeIndex === total - 1
  const slideRole: TemplateRole = isCtaSlide
    ? 'cta'
    : isCoverSlide
      ? draft.format === 'Carousel'
        ? 'cover'
        : 'single'
      : 'content'
  const overflow = estimateOverflow(draft.headline, draft.opening, draft.aspect)

  if (!draft.slides.length) {
    return (
      <EmptyState title='No slides yet' description='Add media in the Media step to start writing the copy.' />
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
          headline={isCoverSlide ? draft.headline : (slide?.headline ?? '')}
          opening={isCoverSlide ? draft.opening : (slide?.body ?? '')}
          handle={displayAccountHandle(draft.accountName)}
          textStyle={draft.textStyle}
          role={slideRole}
        />

        {total > 1 && (
          <>
            <button
              type='button'
              aria-label='Previous slide'
              disabled={safeIndex === 0}
              onClick={() => onActiveSlide(safeIndex - 1)}
              className='bg-foreground/60 text-background hover:bg-foreground/80 disabled:opacity-30 absolute top-1/2 left-2 z-20 flex size-8 -translate-y-1/2 items-center justify-center rounded-full transition-colors'
            >
              <CaretLeftIcon aria-hidden='true' className='size-4' />
            </button>

            <button
              type='button'
              aria-label='Next slide'
              disabled={safeIndex >= total - 1}
              onClick={() => onActiveSlide(safeIndex + 1)}
              className='bg-foreground/60 text-background hover:bg-foreground/80 disabled:opacity-30 absolute top-1/2 right-2 z-20 flex size-8 -translate-y-1/2 items-center justify-center rounded-full transition-colors'
            >
              <CaretRightIcon aria-hidden='true' className='size-4' />
            </button>

            <span className='bg-foreground/60 text-background absolute bottom-2 left-1/2 z-20 -translate-x-1/2 rounded-full px-2 py-0.5 font-mono text-[11px] tabular-nums'>
              {safeIndex + 1} / {total}
            </span>
          </>
        )}
      </div>

      <div className='flex min-h-0 w-full min-w-0 flex-1 flex-col gap-2 overflow-hidden md:flex-none md:w-[274px]'>
        <div className='flex shrink-0 gap-1' role='tablist' aria-label='Detail sections'>
          {DETAIL_TABS.map((item) => (
            <Button
              key={item.id}
              type='button'
              role='tab'
              aria-selected={tab === item.id}
              variant={tab === item.id ? 'secondary' : 'ghost'}
              size='sm'
              className='h-8 rounded-md px-3 text-xs'
              onClick={() => setTab(item.id)}
            >
              {item.label}
            </Button>
          ))}
        </div>

        <div className='no-scrollbar min-h-0 flex-1 overflow-y-auto'>
          {overflow && (
            <Alert variant='destructive' className='mb-3'>
              <WarningIcon />
              <AlertDescription>
                The copy may be longer than its space. The canvas shrinks the text to fit; shorten the copy or lower
                its size.
              </AlertDescription>
            </Alert>
          )}

          {tab === 'text' ? (
            <div className='flex flex-col gap-4'>
              {isCoverSlide ? (
                <>
                  <div className='flex flex-col gap-1.5'>
                    <Label htmlFor='content-title' className='text-sm font-medium'>
                      Title
                    </Label>
                    <input
                      id='content-title'
                      placeholder='Internal name for this draft'
                      value={draft.title}
                      onChange={(event) => onField('title', event.target.value)}
                      aria-invalid={isInvalid('content-title') || undefined}
                      className={cn('h-10 w-full min-w-0 rounded-lg border bg-transparent px-3 text-sm placeholder:text-muted-foreground focus-visible:outline-none', isInvalid('content-title') ? 'border-destructive ring-destructive/20 ring-2 hover:border-destructive focus-visible:border-destructive focus-visible:ring-destructive/30' : 'border-input hover:border-ring/60 focus-visible:border-ring focus-visible:ring-ring/40 focus-visible:ring-2')}
                    />
                  </div>

                  <div className='flex flex-col gap-1.5'>
                    <Label htmlFor='content-category' className='text-sm font-medium'>
                      Category
                    </Label>
                    <input
                      id='content-category'
                      placeholder='Category shown on the cover'
                      value={draft.category}
                      maxLength={24}
                      onChange={(event) => onField('category', event.target.value)}
                      aria-invalid={isInvalid('content-category') || undefined}
                      className={cn('h-10 w-full min-w-0 rounded-lg border bg-transparent px-3 text-sm placeholder:text-muted-foreground focus-visible:outline-none', isInvalid('content-category') ? 'border-destructive ring-destructive/20 ring-2 hover:border-destructive focus-visible:border-destructive focus-visible:ring-destructive/30' : 'border-input hover:border-ring/60 focus-visible:border-ring focus-visible:ring-ring/40 focus-visible:ring-2')}
                    />
                  </div>

                  <TextField
                    fieldKey='cover_title'
                    label='Cover title'
                    value={draft.headline}
                    percent={draft.textStyle.cover_title}
                    onChange={(value) => onField('headline', value)}
                    onPercentChange={(percent) => onTextStyle('cover_title', percent)}
                    placeholder='Headline shown on the cover'
                    invalid={isInvalid('text-field-cover_title')}
                  />

                  <TextField
                    fieldKey='cover_opening'
                    label='Opening text'
                    value={draft.opening}
                    percent={draft.textStyle.cover_opening}
                    onChange={(value) => onField('opening', value)}
                    onPercentChange={(percent) => onTextStyle('cover_opening', percent)}
                    placeholder='One or two sentences under the headline'
                    invalid={isInvalid('text-field-cover_opening')}
                  />
                </>
              ) : (
                <>
                  {!isCtaSlide && (
                    <TextField
                      fieldKey='slide_title'
                      label='Point title'
                      value={slide?.headline ?? ''}
                      percent={draft.textStyle.slide_title}
                      onChange={(value) => slide && onSlideField(slide.id, 'headline', value)}
                      onPercentChange={(percent) => onTextStyle('slide_title', percent)}
                      placeholder='Short headline for this slide'
                      invalid={isInvalid(`text-field-slide_title-${safeIndex + 1}`)}
                      slideIndex={safeIndex + 1}
                    />
                  )}

                  <TextField
                    fieldKey={isCtaSlide ? 'cta_text' : 'slide_body'}
                    label={isCtaSlide ? 'Call to action' : 'Explanation'}
                    value={slide?.body ?? ''}
                    percent={draft.textStyle[isCtaSlide ? 'cta_text' : 'slide_body']}
                    onChange={(value) => slide && onSlideField(slide.id, 'body', value)}
                    onPercentChange={(percent) => onTextStyle(isCtaSlide ? 'cta_text' : 'slide_body', percent)}
                    placeholder={
                      isCtaSlide
                        ? 'Ask your audience to follow or save this post'
                        : 'A sentence or two that explains this point'
                    }
                    invalid={isInvalid(
                      isCtaSlide
                        ? `text-field-cta_text-${safeIndex + 1}`
                        : `text-field-slide_body-${safeIndex + 1}`
                    )}
                    slideIndex={safeIndex + 1}
                  />
                </>
              )}
            </div>
          ) : (
            <div className='flex flex-col gap-4'>
              <TextField
                fieldKey='slide_body'
                label='Caption'
                value={draft.caption}
                percent={draft.textStyle.slide_body}
                onChange={(value) => onField('caption', value)}
                onPercentChange={(percent) => onTextStyle('slide_body', percent)}
                maxRows={4}
                placeholder='Caption posted with the image'
                showSize={false}
                idPrefix='text-field-caption'
                invalid={isInvalid('text-field-caption')}
              />

              <div className='flex flex-col gap-1.5'>
                <Label htmlFor='content-hashtags' className='text-sm font-medium'>
                  Hashtags
                </Label>
                <input
                  id='content-hashtags'
                  value={draft.hashtags}
                  onChange={(event) => onHashtags(event.target.value)}
                  placeholder='#news #local'
                  aria-invalid={isInvalid('content-hashtags') || undefined}
                  className={cn('h-10 w-full min-w-0 rounded-lg border bg-transparent px-3 text-sm placeholder:text-muted-foreground focus-visible:outline-none', isInvalid('content-hashtags') ? 'border-destructive ring-destructive/20 ring-2 hover:border-destructive focus-visible:border-destructive focus-visible:ring-destructive/30' : 'border-input hover:border-ring/60 focus-visible:border-ring focus-visible:ring-ring/40 focus-visible:ring-2')}
                />
              </div>

              <p className='text-muted-foreground flex items-center gap-2 text-xs'>
                <ImageSquareIcon aria-hidden='true' className='size-4 shrink-0' />
                Sizes apply to every slide in this content.
              </p>
            </div>
          )}
        </div>
      </div>
    </div>
  )
}

export default DetailStep
