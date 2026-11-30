import { useEffect, useRef, useState } from 'react'

import { ArrowClockwiseIcon, ArrowCounterClockwiseIcon, ArrowLeftIcon, ArrowRightIcon, CircleDashedIcon, ImageSquareIcon } from '@phosphor-icons/react'

import { useLocale } from '@/components/LocaleProvider'
import CarouselArrow from '@/components/simedia/CarouselArrow'
import TemplateSlide, { type TemplateRole } from '@/components/simedia/wizard/TemplateSlide'
import { VideoPlayToggle } from '@/components/simedia/VideoPlayToggle'
import TextField from '@/components/simedia/wizard/TextField'
import SlideDots from '@/components/simedia/SlideDots'
import SlideTrack from '@/components/simedia/SlideTrack'
import VideoCoverPicker from '@/components/simedia/wizard/VideoCoverPicker'
import DetailMediaTab from '@/components/simedia/wizard/DetailMediaTab'
import { VideoTimeline, formatClipTime } from '@/components/simedia/wizard/VideoTimeline'
import { Button } from '@/components/ui/button'
import { Label } from '@/components/ui/label'
import { Switch } from '@/components/ui/switch'
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs'
import { captureVideoFrame } from '@/lib/video'
import { useVideoFrames } from '@/hooks/use-video-frames'
import { TEXT_REWRITE_LIMITS, useTextRewrite, type RewriteField } from '@/hooks/use-text-rewrite'
import type { ImportedMedia } from '@/hooks/use-media-scrape'
import { useSlideSwipe } from '@/hooks/use-slide-swipe'
import { toast } from 'sonner'
import { DEFAULT_COVER_CATEGORY, canvasContainClass, carouselSlideCount, displayAccountHandle, isSlideShowSource, isSlideSlotEnabled, isSlideTemplateEnabled, isTemplateSlotEnabled, slideHiddenSlots, slideNewsSource } from '@/lib/wizard'
import { formatSourceBadge } from '@/lib/photo-credit'
import { resolveRoleTemplateConfig } from '@/lib/template-role-config'
import { videoMaxSeconds } from '@/lib/video-limits'
import { cn } from '@/lib/utils'
import type { NarviaTemplate } from '@/types/narvia-types'
import type { SlotKey } from '@/types/template-config'
import type { DetailTabKey } from '@/components/simedia/wizard/WizardValidationNotice'
import type { TextStyleKey, WizardDraft, WizardMedia } from '@/types/wizard'

