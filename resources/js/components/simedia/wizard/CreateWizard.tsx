import { useEffect, useMemo, useRef, useState } from 'react'

import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog'
import DetailStep from '@/components/simedia/wizard/DetailStep'
import MediaStep from '@/components/simedia/wizard/MediaStep'
import PublicationStep from '@/components/simedia/wizard/PublicationStep'
import WizardStepNav from '@/components/simedia/wizard/WizardStepNav'
import WizardTopBar from '@/components/simedia/wizard/WizardTopBar'
import {
  DEFAULT_FRAMING,
  carouselSlideCount,
  formatForMediaCount,
  highestReachableStep,
  normalizeFraming,
  slidesFor,
  stepComplete
} from '@/lib/wizard'
import { DEFAULT_TEXT_STYLE } from '@/lib/text-style'
import { cn } from '@/lib/utils'
import type { InstagramAccount, NarviaTemplate } from '@/types/narvia-types'
import type { MediaFraming, TextStyleKey, WizardAspect, WizardDraft, WizardMedia, WizardStep } from '@/types/wizard'

/** Width of each step. Upload and crop stay narrow; the two data steps need the canvas and facts. */
const STEP_WIDTH: Record<WizardStep, string> = {
  0: 'w-[396px]',
  1: 'w-[736px]',
  2: 'w-[736px]'
}

const emptyDraft = (accountName: string): WizardDraft => ({
  sourceMode: 'manual',
  newsId: null,
  accountName,
  title: '',
  category: '',
  format: 'Single Image',
  aspect: '4/5',
  slideCount: 1,
  media: [],
  slides: slidesFor(1, []),
  templateId: null,
  textStyle: DEFAULT_TEXT_STYLE,
  versions: [],
  selectedVersionId: null,
  headline: '',
  opening: '',
  caption: '',
  hashtags: '',
  imageStyle: null
})

export type CreateWizardProps = {
  accounts: InstagramAccount[]
  templates: NarviaTemplate[]
  news: { id: string; title: string; source: string; imageUrls: string[] }[]
  onClose: () => void
  onSave?: (draft: WizardDraft) => Promise<void> | void
}

/**
 * The Create wizard.
 *
 * One dialog that changes width with the step, rather than three screens: the operator sees the post
 * take shape in place. Media is 396 wide because it holds one image and its controls; Detail and
 * Publication are 736 because the canvas and the facts sit side by side. `Prev` and `Next` are
 * spelled out in the top bar.
 */
