import { useState } from 'react'

import { CircleDashedIcon, ImageSquareIcon, WarningIcon } from '@phosphor-icons/react'

import TemplateSlide, { type TemplateRole } from '@/components/simedia/wizard/TemplateSlide'
import TextField from '@/components/simedia/wizard/TextField'
import { Alert, AlertDescription } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'
import { Card, CardContent } from '@/components/ui/card'
import { Label } from '@/components/ui/label'
import { carouselSlideCount, displayAccountHandle } from '@/lib/wizard'
import { cn } from '@/lib/utils'
import type { NarviaTemplate } from '@/types/narvia-types'
import type { TextStyleKey, WizardDraft } from '@/types/wizard'

const DETAIL_TABS = [
  { id: 'text', label: 'Text' },
  { id: 'caption', label: 'Caption' }
] as const

type DetailTab = (typeof DETAIL_TABS)[number]['id']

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

/**
 * Detail step: canvas on the left, an independently scrolling editor column on the right.
 *
 * 736×439 gives the canvas roughly 330px and the editor the rest. The editor scrolls inside its own
 * column so the canvas never leaves view; that is the only way five copy fields plus their size
 * sliders fit without turning the step into one long scroll.
 */
export const DetailStep = ({
  draft,
  template,
  activeSlide,
  onActiveSlide,
  onField,
  onHashtags,
  onSlideField,
  onTextStyle
}: {
  draft: WizardDraft
  template: NarviaTemplate | null
  activeSlide: number
  onActiveSlide: (index: number) => void
  onField: (field: 'title' | 'category' | 'headline' | 'opening' | 'caption', value: string) => void
  onHashtags: (value: string) => void
  onSlideField: (slideId: string, field: 'headline' | 'body', value: string) => void
  onTextStyle: (key: TextStyleKey, percent: number) => void
}) => {
  const [tab, setTab] = useState<DetailTab>('text')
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
      <EmptyState
        title='No slides yet'
        description='Add media in the Media step to start writing the copy.'
      />
    )
  }

  return (
    <div className='flex h-full min-h-0 gap-3'>
      <div className='flex min-h-0 w-[330px] shrink-0 flex-col gap-2'>
        <div className='min-h-0 flex-1 overflow-hidden rounded-lg border'>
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
        </div>

        <div className='flex shrink-0 items-center justify-between gap-2'>
          <Button
            type='button'
            variant='ghost'
            size='sm'
            className='h-8 px-2 text-xs'
            disabled={safeIndex === 0}
            onClick={() => onActiveSlide(safeIndex - 1)}
          >
            Previous
          </Button>

          <div className='flex items-center gap-1'>
            {Array.from({ length: total }, (_, index) => (
              <button
                key={index}
                type='button'
                onClick={() => onActiveSlide(index)}
                aria-label={`Open ${slideLabel(draft, index, total)}`}
                aria-current={index === safeIndex ? 'true' : undefined}
                className={cn(
                  'size-1.5 rounded-full transition-colors',
                  index === safeIndex ? 'bg-foreground' : 'bg-foreground/25'
                )}
              />
            ))}
            <span className='text-muted-foreground ml-1 font-mono text-xs tabular-nums'>
              {safeIndex + 1}/{total}
            </span>
          </div>

          <Button
            type='button'
            variant='ghost'
            size='sm'
            className='h-8 px-2 text-xs'
            disabled={safeIndex >= total - 1}
            onClick={() => onActiveSlide(safeIndex + 1)}
          >
            Next
          </Button>
        </div>
      </div>

      <div className='flex min-h-0 min-w-0 flex-1 flex-col gap-2'>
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

        <div className='min-h-0 flex-1 overflow-y-auto pr-1'>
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
                      value={draft.title}
                      onChange={(event) => onField('title', event.target.value)}
                      className='border-input h-10 rounded-lg border bg-transparent px-3 text-sm'
                    />
                  </div>

                  <div className='flex flex-col gap-1.5'>
                    <Label htmlFor='content-category' className='text-sm font-medium'>
                      Category
                    </Label>
                    <input
                      id='content-category'
                      value={draft.category}
                      maxLength={24}
                      onChange={(event) => onField('category', event.target.value)}
                      className='border-input h-10 rounded-lg border bg-transparent px-3 text-sm'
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
                  />

                  <TextField
                    fieldKey='cover_opening'
                    label='Opening text'
                    value={draft.opening}
                    percent={draft.textStyle.cover_opening}
                    onChange={(value) => onField('opening', value)}
                    onPercentChange={(percent) => onTextStyle('cover_opening', percent)}
                    placeholder='One or two sentences under the headline'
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
                    />
                  )}

                  <TextField
                    fieldKey={isCtaSlide ? 'cta_text' : 'slide_body'}
                    label={isCtaSlide ? 'Call to action' : 'Explanation'}
                    value={slide?.body ?? ''}
                    percent={draft.textStyle[isCtaSlide ? 'cta_text' : 'slide_body']}
                    onChange={(value) => slide && onSlideField(slide.id, 'body', value)}
                    onPercentChange={(percent) => onTextStyle(isCtaSlide ? 'cta_text' : 'slide_body', percent)}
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
                  className='border-input h-10 rounded-lg border bg-transparent px-3 text-sm'
                />
              </div>

              <Card size='sm'>
                <CardContent className='flex items-center gap-2 pt-4 text-xs text-muted-foreground'>
                  <ImageSquareIcon aria-hidden='true' className='size-4' />
                  Sizes apply to every slide in this content.
                </CardContent>
              </Card>
            </div>
          )}
        </div>
      </div>
    </div>
  )
}

export default DetailStep


