import { useEffect, useMemo, useRef, useState } from 'react'

import { ArrowLeftIcon, XIcon } from '@phosphor-icons/react'
import { toast } from 'sonner'

import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog'
import DetailStep from '@/components/simedia/wizard/DetailStep'
import MediaStep from '@/components/simedia/wizard/MediaStep'
import PublicationStep from '@/components/simedia/wizard/PublicationStep'
import WizardTopBar from '@/components/simedia/wizard/WizardTopBar'
import { useLocale } from '@/components/LocaleProvider'
import WizardValidationNotice, { missingForStep, type DetailTabKey, type MissingField } from '@/components/simedia/wizard/WizardValidationNotice'
import {
  DEFAULT_FRAMING,
  WIZARD_STEPS,
  carouselSlideCount,
  defaultAspectForMedia,
  formatForMedia,
  formatForMediaCount,
  locksStaticFields,
  normalizeFraming,
  reorderDraftSlides,
  slidesFor,
  stepComplete
} from '@/lib/wizard'
import { DEFAULT_TEXT_STYLE } from '@/lib/text-style'
import { appendCreditLines, creditLines, removeCreditLines } from '@/lib/photo-credit'
import { cn } from '@/lib/utils'
import { captureVideoCover } from '@/lib/video'
import type { ImportedMedia } from '@/hooks/use-media-scrape'
import type { InstagramAccount, NarviaTemplate } from '@/types/narvia-types'
import type {
  MediaFraming,
  TextStyleKey,
  WizardAspect,
  WizardDraft,
  WizardMedia,
  WizardStep,
  WizardSubmission
} from '@/types/wizard'

/**
 * Width of each step.
 *
 * The two data steps need room for a canvas, a column of copy, and the size slider inside each
 * field — the slider has a label and a percentage beside it, so the column is the part that sets
 * the width. Media stays narrow because it holds one image and its controls.
 */
const STEP_WIDTH: Record<WizardStep, string> = {
  0: 'w-[min(39rem,calc((min(56rem,100dvh-2rem)-3.5rem)*4/5))]!',
  1: 'w-[64rem]!',
  2: 'w-[64rem]!'
}

const emptyDraft = (accountName: string, templateId: string | null): WizardDraft => ({
  sourceMode: 'manual',
  newsId: null,
  newsSource: '',
  newsUrl: '',
  renderedMediaUrls: [],
  renderedFingerprint: '',
  accountName,
  title: '',
  category: '',
  format: 'Single Image',
  // Square is the default; the operator can switch on the crop step, and the template renders
  // at whichever ratio is chosen.
  aspect: '1/1',
  slideCount: 1,
  media: [],
  slides: slidesFor(1, []),
  // The account already chose a design during its setup, so the draft starts from it rather than
  // from null: a null target saved the post with no template at all, which is why nothing
  // downstream could draw the design the copy was written for.
  templateId,
  textStyle: DEFAULT_TEXT_STYLE,
  versions: [],
  selectedVersionId: null,
  headline: '',
  opening: '',
  caption: '',
  hashtags: '',
  photoCredit: '',
  showSource: false,
  creditInCaption: false,
  imageStyle: null,
  schedule: { enabled: false, date: '', time: '' }
})

export type CreateWizardProps = {
  accounts: InstagramAccount[]

  /** The account chosen before the wizard opened; it seeds the draft and is the publish target. */
  account?: InstagramAccount | null

  /** Values a chosen reference seeds the draft with; the wizard's screens are unchanged. */
  initialDraft?: Partial<WizardDraft>

  /** The saved row this draft belongs to; a slide can only be drawn once it exists. */
  contentId?: number | null

  /** Forces the opening step; a generated draft starts on Media so its pictures are seen first. */
  startAt?: WizardStep
  templates: NarviaTemplate[]
  news: { id: number; title: string; source: string; url: string; imageUrl: string | null }[]
  onClose: () => void

  /** Leaves the wizard from the Media step, back to the screen that opened it. */
  onBack?: () => void
  /** `submission.action` is what the last step asked for: a draft, a schedule, or an immediate publish. */
  onSave?: (draft: WizardDraft, submission: WizardSubmission) => Promise<void> | void

  /**
   * Renders the wizard inside a dialog the caller already owns, so the setup and the wizard share
   * one dialog instead of stacking two. The caller supplies the dialog's title and description.
   */
  embedded?: boolean

  /** Every label of the whole flow, setup first; the header names the active step from it. */
  flowLabels?: string[]
  /** How many of those labels belong to the setup; the wizard's own steps start after them. */
  flowOffset?: number
}