export const CreateWizard = ({ accounts, templates, news, onClose, onSave }: CreateWizardProps) => {
  const [step, setStep] = useState<WizardStep>(0)
  const [draft, setDraft] = useState<WizardDraft>(() => emptyDraft(accounts[0]?.handle ?? ''))
  const [mediaStage, setMediaStage] = useState<'upload' | 'crop'>('upload')
  const [activeSlide, setActiveSlide] = useState(0)
  const [saving, setSaving] = useState(false)
  const [dirty, setDirty] = useState(false)
  const [confirmClose, setConfirmClose] = useState(false)
  const objectUrls = useRef<string[]>([])

  useEffect(
    () => () => {
      objectUrls.current.forEach((url) => URL.revokeObjectURL(url))
    },
    []
  )

  const completed = useMemo(
    () => [0, 1, 2].map((index) => stepComplete(index as WizardStep, draft)),
    [draft]
  )
  const reachable = highestReachableStep(draft)
  const total = carouselSlideCount(draft)

  const patch = (changes: Partial<WizardDraft>) => {
    setDirty(true)
    setDraft((current) => ({ ...current, ...changes }))
  }

  const addFiles = (files: File[]) => {
    const added: WizardMedia[] = files.map((file, index) => {
      const url = URL.createObjectURL(file)

      objectUrls.current.push(url)

      return {
        id: `upload-${Date.now()}-${index}`,
        name: file.name,
        size: file.size,
        mime: file.type,
        url,
        source: 'upload',
        framing: DEFAULT_FRAMING
      }
    })

    setDirty(true)
    setDraft((current) => {
      const media = [...current.media, ...added].slice(0, 5)
      const format = formatForMediaCount(media.length)

      return {
        ...current,
        media,
        format,
        slideCount: Math.max(1, media.length),
        slides: slidesFor(media.length, current.slides, carouselSlideCount({ format, slideCount: media.length, media }))
      }
    })
    setMediaStage('crop')
  }

  const addNewsPhotos = () => {
    const item = news[0]

    if (!item) {
      return
    }

    const media: WizardMedia[] = item.imageUrls.slice(0, 5).map((url, index) => ({
      id: `news-${index}-${Date.now()}`,
      name: `news-${index + 1}`,
      size: 0,
      mime: 'image/svg+xml',
      url,
      source: 'news',
      framing: DEFAULT_FRAMING
    }))

    const format = formatForMediaCount(media.length)

    setDirty(true)
    setDraft((current) => ({
      ...current,
      sourceMode: 'news',
      newsId: item.id,
      media,
      format,
      slideCount: media.length,
      slides: slidesFor(media.length, current.slides, carouselSlideCount({ format, slideCount: media.length, media }))
    }))
    setMediaStage('crop')
  }

  const removeMedia = (id: string) => {
    setDirty(true)
    setDraft((current) => {
      const media = current.media.filter((item) => item.id !== id)
      const format = formatForMediaCount(media.length)

      return {
        ...current,
        media,
        format,
        slideCount: Math.max(1, media.length),
        slides: slidesFor(media.length, current.slides, carouselSlideCount({ format, slideCount: media.length, media }))
      }
    })

    if (draft.media.length <= 1) {
      setMediaStage('upload')
    }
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

  const goNext = async () => {
    if (step < 2) {
      setStep((step + 1) as WizardStep)

      return
    }

    if (!onSave) {
      return
    }

    setSaving(true)

    try {
      await onSave(draft)
      setDirty(false)
    } finally {
      setSaving(false)
    }
  }

  const requestClose = () => {
    if (dirty) {
      setConfirmClose(true)

      return
    }

    onClose()
  }

  const nextLabel = step === 2 ? 'Save draft' : 'Next'

  return (
    <>
      <Dialog open onOpenChange={(open) => !open && requestClose()}>
        <DialogContent
          showCloseButton={false}
          className={cn('flex h-[439px] max-h-[calc(100dvh-2rem)] flex-col gap-0 overflow-hidden rounded-xl p-0', STEP_WIDTH[step])}
        >
          <DialogTitle className='sr-only'>Create content</DialogTitle>
          <DialogDescription className='sr-only'>
            Choose a photo, write the copy, then review before saving.
          </DialogDescription>

          <WizardTopBar
            title='Create'
            onBack={step > 0 ? () => setStep((step - 1) as WizardStep) : undefined}
            onNext={completed[step] || step === 0 ? goNext : undefined}
            nextLabel={nextLabel}
            nextDisabled={!completed[step] && step !== 0}
            nextLoading={saving}
            onClose={requestClose}
          />

          <div className='border-border shrink-0 border-b px-3 py-2'>
            <WizardStepNav current={step} completed={completed} reachable={reachable} onSelect={setStep} />
          </div>

          <div className='min-h-0 flex-1 overflow-hidden p-3'>
            {step === 0 && (
              <MediaStep
                draft={draft}
                activeIndex={activeSlide}
                mediaStage={mediaStage}
                onActiveIndexChange={setActiveSlide}
                onFiles={addFiles}
                onRemoveMedia={removeMedia}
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
              />
            )}

            {step === 2 && (
              <PublicationStep
                draft={draft}
                template={templates.find((template) => template.id === draft.templateId) ?? templates[0] ?? null}
                news={news.find((item) => item.id === draft.newsId) ?? null}
                accounts={accounts}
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

          {total > 0 && step > 0 && (
            <span className='sr-only'>{total} slides in this post</span>
          )}
        </DialogContent>
      </Dialog>

      <Dialog open={confirmClose} onOpenChange={setConfirmClose}>
        <DialogContent className='sm:max-w-sm'>
          <DialogTitle>Discard this draft?</DialogTitle>
          <DialogDescription>Your unsaved changes will be lost.</DialogDescription>
          <div className='flex justify-end gap-2'>
            <button type='button' className='h-9 rounded-md px-3 text-sm' onClick={() => setConfirmClose(false)}>
              Keep editing
            </button>
            <button
              type='button'
              className='bg-destructive/10 text-destructive h-9 rounded-md px-3 text-sm'
              onClick={() => {
                setConfirmClose(false)
                onClose()
              }}
            >
              Discard
            </button>
          </div>
        </DialogContent>
      </Dialog>
    </>
  )
}

export default CreateWizard