const DETAIL_TABS = [
  { id: 'text', label: 'Text' },
  { id: 'caption', label: 'Caption' },
  { id: 'media', label: 'Media' }
] as const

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
  onMediaChange,
  onReplaceSlideMedia,
  onToggleSlideTemplate,
  onReorderSlide,
  onShowCategory,
  onToggleSlideSlot,
  onShowSource,
  onCreditInCaption,
  newsSource,
  lockStaticFields = false,
  contentId = null,
  imageStyle = 'photo',
  onImageStyleChange,
  onSlideImageGenerated,
  tab,
  onTabChange,
  invalidFields = [],
  canUndo = false,
  canRedo = false,
  onUndo,
  onRedo
}: {
  draft: WizardDraft
  template: NarviaTemplate | null
  activeSlide: number
  onActiveSlide: (index: number) => void
  onField: (field: 'title' | 'category' | 'headline' | 'opening' | 'caption', value: string) => void
  onHashtags: (value: string) => void
  onSlideField: (slideId: string, field: 'headline' | 'body', value: string) => void
  onTextStyle: (key: TextStyleKey, percent: number) => void
  onMediaChange: (id: string, patch: Partial<WizardMedia>) => void
  onReplaceSlideMedia?: (slideIndex: number, media: ImportedMedia) => void
  onToggleSlideTemplate: (slideIndex: number, enabled: boolean) => void
  onReorderSlide: (from: number, to: number) => void
  onShowCategory: (value: boolean) => void
  onToggleSlideSlot: (slideIndex: number, slotKey: SlotKey, enabled: boolean) => void
  onShowSource: (slideIndex: number, value: boolean) => void
  onCreditInCaption: (value: boolean) => void
  newsSource?: string | null
  /** The saved draft's id; a slide can only be drawn once the row exists. */
  contentId?: number | null
  /** The style every new image starts from, held by the draft. */
  imageStyle?: string
  onImageStyleChange?: (value: string) => void
  /** A freshly drawn picture replaces the media of that slide. */
  onSlideImageGenerated?: (slideIndex: number, url: string) => void
  /** Editorial Card owns category and opening; the editor cannot change them. */
  lockStaticFields?: boolean
  tab: DetailTabKey
  onTabChange: (tab: DetailTabKey) => void
  /** Ids of fields that are still empty after a blocked Next. */
  invalidFields?: string[]
  canUndo?: boolean
  canRedo?: boolean
  onUndo?: () => void
  onRedo?: () => void
}) => {
  const { t, tText } = useLocale()
  const setTab = onTabChange
  const isInvalid = (fieldId: string) => invalidFields.includes(fieldId)
  const total = carouselSlideCount(draft)
  const safeIndex = Math.min(activeSlide, total - 1)
  const swipe = useSlideSwipe({ count: total, index: safeIndex, onChange: onActiveSlide, keyboard: true })
  const slide = draft.slides[safeIndex] ?? null
  const activeMedia = draft.media[safeIndex] ?? null
  const slideTemplateEnabled = isSlideTemplateEnabled(slide)
  const isCoverSlide = safeIndex === 0
  const isCtaSlide = draft.format === 'Carousel' && safeIndex === total - 1
  const activeRole = isCtaSlide ? 'cta' : isCoverSlide ? 'cover' : 'content'
  const roleSlotStyles = template?.customConfig ? resolveRoleTemplateConfig(template.customConfig, activeRole).slotStyles : undefined
  const headlineFontPt = roleSlotStyles?.headline?.fontSize ?? null
  const openingFontPt = roleSlotStyles?.opening?.fontSize ?? null
  const slot = (key: 'category' | 'headline' | 'opening' | 'handle' | 'source'): boolean => isTemplateSlotEnabled(template, key, activeRole)
  const isVideo = activeMedia?.kind === 'video'
  const videoFrames = useVideoFrames(isVideo ? activeMedia : null)
  const previewVideo = useRef<HTMLVideoElement>(null)
  const [playhead, setPlayhead] = useState(0)
  const [videoPlaying, setVideoPlaying] = useState(false)
  const rewrite = useTextRewrite()
  const coverRequest = useRef(0)
  const tabs = isVideo ? [{ id: 'crop' as const, label: 'Crop' }, ...DETAIL_TABS] : DETAIL_TABS
  const activeTab = tabs.some((item) => item.id === tab) ? tab : 'text'

  useEffect(() => {
    if (!isVideo || !activeMedia || videoFrames.duration === null) {
      return
    }

    if (activeMedia.duration === videoFrames.duration && activeMedia.clipStart !== undefined && activeMedia.clipEnd !== undefined) {
      return
    }

    onMediaChange(activeMedia.id, {
      duration: videoFrames.duration,
      clipStart: activeMedia.clipStart ?? 0,
      clipEnd: activeMedia.clipEnd ?? videoFrames.duration
    })
  }, [activeMedia, isVideo, onMediaChange, videoFrames.duration])

  const rewriteActions = (field: RewriteField, value: string, apply: (value: string) => void) => ({
    onHook: () => void rewrite.run({ field, action: 'hook', value, onApply: apply }),
    onShorten: () => void rewrite.run({ field, action: 'shorten', value, onApply: apply }),
    rewriting: rewrite.pending?.field === field ? rewrite.pending.action : null,
    rewriteBusy: rewrite.pending !== null,
    canHook: value.trim().length >= 10,
    canShorten: value.trim().length > TEXT_REWRITE_LIMITS[field].shorten
  })

  if (!draft.slides.length) {
    return (
      <EmptyState title={t('No slides yet')} description={t('Add media in the Media step to start writing the copy.')} />
    )
  }

  return (
    <div className='flex h-full min-h-0 flex-col gap-3 md:flex-row md:gap-4'>
      <div
        ref={swipe.viewportRef}
        // A phone gets a thumbnail, not a canvas: 180px leaves room for the fields under it, the way
        // Instagram's own compose screen does. Desktop keeps the full-height canvas.
        className={cn(
          'bg-background relative flex h-[180px] min-h-0 max-h-[180px] shrink-0 items-center justify-center overflow-hidden md:h-full md:max-h-none md:min-w-0 md:flex-1',
          swipe.cursorClass
        )}
        onTouchStart={swipe.onTouchStart}
        onTouchEnd={swipe.onTouchEnd}
        onPointerDown={swipe.onPointerDown}
        onPointerMove={swipe.onPointerMove}
        onPointerUp={swipe.onPointerUp}
        onPointerCancel={swipe.onPointerCancel}
        onClickCapture={swipe.onClickCapture}
      >
        <SlideTrack index={safeIndex} dragOffset={swipe.dragOffset} dragging={swipe.dragging}>
          {Array.from({ length: total }, (_, slideIndex) => {
            const isCover = slideIndex === 0
            const isCta = draft.format === 'Carousel' && slideIndex === total - 1
            const row = draft.slides[slideIndex] ?? null
            const role: TemplateRole = isCta
              ? 'cta'
              : isCover
                ? draft.format === 'Carousel'
                  ? 'cover'
                  : 'single'
                : 'content'

            const media = draft.media[slideIndex]
            const activeForSlide = slideIndex === safeIndex
            const enabledForSlide = isSlideTemplateEnabled(row)

            if (media?.kind === 'video') {
              return (
                <div key={media.id} className='relative flex size-full items-center justify-center [container-type:size]'>
                  <TemplateSlide
                    aspect={draft.aspect}
                    className={canvasContainClass(draft.aspect)}
                    layout={template?.layout}
                    customConfig={template?.customConfig ?? null}
                    templateEnabled={enabledForSlide}
                    slideIndex={slideIndex}
                    slideCount={total}
                    showCategory={draft.showCategory !== false}
                    hiddenSlots={slideHiddenSlots(row)}
                    showSource={isSlideShowSource(draft, slideIndex)}
                    newsSource={slideNewsSource(draft, slideIndex, newsSource)}
                    accent={template?.accent}
                    tagBackground={template?.tagBackground}
                    footerBackground={template?.footerBackground}
                    imageUrl={media.coverUrl ?? null}
                    videoUrl={media.url}
                    videoPoster={media.coverUrl ?? null}
                    videoKeepAudio={media.keepAudio !== false}
                    videoClipStart={media.clipStart}
                    videoClipEnd={media.clipEnd}
                    videoRef={activeForSlide ? previewVideo : undefined}
                    onVideoTimeUpdate={activeForSlide ? setPlayhead : undefined}
                    onVideoPlayingChange={activeForSlide ? setVideoPlaying : undefined}
                    framing={media.framing}
                    category={(draft.category ?? '').trim() || DEFAULT_COVER_CATEGORY}
                    headline={isCover ? draft.headline : (row?.headline ?? '')}
                    opening={isCover ? draft.opening : (row?.body ?? '')}
                    handle={displayAccountHandle(draft.accountName)}
                    textStyle={draft.textStyle}
                    role={role}
                  />

                  {activeForSlide ? (
                    <VideoPlayToggle
                      playing={videoPlaying}
                      onToggle={() => {
                        if (previewVideo.current?.paused) {
                          void previewVideo.current.play()
                        } else {
                          previewVideo.current?.pause()
                        }
                      }}
                    />
                  ) : null}
                </div>
              )
            }

            return (
              <div key={draft.slides[slideIndex]?.id ?? slideIndex} className='flex size-full items-center justify-center [container-type:size]'>
                <TemplateSlide
                  aspect={draft.aspect}
                  layout={template?.layout}
                  customConfig={template?.customConfig ?? null}
                  templateEnabled={enabledForSlide}
                  slideIndex={slideIndex}
                  slideCount={total}
                  showCategory={draft.showCategory !== false}
                  hiddenSlots={slideHiddenSlots(row)}
                  showSource={isSlideShowSource(draft, slideIndex)}
                  newsSource={slideNewsSource(draft, slideIndex, newsSource)}
                  accent={template?.accent}
                  tagBackground={template?.tagBackground}
                  footerBackground={template?.footerBackground}
                  // A slide with no picture still shows what the template looks like, and the
                  // backdrop says so instead of pretending to be a photograph.
                  backdrop={
                    draft.media[slideIndex]?.kind === 'video'
                      ? draft.media[slideIndex]?.coverUrl
                        ? undefined
                        : template?.backdrop
                      : draft.media[slideIndex]?.url
                        ? undefined
                        : template?.backdrop
                  }
                  imageUrl={
                    draft.media[slideIndex]?.kind === 'video'
                      ? (draft.media[slideIndex]?.coverUrl ?? null)
                      : (draft.media[slideIndex]?.url ?? null)
                  }
                  framing={
                    draft.media[slideIndex]?.framing ??
                    row?.framing ?? { fit: 'cover', x: 50, y: 50, zoom: 1 }
                  }
                  category={(draft.category ?? '').trim() || DEFAULT_COVER_CATEGORY}
                  headline={isCover ? draft.headline : (row?.headline ?? '')}
                  opening={isCover ? draft.opening : (row?.body ?? '')}
                  handle={displayAccountHandle(draft.accountName)}
                  textStyle={draft.textStyle}
                  role={role}
                  className={canvasContainClass(draft.aspect)}
                />
              </div>
            )
          })}
        </SlideTrack>

        {total > 1 && (
          <>
            <CarouselArrow
              direction='left'
              label={t('Previous slide')}
              variant='compact'
              disabled={safeIndex === 0}
              onClick={() => onActiveSlide(safeIndex - 1)}
            />

            <CarouselArrow
              direction='right'
              label={t('Next slide')}
              variant='compact'
              disabled={safeIndex >= total - 1}
              onClick={() => onActiveSlide(safeIndex + 1)}
            />

            <span
              aria-live='polite'
              aria-atomic='true'
              className='bg-foreground/60 text-background absolute bottom-2 left-1/2 z-20 flex -translate-x-1/2 items-center rounded-full px-2 py-1.5'
            >
              <span className='sr-only'>
                Slide {safeIndex + 1} of {total}
              </span>
              <SlideDots count={total} index={safeIndex} onSelect={onActiveSlide} className='px-0.5' />
            </span>
          </>
        )}
      </div>

      <Tabs
        value={activeTab}
        // Base UI's value is `string | number | null`; the only values rendered here are ours.
        onValueChange={(next) => setTab(next as DetailTabKey)}
        className='flex min-h-0 w-full min-w-0 flex-1 flex-col gap-2 overflow-hidden md:flex-none md:w-[19.5rem] lg:w-[24rem]'
      >
        <div className='flex shrink-0 items-center justify-between gap-2'>
          <TabsList variant='line' aria-label={t('Detail sections')} className='h-auto min-h-14 min-w-0 flex-1 p-1'>
            {tabs.map((item) => (
              <TabsTrigger key={item.id} value={item.id} className='min-h-11 text-xs'>
                {tText(item.label)}
              </TabsTrigger>
            ))}
          </TabsList>

          {onUndo !== undefined && onRedo !== undefined && (
            <div className='flex shrink-0 items-center gap-1 pr-1'>
              <Button
                type='button'
                size='icon-sm'
                variant='outline'
                disabled={!canUndo}
                onClick={onUndo}
                title={t('Undo (Ctrl+Z)')}
                aria-label={t('Undo')}
              >
                <ArrowCounterClockwiseIcon aria-hidden='true' className='size-4' />
              </Button>
              <Button
                type='button'
                size='icon-sm'
                variant='outline'
                disabled={!canRedo}
                onClick={onRedo}
                title={t('Redo (Ctrl+Y)')}
                aria-label={t('Redo')}
              >
                <ArrowClockwiseIcon aria-hidden='true' className='size-4' />
              </Button>
            </div>
          )}
        </div>

        <div className='no-scrollbar min-h-0 flex-1 overflow-y-auto'>
          <TabsContent value='text'>
            <div className='flex flex-col gap-4'>
              <div className='border-border flex flex-col gap-2 border-b pb-3'>
                <div className='flex items-center justify-between gap-3'>
                  <Label htmlFor='slide-template-enabled' className='text-sm font-medium'>
                    Use template
                  </Label>
                  <Switch
                    id='slide-template-enabled'
                    checked={slideTemplateEnabled}
                    onCheckedChange={(enabled) => onToggleSlideTemplate(safeIndex, enabled)}
                  />
                </div>
                {!slideTemplateEnabled ? (
                  <p className='text-muted-foreground text-xs leading-4'>
                    Template overlay is off for this slide. Raw media will be published.
                  </p>
                ) : null}
                {total > 1 ? (
                  <div className='flex items-center justify-between gap-2'>
                    <span className='text-muted-foreground text-xs'>
                      Slide {safeIndex + 1} of {total}
                    </span>
                    <div className='flex gap-1'>
                      <Button
                        type='button'
                        size='sm'
                        variant='outline'
                        disabled={safeIndex === 0}
                        onClick={() => onReorderSlide(safeIndex, safeIndex - 1)}
                      >
                        <ArrowLeftIcon aria-hidden='true' />
                        Move left
                      </Button>
                      <Button
                        type='button'
                        size='sm'
                        variant='outline'
                        disabled={safeIndex >= total - 1}
                        onClick={() => onReorderSlide(safeIndex, safeIndex + 1)}
                      >
                        Move right
                        <ArrowRightIcon aria-hidden='true' />
                      </Button>
                    </div>
                  </div>
                ) : null}
              </div>
              {isCoverSlide ? (
                <>
                  <div className='flex flex-col gap-1.5'>
                    <Label htmlFor='content-title' className='text-sm font-medium'>
                      Title
                    </Label>
                    <input
                      id='content-title'
                      placeholder={t('Internal name for this draft')}
                      value={draft.title}
                      onChange={(event) => onField('title', event.target.value)}
                      aria-invalid={isInvalid('content-title') || undefined}
                      className={cn('h-10 w-full min-w-0 rounded-lg border bg-muted px-3 text-sm placeholder:text-muted-foreground focus-visible:outline-none', isInvalid('content-title') ? 'border-destructive ring-destructive/20 ring-2 hover:border-destructive focus-visible:border-destructive focus-visible:ring-destructive/30' : 'border-input hover:border-ring/60 focus-visible:border-ring focus-visible:ring-ring/40 focus-visible:ring-2')}
                    />
                  </div>

                  {slideTemplateEnabled ? (
                    <>
                  <div className={cn('flex flex-col gap-1.5', !slot('category') && 'hidden')}>
                    <div className='flex items-center justify-between gap-2'>
                      <Label htmlFor='content-category' className='text-sm font-medium'>
                        Category
                      </Label>
                      <Switch
                        id='toggle-show-category'
                        aria-label={t('Show category label')}
                        checked={draft.showCategory !== false}
                        disabled={lockStaticFields}
                        onCheckedChange={onShowCategory}
                      />
                    </div>
                    {draft.showCategory !== false ? (
                      <input
                        id='content-category'
                        placeholder={t('Category shown on the cover')}
                        value={draft.category}
                        maxLength={24}
                        readOnly={lockStaticFields}
                        aria-readonly={lockStaticFields || undefined}
                        onChange={(event) => onField('category', event.target.value)}
                        aria-invalid={isInvalid('content-category') || undefined}
                        className={cn('h-10 w-full min-w-0 rounded-lg border bg-muted px-3 text-sm placeholder:text-muted-foreground focus-visible:outline-none', isInvalid('content-category') ? 'border-destructive ring-destructive/20 ring-2 hover:border-destructive focus-visible:border-destructive focus-visible:ring-destructive/30' : 'border-input hover:border-ring/60 focus-visible:border-ring focus-visible:ring-ring/40 focus-visible:ring-2', lockStaticFields && 'cursor-default opacity-70')}
                      />
                    ) : null}
                  </div>

                  <TextField
                    {...rewriteActions('cover_title', draft.headline, (value) => onField('headline', value))}
                    fieldKey='cover_title'
                    className={!slot('headline') ? 'hidden' : undefined}
                    label={t('Cover title')}
                    value={draft.headline}
                    percent={draft.textStyle.cover_title}
                    baseFontSizePt={headlineFontPt}
                    enabled={isSlideSlotEnabled(slide, 'headline')}
                    onEnabledChange={(enabled) => onToggleSlideSlot(safeIndex, 'headline', enabled)}
                    onChange={(value) => onField('headline', value)}
                    onPercentChange={(percent) => onTextStyle('cover_title', percent)}
                    placeholder={t('Headline shown on the cover')}
                    invalid={isInvalid('text-field-cover_title')}
                  />

                  <TextField
                    {...(lockStaticFields ? {} : rewriteActions('opening', draft.opening, (value) => onField('opening', value)))}
                    readOnly={lockStaticFields}
                    fieldKey='cover_opening'
                    className={!slot('opening') ? 'hidden' : undefined}
                    label={t('Opening text')}
                    value={draft.opening}
                    percent={draft.textStyle.cover_opening}
                    baseFontSizePt={openingFontPt}
                    enabled={isSlideSlotEnabled(slide, 'opening')}
                    onEnabledChange={(enabled) => onToggleSlideSlot(safeIndex, 'opening', enabled)}
                    onChange={(value) => onField('opening', value)}
                    onPercentChange={(percent) => onTextStyle('cover_opening', percent)}
                    placeholder={t('One or two sentences under the headline')}
                    invalid={isInvalid('text-field-cover_opening')}
                  />
                    </>
                  ) : null}
                </>
              ) : (
                <>
                  {!slideTemplateEnabled ? null : isCtaSlide ? (
                    <>
                      <TextField
                        {...rewriteActions('slide_title', slide?.headline ?? '', (value) => slide && onSlideField(slide.id, 'headline', value))}
                        fieldKey='slide_title'
                        label={t('Conclusion title')}
                        className={!slot('headline') ? 'hidden' : undefined}
                        value={slide?.headline ?? ''}
                        percent={draft.textStyle.slide_title}
                        baseFontSizePt={headlineFontPt}
                        enabled={isSlideSlotEnabled(slide, 'headline')}
                        onEnabledChange={(enabled) => onToggleSlideSlot(safeIndex, 'headline', enabled)}
                        onChange={(value) => slide && onSlideField(slide.id, 'headline', value)}
                        onPercentChange={(percent) => onTextStyle('slide_title', percent)}
                        placeholder={t('The conclusion this post leaves behind')}
                        invalid={isInvalid(`text-field-slide_title-${safeIndex + 1}`)}
                        slideIndex={safeIndex + 1}
                      />

                      <TextField
                        {...rewriteActions('explanation', slide?.body ?? '', (value) => slide && onSlideField(slide.id, 'body', value))}
                        fieldKey='cta_text'
                        label={t('Closing text')}
                        className={!slot('opening') ? 'hidden' : undefined}
                        value={slide?.body ?? ''}
                        percent={draft.textStyle.cta_text}
                        baseFontSizePt={openingFontPt}
                        enabled={isSlideSlotEnabled(slide, 'opening')}
                        onEnabledChange={(enabled) => onToggleSlideSlot(safeIndex, 'opening', enabled)}
                        onChange={(value) => slide && onSlideField(slide.id, 'body', value)}
                        onPercentChange={(percent) => onTextStyle('cta_text', percent)}
                        placeholder={t('One or two sentences that close the story')}
                        invalid={isInvalid(`text-field-cta_text-${safeIndex + 1}`)}
                        slideIndex={safeIndex + 1}
                      />
                    </>
                  ) : (
                    <>
                      <TextField
                        {...rewriteActions('slide_title', slide?.headline ?? '', (value) => slide && onSlideField(slide.id, 'headline', value))}
                        fieldKey='slide_title'
                        label={t('Point title')}
                        className={!slot('headline') ? 'hidden' : undefined}
                        value={slide?.headline ?? ''}
                        percent={draft.textStyle.slide_title}
                        baseFontSizePt={headlineFontPt}
                        enabled={isSlideSlotEnabled(slide, 'headline')}
                        onEnabledChange={(enabled) => onToggleSlideSlot(safeIndex, 'headline', enabled)}
                        onChange={(value) => slide && onSlideField(slide.id, 'headline', value)}
                        onPercentChange={(percent) => onTextStyle('slide_title', percent)}
                        placeholder={t('Short headline for this slide')}
                        invalid={isInvalid(`text-field-slide_title-${safeIndex + 1}`)}
                        slideIndex={safeIndex + 1}
                      />

                      <TextField
                        {...rewriteActions('explanation', slide?.body ?? '', (value) => slide && onSlideField(slide.id, 'body', value))}
                        fieldKey='slide_body'
                        label={t('Explanation')}
                        className={!slot('opening') ? 'hidden' : undefined}
                        value={slide?.body ?? ''}
                        percent={draft.textStyle.slide_body}
                        baseFontSizePt={openingFontPt}
                        enabled={isSlideSlotEnabled(slide, 'opening')}
                        onEnabledChange={(enabled) => onToggleSlideSlot(safeIndex, 'opening', enabled)}
                        onChange={(value) => slide && onSlideField(slide.id, 'body', value)}
                        onPercentChange={(percent) => onTextStyle('slide_body', percent)}
                        placeholder={t('A sentence or two that explains this point')}
                        invalid={isInvalid(`text-field-slide_body-${safeIndex + 1}`)}
                        slideIndex={safeIndex + 1}
                      />
                    </>
                  )}
                </>
              )}

              {slideTemplateEnabled && slot('handle') ? (
                <div className='flex items-center justify-between gap-2'>
                  <Label htmlFor={`toggle-show-handle-${safeIndex}`} className='min-w-0 truncate text-sm font-medium'>
                    {t('Handle')}
                    <span className='text-muted-foreground ml-1.5 text-xs font-normal'>
                      {displayAccountHandle(draft.accountName)}
                    </span>
                  </Label>
                  <Switch
                    id={`toggle-show-handle-${safeIndex}`}
                    aria-label={t('Show account handle')}
                    checked={isSlideSlotEnabled(slide, 'handle')}
                    onCheckedChange={(enabled) => onToggleSlideSlot(safeIndex, 'handle', enabled)}
                  />
                </div>
              ) : null}

              {slideTemplateEnabled ? (() => {
                const activeSlideSource = slideNewsSource(draft, safeIndex, newsSource)
                const activeBadge = formatSourceBadge(activeSlideSource)

                return (
                  <label className={cn('flex items-center gap-2 text-xs', !slot('source') && 'hidden')}>
                    <input
                      type='checkbox'
                      checked={isSlideShowSource(draft, safeIndex)}
                      disabled={!activeSlideSource}
                      onChange={(event) => onShowSource(safeIndex, event.target.checked)}
                      className='accent-primary size-4'
                    />
                    {t('Show news source')} {activeBadge ? `"${activeBadge}"` : t('(no source)')}
                  </label>
                )
              })() : null}
            </div>
          </TabsContent>

          <TabsContent value='media'>
            <DetailMediaTab
              onImported={(media) => onReplaceSlideMedia?.(safeIndex, media)}
              slideIndex={safeIndex}
              contentId={contentId}
              versionId={draft.selectedVersionId}
              manualMode={draft.sourceMode === 'manual' && draft.newsId === null && !draft.newsSource}
              headline={isCoverSlide ? draft.headline : (slide?.headline ?? '')}
              body={isCoverSlide ? draft.opening : (slide?.body ?? '')}
              caption={draft.caption}
              aspect={draft.aspect}
              role={draft.format === 'Carousel' ? activeRole : 'single'}
              style={imageStyle}
              onStyleChange={onImageStyleChange}
              onGenerated={(url) => onSlideImageGenerated?.(safeIndex, url)}
            />
          </TabsContent>

          <TabsContent value='caption'>
            <div className='flex h-full min-h-0 flex-col gap-4'>
              <TextField
                fieldKey='slide_body'
                label={t('Caption')}
                value={draft.caption}
                percent={draft.textStyle.slide_body}
                onChange={(value) => onField('caption', value)}
                onPercentChange={(percent) => onTextStyle('slide_body', percent)}
                maxRows={12}
                scrollable
                placeholder={t('Caption posted with the image')}
                showSize={false}
                idPrefix='text-field-caption'
                invalid={isInvalid('text-field-caption')}
                className='min-h-0 flex-1'
                scrollAreaClassName='h-auto min-h-[16rem] flex-1'
              />

              <label className='flex items-center gap-2 text-xs'>
                <input
                  type='checkbox'
                  checked={draft.creditInCaption}
                  disabled={!newsSource}
                  onChange={(event) => onCreditInCaption(event.target.checked)}
                  className='accent-primary size-4'
                />
                Write source in the caption too
              </label>

              <div className='flex flex-col gap-1.5'>
                <Label htmlFor='content-hashtags' className='text-sm font-medium'>
                  Hashtags
                </Label>
                <input
                  id='content-hashtags'
                  value={draft.hashtags}
                  onChange={(event) => onHashtags(event.target.value)}
                  placeholder={t('#news #local')}
                  aria-invalid={isInvalid('content-hashtags') || undefined}
                  className={cn('h-10 w-full min-w-0 rounded-lg border bg-muted px-3 text-sm placeholder:text-muted-foreground focus-visible:outline-none', isInvalid('content-hashtags') ? 'border-destructive ring-destructive/20 ring-2 hover:border-destructive focus-visible:border-destructive focus-visible:ring-destructive/30' : 'border-input hover:border-ring/60 focus-visible:border-ring focus-visible:ring-ring/40 focus-visible:ring-2')}
                />
              </div>

              <p className='text-muted-foreground flex items-center gap-2 text-xs'>
                <ImageSquareIcon aria-hidden='true' className='size-4 shrink-0' />
                Sizes apply to every slide in this content.
              </p>
            </div>
          </TabsContent>

          {isVideo && activeMedia ? (
            <TabsContent value='crop'>
              <div className='flex flex-col gap-5'>
                <VideoCoverPicker
                  media={activeMedia}
                  frames={videoFrames.coverFrames}
                  loading={videoFrames.loading}
                  onPreview={(time) => {
                    if (previewVideo.current) {
                      previewVideo.current.currentTime = time
                    }
                  }}
                  onClear={() =>
                    onMediaChange(activeMedia.id, {
                      coverUrl: undefined,
                      coverFrameTime: undefined,
                      coverSelected: false
                    })
                  }
                  onChange={(coverUrl, coverFrameTime) => {
                    if (coverFrameTime === undefined) {
                      // A custom upload wins over any frame capture that is still running.
                      coverRequest.current += 1
                      onMediaChange(activeMedia.id, { coverUrl, coverFrameTime: undefined, coverSelected: true })

                      return
                    }

                    const request = coverRequest.current + 1
                    coverRequest.current = request
                    // The thumbnail is a cover immediately; the full-resolution capture is an upgrade.
                    onMediaChange(activeMedia.id, { coverUrl, coverFrameTime, coverSelected: true })

                    void captureVideoFrame(activeMedia.url, coverFrameTime, draft.aspect)
                      .then((fullCover) => {
                        if (coverRequest.current === request) {
                          onMediaChange(activeMedia.id, {
                            coverUrl: fullCover,
                            coverFrameTime,
                            coverSelected: true
                          })
                        }
                      })
                      .catch(() => {
                        if (coverRequest.current === request) {
                          toast.info(t('Using the preview frame as the cover.'))
                        }
                      })
                  }}
                />

                <div className='flex flex-col gap-2'>
                  <div className='flex items-baseline justify-between gap-3'>
                    <p className='text-sm font-medium'>{t('Trim')}</p>
                    <span className='text-muted-foreground text-xs tabular-nums'>
                      {formatClipTime(activeMedia.clipStart ?? 0)} – {formatClipTime(activeMedia.clipEnd ?? activeMedia.duration ?? 0)}
                    </span>
                  </div>

                  {activeMedia.duration ? (
                    <VideoTimeline
                      duration={activeMedia.duration}
                      start={activeMedia.clipStart ?? 0}
                      end={activeMedia.clipEnd ?? activeMedia.duration}
                      maxSeconds={videoMaxSeconds(draft.format)}
                      frames={videoFrames.frames}
                      playhead={playhead}
                      onScrubStart={(time) => {
                        const element = previewVideo.current

                        if (element) {
                          element.currentTime = time
                          void element.play()
                        }
                      }}
                      onScrub={(time) => {
                        const element = previewVideo.current

                        if (element && !element.paused) {
                          element.currentTime = time
                        }
                      }}
                      onScrubEnd={(time) => {
                        const element = previewVideo.current

                        if (element) {
                          element.pause()
                          element.currentTime = time
                        }
                      }}
                      onChange={(range) => onMediaChange(activeMedia.id, range)}
                    />
                  ) : (
                    <p className='text-muted-foreground text-xs'>{t('Video is still loading.')}</p>
                  )}
                </div>

                <div className='flex items-center justify-between gap-3'>
                  <Label htmlFor='video-original-audio' className='text-sm font-medium'>
                    Original audio
                  </Label>
                  <Switch
                    id='video-original-audio'
                    checked={activeMedia.keepAudio !== false}
                    onCheckedChange={(keepAudio) => onMediaChange(activeMedia.id, { keepAudio })}
                  />
                </div>
              </div>
            </TabsContent>
          ) : null}
        </div>
      </Tabs>
    </div>
  )
}

export default DetailStep