/**
 * The Create wizard.
 *
 * One dialog that changes width with the step, rather than three screens: the operator sees the post
 * take shape in place. Media stays narrow because it holds one image and its controls; Detail and
 * Publication are wider because the canvas, the copy column, and each field's slider sit side by side.
 * `Prev` and `Next` are spelled out in the top bar.
 */
export const CreateWizard = ({ accounts, account, initialDraft, contentId = null, startAt, templates, news, onClose, onBack, onSave, embedded = false, flowLabels, flowOffset = 0 }: CreateWizardProps) => {
  const { t } = useLocale()
  // A seeded draft already has its first step done, so it opens on Detail unless told otherwise.
  const [step, setStep] = useState<WizardStep>(startAt ?? (initialDraft?.media?.length ? 1 : 0))
  const [draft, setDraft] = useState<WizardDraft>(() => {
    const base = emptyDraft(account?.handle ?? accounts[0]?.handle ?? '', account?.template_id ?? null)
    const merged = { ...base, ...initialDraft }

    // A generated seed may carry an explicitly undefined field; dropping those keeps the draft's
    // required string defaults instead of letting save-time `.trim()` calls fail.
    return Object.fromEntries(
      Object.entries(merged).filter(([, value]) => value !== undefined)
    ) as WizardDraft
  })
  const [mediaStage, setMediaStage] = useState<'upload' | 'crop'>(initialDraft?.media?.length ? 'crop' : 'upload')
  const [activeSlide, setActiveSlide] = useState(0)
  const [saving, setSaving] = useState(false)
  const [dirty, setDirty] = useState(false)
  /** Which exit the discard dialog confirms: closing the wizard, or going back a stage. */
  const [confirmExit, setConfirmExit] = useState<'close' | 'back' | null>(null)
  const [noticeVisible, setNoticeVisible] = useState(false)
  const [detailTab, setDetailTab] = useState<DetailTabKey>("text")
  const objectUrls = useRef<string[]>([])

  useEffect(
    () => () => {
      objectUrls.current.forEach((url) => URL.revokeObjectURL(url))
    },
    []
  )

  // Derived on every render, so a field stops being flagged the moment it is filled.
  const activeTemplate = templates.find((template) => template.id === draft.templateId) ?? templates[0] ?? null
  const missing: MissingField[] = noticeVisible ? missingForStep(step, draft, activeTemplate) : []

  const completed = useMemo(
    () => [0, 1, 2].map((index) => stepComplete(index as WizardStep, draft, activeTemplate)),
    [draft]
  )
  const total = carouselSlideCount(draft)

  const patch = (changes: Partial<WizardDraft>) => {
    setDirty(true)
    setDraft((current) => ({ ...current, ...changes }))
  }

  const addFiles = (files: File[]) => {
    const remaining = Math.max(0, 5 - draft.media.length)

    if (remaining === 0) {
      toast.error(t('You can add up to 5 slides.'))

      return
    }

    if (files.length > remaining) {
      toast.warning(t('You can add up to 5 slides. Extra files were skipped.'))
    }

    const incoming: WizardMedia[] = files.slice(0, remaining).map((file, index) => {
      const url = URL.createObjectURL(file)
      const video = file.type.startsWith('video/')

      objectUrls.current.push(url)

      return {
        id: `upload-${Date.now()}-${index}`,
        name: file.name,
        size: file.size,
        mime: file.type,
        url,
        source: 'upload',
        framing: DEFAULT_FRAMING,
        ...(video ? { kind: 'video' as const, file } : {})
      }
    })

    if (incoming.length === 0) {
      return
    }

    const onlyVideo = incoming.length === 1 && incoming[0].kind === 'video' && draft.media.length === 0

    setDirty(true)
    setDraft((current) => {
      const media = onlyVideo ? incoming : [...current.media, ...incoming].slice(0, 5)
      const format = formatForMedia(media)

      return {
        ...current,
        media,
        format,
        aspect: defaultAspectForMedia(media, current.aspect),
        slideCount: Math.max(1, media.length),
        slides: slidesFor(media.length, current.slides, carouselSlideCount({ format, slideCount: media.length, media }))
      }
    })
    setMediaStage('crop')

    // Every video needs a cover; a mixed carousel keeps each cover with its own media.
    incoming
      .filter((item) => item.kind === 'video')
      .forEach((item) => {
        void captureVideoCover(item.url, draft.aspect)
          .then((coverUrl) => {
            setDraft((current) => ({
              ...current,
              media: current.media.map((entry) => (entry.id === item.id ? { ...entry, coverUrl } : entry))
            }))
          })
          .catch(() => undefined)
      })
  }

  const addNewsPhotos = () => {
    const item = news[0]

    if (!item?.imageUrl) {
      return
    }

    const media: WizardMedia[] = [
      {
        id: `news-0-${Date.now()}`,
        name: 'news-1',
        size: 0,
        mime: 'image/svg+xml',
        url: item.imageUrl,
        source: 'news',
        framing: DEFAULT_FRAMING
      }
    ]

    const format = formatForMediaCount(media.length)

    setDirty(true)
    setDraft((current) => ({
      ...current,
      sourceMode: 'news',
      newsId: String(item.id),
      newsSource: item.source,
      newsUrl: item.url,
      media,
      format,
      slideCount: media.length,
      slides: slidesFor(media.length, current.slides, carouselSlideCount({ format, slideCount: media.length, media }))
    }))
    setMediaStage('crop')
  }

  const setClip = (id: string, range: { clipStart: number; clipEnd: number }) => {
    setDirty(true)
    setDraft((current) => ({
      ...current,
      media: current.media.map((item) => (item.id === id ? { ...item, ...range } : item))
    }))
  }

  const setDuration = (id: string, duration: number) => {
    setDraft((current) => ({
      ...current,
      media: current.media.map((item) => (item.id === id ? { ...item, duration } : item))
    }))
  }

  const removeMedia = (id: string) => {
    setDirty(true)
    setDraft((current) => {
      const media = current.media.filter((item) => item.id !== id)
      const format = formatForMedia(media)
      const nextAspect = defaultAspectForMedia(media, current.aspect)

      return {
        ...current,
        media,
        format,
        aspect: nextAspect,
        slideCount: Math.max(1, media.length),
        slides: slidesFor(media.length, current.slides, carouselSlideCount({ format, slideCount: media.length, media }))
      }
    })

    if (draft.media.length <= 1) {
      setMediaStage('upload')
    }
  }

  const reorderMedia = (from: number, to: number) => {
    if (from === to) {
      return
    }

    setDirty(true)
    setDraft((current) => reorderDraftSlides(current, from, to))
    setActiveSlide(to)
  }

  const toggleSlideTemplate = (slideIndex: number, enabled: boolean) => {
    setDirty(true)
    setDraft((current) => ({
      ...current,
      slides: current.slides.map((slide, index) => (index === slideIndex ? { ...slide, templateEnabled: enabled } : slide))
    }))
  }

  const replaceMedia = (id: string, file: File) => {
    const url = URL.createObjectURL(file)
    const isVideo = file.type.startsWith('video/')

    objectUrls.current.push(url)
    setDirty(true)
    setDraft((current) => {
      const index = current.media.findIndex((item) => item.id === id)

      if (index < 0) {
        return current
      }

      const media = [...current.media]
      media[index] = {
        id: `upload-${Date.now()}-replace`,
        name: file.name,
        size: file.size,
        mime: file.type,
        url,
        source: 'upload',
        framing: DEFAULT_FRAMING,
        ...(isVideo ? { kind: 'video' as const, file } : {})
      }
      const format = formatForMedia(media)

      return {
        ...current,
        media,
        format,
        aspect: defaultAspectForMedia(media, current.aspect),
        slideCount: Math.max(1, media.length),
        slides: slidesFor(media.length, current.slides, carouselSlideCount({ format, slideCount: media.length, media }))
      }
    })

    if (isVideo) {
      void captureVideoCover(url, draft.aspect)
        .then((coverUrl) => {
          setDraft((current) => ({
            ...current,
            media: current.media.map((item) => (item.mime === file.type && item.url === url ? { ...item, coverUrl } : item))
          }))
        })
        .catch(() => undefined)
    }
  }

  const applyGeneratedSlide = (slideIndex: number, url: string) => {
    const entry: WizardMedia = {
      id: `ai-${Date.now()}-${slideIndex}`,
      name: url.split('/').pop() ?? `slide-${slideIndex + 1}.jpg`,
      size: 0,
      mime: 'image/jpeg',
      url,
      publicUrl: url,
      source: 'ai',
      framing: DEFAULT_FRAMING,
      kind: 'image'
    }

    setDirty(true)
    setDraft((current) => {
      const media = [...current.media]
      media[slideIndex] = entry
      const format = formatForMedia(media)

      return {
        ...current,
        media,
        format,
        aspect: defaultAspectForMedia(media, current.aspect),
        slideCount: Math.max(1, media.length),
        slides: slidesFor(
          Math.max(1, media.length),
          current.slides,
          carouselSlideCount({ format, slideCount: Math.max(1, media.length), media })
        )
      }
    })
  }

  const replaceSlideMediaFromUrl = (slideIndex: number, imported: ImportedMedia) => {
    const id = `url-${Date.now()}-replace`
    const entry: WizardMedia = {
      id,
      name: imported.path.split('/').pop() ?? 'media',
      size: imported.size,
      mime: imported.mime,
      url: imported.url,
      publicUrl: imported.public_url,
      source: 'upload',
      framing: DEFAULT_FRAMING,
      kind: imported.kind
    }
    const nextMedia = [...draft.media]
    nextMedia[slideIndex] = entry
    const nextAspect = defaultAspectForMedia(nextMedia, draft.aspect)

    setDirty(true)
    setDraft((current) => {
      const media = [...current.media]
      media[slideIndex] = entry
      const format = formatForMedia(media)

      const nextSlides = slidesFor(Math.max(1, media.length), current.slides, carouselSlideCount({
        format,
        slideCount: Math.max(1, media.length),
        media
      }))
      const scrapedSource = imported.source_label?.trim() || null
      const slides = scrapedSource
        ? nextSlides.map((slide, idx) => (idx === slideIndex ? { ...slide, source: scrapedSource } : slide))
        : nextSlides

      return {
        ...current,
        newsSource: current.newsSource || (scrapedSource ?? ''),
        newsUrl: current.newsUrl || (imported.source_url ?? ''),
        media,
        format,
        aspect: defaultAspectForMedia(media, current.aspect),
        slideCount: Math.max(1, media.length),
        slides
      }
    })

    if (imported.kind === 'video') {
      void captureVideoCover(imported.url, nextAspect)
        .then((coverUrl) => {
          setDraft((current) => ({
            ...current,
            media: current.media.map((item) => (item.id === id ? { ...item, coverUrl } : item))
          }))
        })
        .catch(() => undefined)
    }

    toast.success(t('Slide media updated.'))
  }

  const setFraming = (index: number, framing: MediaFraming) => {
    setDirty(true)
    setDraft((current) => ({
      ...current,
      media: current.media.map((item, i) => (i === index ? { ...item, framing: normalizeFraming(framing) } : item))
    }))
  }

  const setField = (field: 'title' | 'category' | 'headline' | 'opening' | 'caption', value: string) => {
    setDirty(true)
    setDraft((current) => ({ ...current, [field]: value }))
  }

  const setShowSource = (slideIndex: number, value: boolean) => {
    setDirty(true)
    setDraft((current) => {
      const totalSlides = Math.max(1, current.media.length, current.slides.length)
      const baseSlides = slidesFor(totalSlides, current.slides)
      const slides = baseSlides.map((slide, idx) => ({
        ...slide,
        showSource: idx === slideIndex ? value : (slide.showSource ?? current.showSource)
      }))
      const anyEnabled = slides.some((slide) => slide.showSource === true)
      const source = news.find((item) => String(item.id) === current.newsId)?.source ?? current.newsSource ?? null
      const lines = creditLines({ showSource: true, newsSource: source })
      const caption = current.creditInCaption
        ? anyEnabled
          ? appendCreditLines(current.caption, lines)
          : removeCreditLines(current.caption, lines)
        : current.caption

      return { ...current, showSource: anyEnabled, slides, caption }
    })
  }

  const setCreditInCaption = (value: boolean) => {
    setDirty(true)
    setDraft((current) => {
      const source = news.find((item) => String(item.id) === current.newsId)?.source ?? current.newsSource ?? null
      const lines = creditLines({ showSource: current.showSource, newsSource: source })

      return {
        ...current,
        creditInCaption: value,
        caption: value ? appendCreditLines(current.caption, lines) : removeCreditLines(current.caption, lines)
      }
    })
  }

  const setSlideField = (slideId: string, field: 'headline' | 'body', value: string) => {
    setDirty(true)
    setDraft((current) => ({
      ...current,
      slides: current.slides.map((slide) => (slide.id === slideId ? { ...slide, [field]: value } : slide))
    }))
  }

  const setTextStyle = (key: TextStyleKey, percent: number) => {
    setDirty(true)
    setDraft((current) => ({ ...current, textStyle: { ...current.textStyle, [key]: percent } }))
  }

  /**
   * Take the operator to the field the notice named.
   *
   * A slide change and a tab change are separate commits, so waiting a fixed number of frames is a
   * guess. This waits for the element to exist instead: it retries on animation frames until the id
   * appears, then scrolls and focuses. A deadline stops it retrying forever.
   */
  const focusMissingField = (field: MissingField) => {
    if (field.slideIndex !== undefined) {
      const target = Math.max(0, Math.min(field.slideIndex, carouselSlideCount(draft) - 1))
      setActiveSlide(target)
    }

    setDetailTab(field.tab)

    const deadline = performance.now() + 600

    const attempt = () => {
      const element = document.getElementById(field.fieldId)

      if (element) {
        element.scrollIntoView({ block: 'center', behavior: 'smooth' })
        element.focus({ preventScroll: true })

        return
      }

      if (performance.now() < deadline) {
        requestAnimationFrame(attempt)
      }
    }

    requestAnimationFrame(attempt)
  }

  const scheduleReady = Boolean(draft.schedule.date && draft.schedule.time)

  /** Saves the draft, then reports whether it was kept as a draft, scheduled, or published now. */
  const submit = async (action: WizardSubmission['action']) => {
    if (!onSave) {
      return
    }

    setSaving(true)

    try {
      await onSave(draft, {
        action,
        scheduledAt: action === 'schedule' ? `${draft.schedule.date}T${draft.schedule.time}` : null
      })
      setDirty(false)
    } catch (caught) {
      toast.error(caught instanceof Error ? caught.message : t('The content could not be saved.'))
    } finally {
      setSaving(false)
    }
  }

  const goNext = async () => {
    if (!completed[step]) {
      setNoticeVisible(true)
      const nextMissing = missingForStep(step, draft, activeTemplate)

      if (nextMissing[0]) {
        focusMissingField(nextMissing[0])
      }

      return
    }

    setNoticeVisible(false)

    if (step < 2) {
      setStep((step + 1) as WizardStep)

      return
    }

    // The schedule switch decides what the top bar does: keep a draft, or set the publication time.
    await submit(draft.schedule.enabled ? 'schedule' : 'draft')
  }

  const requestClose = () => {
    if (dirty) {
      setConfirmExit('close')

      return
    }

    onClose()
  }

  /** Media is the first step, so its back arrow leaves the wizard instead of moving a step. */
  const goBack = () => {
    if (step > 0) {
      setStep((step - 1) as WizardStep)

      return
    }

    if (!onBack) {
      return
    }

    if (dirty) {
      setConfirmExit('back')

      return
    }

    onBack()
  }

  const nextLabel = step !== 2 ? t('Next') : draft.schedule.enabled ? t('Schedule') : t('Save draft')

  const content = (
    <div className='flex min-h-0 flex-1 flex-col'>
      {/* Phone header: the active step names itself, the actions sit on the edges, and a thin bar
          shows how far the flow has come. The desktop header keeps the stepper. */}
      <header className='border-border flex h-14 shrink-0 items-center gap-2 border-b px-2 md:hidden'>
        {/* Prev never changes meaning, and Close is its own button: one control that swapped
            between X and an arrow left the later steps with no way to close at all. */}
        <Button
          type='button'
          variant='ghost'
          size='icon'
          className='size-10 shrink-0 rounded-full'
          aria-label={t('Previous step')}
          disabled={step === 0 && !onBack}
          onClick={goBack}
        >
          <ArrowLeftIcon aria-hidden='true' className='size-5' />
        </Button>

        <span className='text-foreground min-w-0 flex-1 truncate text-center text-base leading-5 font-semibold'>
          {(flowLabels ?? WIZARD_STEPS)[step + flowOffset]}
        </span>

        <Button
          type='button'
          variant='ghost'
          size='icon'
          className='text-muted-foreground size-10 shrink-0 rounded-full'
          aria-label={t('Close')}
          onClick={requestClose}
        >
          <XIcon aria-hidden='true' className='size-5' />
        </Button>

        <Button
          type='button'
          variant='ghost'
          size='sm'
          className='text-primary h-10 shrink-0 px-2 text-sm font-semibold'
          disabled={saving || (step === 2 && draft.schedule.enabled && !scheduleReady)}
          onClick={goNext}
        >
          {saving ? t('Saving…') : nextLabel}
        </Button>
      </header>

      <div className='bg-border h-0.5 shrink-0 md:hidden' aria-hidden='true'>
        <div
          className='bg-primary h-full transition-[width] duration-300 ease-out motion-reduce:transition-none'
          style={{
            width: `${(flowLabels ?? WIZARD_STEPS).length > 1 ? ((step + flowOffset + 1) / (flowLabels ?? WIZARD_STEPS).length) * 100 : 0}%`
          }}
        />
      </div>

      <div className='max-md:hidden'>
        <WizardTopBar
          title={t('Create')}
          onBack={step > 0 || onBack ? goBack : undefined}
          onNext={goNext}
          nextLabel={nextLabel}
          nextDisabled={saving || (step === 2 && draft.schedule.enabled && !scheduleReady)}
          nextLoading={saving}
          onClose={requestClose}
        >
          {/* The active step names itself here too, the same way the phone header does. The
              numbered pipeline that used to live here read as seven dots that only ever named one
              of them anyway. */}
          <span className='text-foreground min-w-0 flex-1 truncate text-center text-sm leading-5 font-semibold'>
            {(flowLabels ?? WIZARD_STEPS)[step + flowOffset]}
          </span>
        </WizardTopBar>

        {/* The same thin bar the phone header carries, so both widths show progress the same way. */}
        <div className='bg-border h-0.5 shrink-0' aria-hidden='true'>
          <div
            className='bg-primary h-full transition-[width] duration-300 ease-out motion-reduce:transition-none'
            style={{
              width: `${(flowLabels ?? WIZARD_STEPS).length > 1 ? ((step + flowOffset + 1) / (flowLabels ?? WIZARD_STEPS).length) * 100 : 0}%`
            }}
          />
        </div>
      </div>

      <div
        className={cn(
          'min-h-0 flex-1 overflow-hidden',
          step === 0 && mediaStage === 'crop' && draft.media.length > 0 ? 'p-0' : 'p-2 md:p-3 md:pt-2'
        )}
      >
        {step === 0 && (
          <MediaStep
            draft={draft}
            activeIndex={activeSlide}
            mediaStage={mediaStage}
            onActiveIndexChange={setActiveSlide}
            onFiles={addFiles}
            onRemoveMedia={removeMedia}
            onReorderMedia={reorderMedia}
            onReplaceMedia={replaceMedia}
            onClipChange={setClip}
            onDurationChange={setDuration}
            onFramingChange={setFraming}
            onAspectChange={(aspect: WizardAspect) => patch({ aspect })}
          />
        )}

        {step === 1 && (
          <DetailStep
            draft={draft}
            template={templates.find((template) => template.id === draft.templateId) ?? templates[0] ?? null}
            activeSlide={activeSlide}
            onActiveSlide={setActiveSlide}
            onField={setField}
            onHashtags={(value) => patch({ hashtags: value })}
            onSlideField={setSlideField}
            onTextStyle={setTextStyle}
            onShowSource={setShowSource}
            onCreditInCaption={setCreditInCaption}
            lockStaticFields={locksStaticFields(draft.templateId)}
            newsSource={news.find((item) => String(item.id) === draft.newsId)?.source ?? draft.newsSource ?? null}
            onMediaChange={(id, patch) => setDraft((current) => ({
              ...current,
              media: current.media.map((item) => (item.id === id ? { ...item, ...patch } : item))
            }))}
            onReplaceSlideMedia={replaceSlideMediaFromUrl}
            contentId={contentId}
            imageStyle={draft.imageStyle ?? 'photo'}
            onImageStyleChange={(value) => patch({ imageStyle: value })}
            onSlideImageGenerated={applyGeneratedSlide}
            onToggleSlideTemplate={toggleSlideTemplate}
            onReorderSlide={reorderMedia}
            tab={detailTab}
            onTabChange={setDetailTab}
            invalidFields={missing.map((field) => field.fieldId)}
          />
        )}

        {step === 2 && (
          <PublicationStep
            draft={draft}
            template={templates.find((template) => template.id === draft.templateId) ?? templates[0] ?? null}
            news={news.find((item) => String(item.id) === draft.newsId) ?? null}
            accounts={accounts}
            schedule={draft.schedule}
            onScheduleChange={(schedule) => patch({ schedule })}
            publishDisabled={saving}
            onPublishNow={() => void submit('publish')}
          />
        )}
      </div>

      {step === 0 && draft.media.length === 0 && news.length > 0 && (
        <div className='border-border shrink-0 border-t px-3 py-2'>
          <button type='button' onClick={addNewsPhotos} className='text-primary text-xs underline-offset-2 hover:underline'>
            Start from the latest news photo
          </button>
        </div>
      )}

      {total > 0 && step > 0 && <span className='sr-only'>{total} slides in this post</span>}
    </div>
  )

  return (
    <>
      {/* Only the close button leaves the wizard: a stray click on the page must not discard a
          draft that took the operator several steps to write. Escape still closes it.

          Embedded, the caller owns the `Dialog` root; the wizard still renders its own content
          element because the width changes per step and the title has to live inside the popup. */}
      {embedded ? (
        <DialogContent
          showCloseButton={false}
          className={cn(
            // On a phone the wizard is the whole screen, the way Instagram's own create flow is: no
            // floating card, no page showing behind it, nothing to scroll the page for.
            'flex h-[calc(100dvh-1rem)]! max-h-[calc(100dvh-1rem)] md:h-[min(56rem,calc(100dvh-2rem))]! md:max-h-[calc(100dvh-2rem)] max-w-[calc(100vw-2rem)]! flex-col gap-0 overflow-hidden rounded-xl p-0 max-md:flex! max-md:h-dvh! max-md:max-h-dvh! max-md:w-full! max-md:max-w-none! max-md:flex-col! max-md:rounded-none! max-md:p-0!',
            STEP_WIDTH[step]
          )}
        >
          <DialogTitle className='sr-only'>{t('Create content')}</DialogTitle>
          <DialogDescription className='sr-only'>
            Choose a photo, write the copy, then review before saving.
          </DialogDescription>
          {content}
          <WizardValidationNotice
            missing={missing}
            onDismiss={() => setNoticeVisible(false)}
            onFocusField={focusMissingField}
          />
        </DialogContent>
      ) : (
        <Dialog open disablePointerDismissal onOpenChange={(open) => !open && requestClose()}>
          <DialogContent
            showCloseButton={false}
            className={cn(
              // Height stays compact so the wizard reads as a working dialog, not a page. Width is
              // capped by the viewport so a small screen never forces sideways scrolling.
              'flex h-[calc(100dvh-1rem)]! max-h-[calc(100dvh-1rem)] md:h-[min(56rem,calc(100dvh-2rem))]! md:max-h-[calc(100dvh-2rem)] max-w-[calc(100vw-2rem)]! flex-col gap-0 overflow-hidden rounded-xl p-0 max-md:flex! max-md:h-dvh! max-md:max-h-dvh! max-md:w-full! max-md:max-w-none! max-md:flex-col! max-md:rounded-none! max-md:p-0!',
              STEP_WIDTH[step]
            )}
          >
            <DialogTitle className='sr-only'>{t('Create content')}</DialogTitle>
            <DialogDescription className='sr-only'>
              Choose a photo, write the copy, then review before saving.
            </DialogDescription>
            {content}
            <WizardValidationNotice
              missing={missing}
              onDismiss={() => setNoticeVisible(false)}
              onFocusField={focusMissingField}
            />
          </DialogContent>
        </Dialog>
      )}

      <Dialog open={confirmExit !== null} onOpenChange={(open) => !open && setConfirmExit(null)}>
        <DialogContent className='sm:max-w-sm'>
          <DialogTitle>{t('Discard this draft?')}</DialogTitle>
          <DialogDescription>{t('Your unsaved changes will be lost.')}</DialogDescription>
          <div className='flex justify-end gap-2'>
            <button type='button' className='h-9 rounded-md px-3 text-sm' onClick={() => setConfirmExit(null)}>
              {t('Keep editing')}
            </button>
            <button
              type='button'
              className='bg-destructive/10 text-destructive h-9 rounded-md px-3 text-sm'
              onClick={() => {
                const exit = confirmExit

                setConfirmExit(null)

                if (exit === 'back') {
                  onBack?.()

                  return
                }

                onClose()
              }}
            >
              {t('Discard')}
            </button>
          </div>
        </DialogContent>
      </Dialog>
    </>
  )
}

export default CreateWizard
