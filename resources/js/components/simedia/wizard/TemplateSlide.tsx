import { useCallback, useEffect, useId, useLayoutEffect, useMemo, useRef, useState } from 'react'
import type { CSSProperties, RefObject } from 'react'

import { renderCustomTemplateHtml, type SlotKey, type SlotOffset } from '@/lib/custom-template-render'
import { ClosingPanel, CreditLines, Footer, InstaDeckCard, SIDE_INSET, Tag } from '@/components/simedia/wizard/TemplateSlideLayouts'
import { resolveRoleTemplateConfig } from '@/lib/template-role-config'
import { resolveTemplateFontCss } from '@/lib/template-fonts'
import {
  TEXT_LABEL_TARGETS,
  buildCustomElementCss,
  buildCustomOffsetCss,
  buildSnapCandidates,
  computeResizeUpdate,
  isOrnamentTarget,
  resizeHandlesForTarget,
  resolveSnappedOffset,
  type ActiveSnapGuides,
  type ResizeDragState,
  type SlotDragState
} from '@/lib/template-snap'
import { TemplateSlideEditorOverlay, type TargetBoxRect } from '@/components/simedia/wizard/TemplateSlideEditorOverlay'
import { TemplateLayerCanvas } from '@/components/simedia/wizard/TemplateLayerCanvas'
import { DEFAULT_COVER_CATEGORY, framingStyle } from '@/lib/wizard'
import { creditLines as creditLinesFor, formatSourceBadge } from '@/lib/photo-credit'
import { normalizeTextStyle, textStyleCqw, textStyleScale } from '@/lib/text-style'
import { cn } from '@/lib/utils'
import type { MediaFraming, TextStyle, WizardAspect } from '@/types/wizard'
import type { CustomTemplateConfig, ElementColorStyle, StyleTargetKey, TemplateLayer } from '@/types/template-config'
import type { TemplateBackdrop, TemplateLayout } from '@/types/narvia-types'

const FOOTER_HEIGHT = '12%'
const COPY_MAX_RATIO = 0.68
// Instagram covers the bottom of a Reel with its caption, handle, and controls. Keep the template
// copy above that chrome instead of hiding the headline behind it.
const REELS_BOTTOM_SAFE = '22%'
const FONT_FAMILY = 'var(--font-template), ui-sans-serif, system-ui, sans-serif'
const DEFAULT_CONTENT_BODY = 'Penjelasan singkat agar poin ini mudah diikuti.'
const SLOT_KEYS = ['category', 'headline', 'opening', 'handle', 'source'] as const
const SLOT_CSS = '.simedia-tpl-overlay { background: transparent !important; border: none !important; padding: 0 !important; font-size: 1cqw; line-height: 1; }\n' + SLOT_KEYS.map((key) => `.simedia-tpl-overlay [data-slot="${key}"] { translate: var(--slot-${key}-x, 0cqw) var(--slot-${key}-y, 0cqw) !important; }`).join('\n') + '\n.simedia-tpl-overlay span[data-slot] { display: inline-block; }\n.simedia-tpl-overlay [data-part="card"] { overflow: visible !important; }\n.simedia-tpl-overlay [data-slot-hidden="true"] { display: none !important; }'

export type TemplateRole = 'cover' | 'content' | 'cta' | 'single'

export type TemplateSlideProps = {
  aspect: WizardAspect
  layout?: TemplateLayout
  customConfig?: CustomTemplateConfig | null
  /** When present, slot elements in the custom HTML become draggable. */
  onSlotOffsetChange?: (target: StyleTargetKey, offset: SlotOffset) => void
  /** Batch offset update used when dragging multiple selected elements together. */
  onSlotOffsetsChange?: (updates: Partial<Record<StyleTargetKey, SlotOffset>>) => void
  onElementStyleChange?: (target: StyleTargetKey, patch: Partial<ElementColorStyle>) => void
  selectedTarget?: StyleTargetKey | null
  onSelectTarget?: (target: StyleTargetKey | null) => void
  selectedTargets?: StyleTargetKey[]
  onSelectTargets?: (targets: StyleTargetKey[]) => void
  onAvailableTargetsChange?: (targets: StyleTargetKey[]) => void
  selectedLayerId?: string | null
  selectedLayerIds?: string[]
  onSelectLayer?: (id: string | null) => void
  onSelectLayers?: (ids: string[]) => void
  onUpdateLayer?: (id: string, patch: Partial<TemplateLayer>, coalesce?: boolean) => void
  onUpdateLayers?: (updates: Record<string, Partial<TemplateLayer>>, coalesce?: boolean) => void
  onDeleteLayers?: (ids: string[]) => void
  showSafeGuides?: boolean
  manualCanvas?: boolean
  slideIndex?: number
  slideCount?: number
  showCategory?: boolean
  hiddenSlots?: SlotKey[]
  showSource?: boolean
  newsSource?: string | null
  /**
   * The template's three canvas colours. Optional: a caller without a template falls back to the
   * `--template-*` values in `app.css`, which is what every slide used before templates carried
   * their own palette.
   */
  accent?: string
  tagBackground?: string
  footerBackground?: string
  /**
   * What to draw when there is no photo. Only the template pickers pass one; a draft slide without
   * media keeps the plain canvas, because it is about to receive the operator's own picture.
   */
  backdrop?: TemplateBackdrop
  imageUrl: string | null
  /** Snapshot hosts are offscreen; lazy images never load there, so export uses eager. */
  imageLoading?: 'eager' | 'lazy'
  /** Draw only the template layers, with no photo or canvas background, for a video overlay. */
  transparent?: boolean
  /** When false, only the media frame is drawn; no template text, footer, tag, scrim, or CTA. */
  templateEnabled?: boolean
  /** When present, the photo layer plays this video instead of drawing a picture. */
  videoUrl?: string
  videoPoster?: string | null
  videoKeepAudio?: boolean
  videoClipStart?: number
  videoClipEnd?: number
  videoRef?: RefObject<HTMLVideoElement | null>
  onVideoTimeUpdate?: (time: number) => void
  onVideoPlayingChange?: (playing: boolean) => void
  framing: MediaFraming
  category?: string
  headline: string
  opening?: string
  handle?: string
  footerLabel?: string
  textStyle: TextStyle
  role?: TemplateRole
  isSlide?: boolean
  className?: string
}

const scaleFor = (aspect: WizardAspect) =>
  aspect === '9/16' ? 0.9 : aspect === '1/1' ? 0.85 : 1

const tokens = (aspect: WizardAspect, style: TextStyle) => {
  const scale = scaleFor(aspect)
  const c = (value: number) => `${Number((value * scale).toFixed(3))}cqw`
  const styled = (key: keyof TextStyle) => `${Number(textStyleCqw(key, style, aspect).toFixed(3))}cqw`

  return {
    tagFont: c(2.1),
    tagPadY: c(1.3),
    tagPadX: c(2.8),
    titleFont: styled('cover_title'),
    contentTitleFont: styled('slide_title'),
    coverGap: c(3.6),
    summaryGap: c(1.8),
    bodyFont: styled('cover_opening'),
    contentBodyFont: styled('slide_body'),
    contentGap: c(2.4),
    footerFont: c(1.95),
    footerArrow: c(3.3),
    footerGap: c(1.6),
    footerPadLeft: c(2.3),
    footerPadRight: c(2.9),
    copyBottomGap: c(1.2),
    ctaBody: styled('cta_text'),
    ctaButtonFont: c(2.2),
    ctaButtonPadY: c(1.8),
    ctaButtonPadX: c(2.4),
    ctaButtonGap: c(2.2)
  }
}

/** A deterministic first estimate; DOM measurement is the final source once fonts have loaded. */
const estimateCopyScale = ({
  title,
  body,
  isContent,
  aspect,
  style
}: {
  title: string
  body?: string
  isContent: boolean
  aspect: WizardAspect
  style: TextStyle
}): number => {
  const scale = scaleFor(aspect)
  const titleScale = isContent ? textStyleScale(style, 'slide_title') : textStyleScale(style, 'cover_title')
  const bodyScale = isContent ? textStyleScale(style, 'slide_body') : textStyleScale(style, 'cover_opening')
  const titleFont = isContent ? textStyleCqw('slide_title', style, aspect) : textStyleCqw('cover_title', style, aspect)
  const bodyFont = isContent ? textStyleCqw('slide_body', style, aspect) : textStyleCqw('cover_opening', style, aspect)
  const copyWidth = 86
  const titleCharsPerLine = Math.max(8, Math.floor(copyWidth / (titleFont * 0.68)))
  const bodyCharsPerLine = Math.max(12, Math.floor(copyWidth / (bodyFont * 0.52)))
  const titleLines = Math.max(1, Math.ceil(title.length / titleCharsPerLine))
  const bodyLines = body ? Math.max(1, Math.ceil(body.length / bodyCharsPerLine)) : 0
  const tagHeight = 4.7 * scale
  const gaps = (isContent ? 2.4 : 3.6 + 1.8) * scale + 1.2 * scale
  const estimatedHeight = titleLines * titleFont * 1.09 + bodyLines * bodyFont * 1.42 + gaps + (isContent ? 0 : tagHeight)
  const maxHeight = (aspect === '9/16' ? 177 : aspect === '1/1' ? 100 : 125) * COPY_MAX_RATIO
  const fitFloor = Math.max(0.78, 0.78 / titleScale, body ? 0.78 / bodyScale : 0)

  return Math.max(fitFloor, Math.min(1, maxHeight / Math.max(estimatedHeight * 1.06, 1)))
}

const PHOTO_SCRIM =
  'linear-gradient(to top, rgba(0,0,0,0.96) 0%, rgba(0,0,0,0.85) 28%, rgba(0,0,0,0.55) 48%, rgba(0,0,0,0.18) 68%, rgba(0,0,0,0) 82%)'

const Photo = ({
  url,
  framing,
  aspect,
  backdrop,
  loading = 'lazy',
  scrim = true
}: {
  url: string | null
  framing: MediaFraming
  aspect: WizardAspect
  backdrop?: TemplateBackdrop
  loading?: 'eager' | 'lazy'
  scrim?: boolean
}) => {
  const frameAspect = aspect === '9/16' ? 9 / 16 : aspect === '1/1' ? 1 : 4 / 5
  // Until the image decodes the frame's own ratio stands in; the first paint then matches what
  // `cover` shows anyway, and the loaded ratio takes over without a jump.
  const [naturalAspect, setNaturalAspect] = useState<number | null>(null)
  const [failed, setFailed] = useState(false)

  if (!url || failed) {
    // A preview without a photo draws the template's own substitute and names it. The label is not
    // hidden from screen readers: it is the statement that this is not a real photograph.
    if (backdrop) {
      return (
        <>
          <div aria-hidden='true' className='absolute inset-0' style={{ background: backdrop.gradient }} />
          <div
            aria-hidden='true'
            className='absolute inset-0'
            style={{
              background:
                'linear-gradient(to top, rgba(0,0,0,0.92) 0%, rgba(0,0,0,0.6) 32%, rgba(0,0,0,0.12) 62%, rgba(0,0,0,0) 82%)'
            }}
          />
          <p
            className='absolute right-[4%] bottom-[2.5%] z-20 uppercase'
            // The label states that this is not a photograph, so it has to be readable at the size
            // the preview actually renders: ~1.5cqw is 8.8px at a 580px frame, and 78% white keeps
            // it above 4.5:1 on the darkest gradient stop.
            style={{ fontSize: '1.5cqw', letterSpacing: '0.12em', color: 'rgb(255 255 255 / 78%)' }}
          >
            {backdrop.label}
          </p>
        </>
      )
    }

    return <div aria-hidden='true' className='absolute inset-0' style={{ backgroundColor: 'var(--template-canvas)' }} />
  }

  const photo = framingStyle(framing, frameAspect, naturalAspect ?? frameAspect)

  return (
    <>
      {scrim && (
        <img src={url} alt='' aria-hidden='true' className='absolute inset-0 size-full scale-110 object-cover opacity-35 blur-2xl'
          loading={loading}
          decoding='async' />
      )}
      <div className='absolute inset-0' style={{ transform: photo.wrapper }}>
        <img
          src={url}
          alt=''
          onLoad={(event) => {
            const image = event.currentTarget

            setNaturalAspect(image.naturalWidth / image.naturalHeight)
          }}
          onError={() => setFailed(true)}
          loading={loading}
          decoding='async'
          className={cn('absolute top-1/2 left-1/2', photo.imageClass)}
          style={{ transform: `translate(-50%, -50%) ${photo.image}` }}
        />
      </div>
      {scrim && (
        <div
          aria-hidden='true'
          className='absolute -inset-px'
          style={{ background: PHOTO_SCRIM }}
        />
      )}
    </>
  )
}

const VideoLayer = ({
  url,
  poster,
  framing,
  aspect,
  muted,
  clipStart,
  clipEnd,
  videoRef,
  onTimeUpdate,
  onPlayingChange
}: {
  url: string
  poster: string | null
  framing: MediaFraming
  aspect: WizardAspect
  muted: boolean
  clipStart?: number
  clipEnd?: number
  videoRef?: RefObject<HTMLVideoElement | null>
  onTimeUpdate?: (time: number) => void
  onPlayingChange?: (playing: boolean) => void
}) => {
  const [naturalAspect, setNaturalAspect] = useState<number | null>(null)
  const [playing, setPlaying] = useState(false)
  const frameAspect = aspect === '9/16' ? 9 / 16 : aspect === '1/1' ? 1 : 4 / 5
  const media = framingStyle(framing, frameAspect, naturalAspect ?? frameAspect)

  return (
    <>
      <div className='absolute z-0 inset-[1px] overflow-hidden' style={{ transform: media.wrapper }}>
        <video
          ref={videoRef}
          src={url}
          muted={muted}
          playsInline
          preload='metadata'
          className={cn('absolute top-1/2 left-1/2 border-0 object-cover outline-none', media.imageClass)}
          style={{ transform: `translate(-50%, -50%) ${media.image}`, clipPath: 'inset(1px)' }}
          onLoadedMetadata={(event) => {
            const element = event.currentTarget
            setNaturalAspect(element.videoWidth / element.videoHeight)
          }}
          onTimeUpdate={(event) => {
            onTimeUpdate?.(event.currentTarget.currentTime)

            if (clipEnd !== undefined && event.currentTarget.currentTime >= clipEnd) {
              event.currentTarget.pause()
            }
          }}
          onPlay={(event) => {
            // Keep the chosen poster visible until the operator presses play; seeking on metadata
            // replaces the poster with the first frame before playback starts.
            if (clipStart !== undefined && event.currentTarget.currentTime < clipStart) {
              event.currentTarget.currentTime = clipStart
            }

            setPlaying(true)
            onPlayingChange?.(true)
          }}
          onPause={() => {
            setPlaying(false)
            onPlayingChange?.(false)
          }}
          onEnded={() => {
            setPlaying(false)
            onPlayingChange?.(false)
          }}
        />
      </div>
      {poster && !playing ? (
        <img
          src={poster}
          alt=''
          aria-hidden='true'
          loading='lazy'
          decoding='async'
          className='pointer-events-none absolute inset-[2px] z-0 size-[calc(100%-4px)] object-cover'
        />
      ) : null}
      <div
        aria-hidden='true'
        className='pointer-events-none absolute -inset-[2px] z-[1]'
        style={{
          background:
            'linear-gradient(to top, rgba(0,0,0,0.96) 0%, rgba(0,0,0,0.85) 28%, rgba(0,0,0,0.55) 48%, rgba(0,0,0,0.18) 68%, rgba(0,0,0,0) 82%)'
        }}
      />
    </>
  )
}

/** One canvas, rendered from data. Geometry follows the 1080px design canvas via `cqw`. */
export const TemplateSlide = ({
  aspect,
  layout = 'narvia-default',
  customConfig = null,
  onSlotOffsetChange,
  onSlotOffsetsChange,
  onElementStyleChange,
  selectedTarget = null,
  onSelectTarget,
  selectedTargets,
  onSelectTargets,
  onAvailableTargetsChange,
  selectedLayerId = null,
  selectedLayerIds,
  onSelectLayer,
  onSelectLayers,
  onUpdateLayer,
  onUpdateLayers,
  onDeleteLayers,
  showSafeGuides = false,
  manualCanvas = false,
  showCategory = true,
  hiddenSlots = [],
  showSource = false,
  newsSource,
  accent,
  tagBackground,
  footerBackground,
  backdrop,
  imageUrl,
  imageLoading = 'lazy',
  transparent = false,
  videoUrl,
  videoPoster,
  videoKeepAudio = true,
  videoClipStart,
  videoClipEnd,
  videoRef,
  onVideoTimeUpdate,
  onVideoPlayingChange,
  framing,
  templateEnabled = true,
  category = DEFAULT_COVER_CATEGORY,
  headline,
  opening,
  handle = '@account',
  footerLabel = 'Baca selengkapnya',
  textStyle,
  role,
  isSlide = false,
  className
}: TemplateSlideProps) => {
  const resolvedRole: TemplateRole = role ?? (isSlide ? 'content' : 'single')
  const isContent = resolvedRole === 'content'
  const isCta = resolvedRole === 'cta'
  const showTemplate = templateEnabled !== false
  const custom = showTemplate && layout === 'custom-overlay' && customConfig !== null
  const creditLines = creditLinesFor({ showSource, newsSource })
  const style = normalizeTextStyle(textStyle)
  const activeConfig = customConfig ? resolveRoleTemplateConfig(customConfig, resolvedRole) : null
  const scopeId = useId().replace(/[^a-zA-Z0-9_-]/g, '')
  const scopeSelector = `.simedia-tpl-overlay[data-tpl-scope="${scopeId}"]`
  const t = tokens(aspect, style)
  const title = isCta ? (headline ?? '') : headline || (isContent ? 'JUDUL POIN' : 'JUDUL UTAMA')
  const body = isContent ? (opening?.trim() ? opening : DEFAULT_CONTENT_BODY) : opening
  const titleScale = isContent ? textStyleScale(style, 'slide_title') : textStyleScale(style, 'cover_title')
  const bodyScale = isContent ? textStyleScale(style, 'slide_body') : textStyleScale(style, 'cover_opening')
  const fitFloor = Math.max(0.78, 0.78 / titleScale, body ? 0.78 / bodyScale : 0)
  const estimatedScale = estimateCopyScale({ title, body, isContent, aspect, style })
  const [measuredScale, setMeasuredScale] = useState<number | null>(null)
  const copyRef = useRef<HTMLDivElement>(null)
  const shellRef = useRef<HTMLDivElement>(null)
  const overlayRef = useRef<HTMLDivElement>(null)
  const editorRef = useRef<HTMLDivElement>(null)
  const slotDrag = useRef<SlotDragState | null>(null)
  const groupDragOrigins = useRef<Partial<Record<StyleTargetKey, SlotOffset>> | null>(null)
  const [activeGuides, setActiveGuides] = useState<ActiveSnapGuides>({
    vertical: null,
    horizontal: null
  })
  const resizeDrag = useRef<ResizeDragState | null>(null)
  const [targetRect, setTargetRect] = useState<TargetBoxRect | null>(null)
  const fitScale = measuredScale ?? estimatedScale
  const copyFitKey = `${aspect}|${title}|${body ?? ''}|${titleScale}|${bodyScale}`

  useEffect(() => {
    const element = copyRef.current
    const shell = shellRef.current

    if (!element || !shell || isCta) {
      return
    }

    let cancelled = false

    const measure = () => {
      if (cancelled) {
        return
      }

      element.style.setProperty('--copy-fit', '1')

      const naturalHeight = element.scrollHeight
      const maxHeight = shell.clientHeight * COPY_MAX_RATIO

      if (naturalHeight <= maxHeight) {
        setMeasuredScale(1)

        return
      }

      const nextScale = Math.max(fitFloor, Math.min(1, maxHeight / Math.max(naturalHeight, 1)))

      element.style.setProperty('--copy-fit', String(nextScale))
      setMeasuredScale((previous) => (previous !== null && Math.abs(previous - nextScale) < 0.005 ? previous : nextScale))
    }

    const frame = requestAnimationFrame(measure)

    document.fonts?.ready.then(measure).catch(() => undefined)

    return () => {
      cancelled = true
      cancelAnimationFrame(frame)
    }
  }, [copyFitKey, fitFloor, isCta])

  const resolvedTemplateFont = resolveTemplateFontCss(customConfig?.fontFamily)
  const shellStyle: CSSProperties = {
    // Height drives the frame: the column supplies 100%, the ratio derives the width, and the photo
    // is cropped inside it. A width-driven frame collapsed to zero inside a flex row, because the
    // canvas has no intrinsic content to give it a width.
    aspectRatio: aspect,
    containerType: 'inline-size',
    fontFamily: resolvedTemplateFont ?? FONT_FAMILY,
    // Height follows the ratio when the caller gives the canvas a width (`className="w-full!"`).
    // Inside the wizard the caller supplies the height instead and the ratio derives the width.
    height: '100%',
    width: 'auto',
    // The template's palette, written on the canvas itself so the tag, footer and CTA read from
    // the same three variables. Without a template the `app.css` values apply.
    ...(resolvedTemplateFont ? { '--font-template': resolvedTemplateFont } : {}),
    ...(accent ? { '--template-accent': accent } : {}),
    ...(tagBackground ? { '--template-tag-bg': tagBackground } : {}),
    ...(footerBackground ? { '--template-footer-bg': footerBackground } : {})
  } as CSSProperties

  const hideHeadline = hiddenSlots.includes('headline')
  const hideOpening = hiddenSlots.includes('opening')
  const hideHandle = hiddenSlots.includes('handle')

  const customHtml = useMemo(() => {
    if (activeConfig === null || activeConfig.html === '') {
      return ''
    }

    return renderCustomTemplateHtml(activeConfig.html, {
      category: activeConfig.slots.category === false || !showCategory ? '' : category,
      headline: activeConfig.slots.headline === false || hideHeadline ? '' : title,
      opening: activeConfig.slots.opening === false || hideOpening ? '' : (body ?? ''),
      handle: activeConfig.slots.handle === false || hideHandle ? '' : handle,
      source: activeConfig.slots.source === false || !showSource ? '' : formatSourceBadge(newsSource)
    }, [
      ...(activeConfig.slots.headline === false || hideHeadline ? ['headline' as const] : []),
      ...(activeConfig.slots.opening === false || hideOpening ? ['opening' as const] : [])
    ])
  }, [activeConfig?.html, activeConfig?.slots.category, activeConfig?.slots.headline, activeConfig?.slots.opening, activeConfig?.slots.handle, activeConfig?.slots.source, category, showCategory, hideHeadline, hideOpening, hideHandle, title, body, handle, showSource, newsSource])

  const activeSelection = useMemo<StyleTargetKey[]>(
    () => (selectedTargets !== undefined ? selectedTargets : selectedTarget !== null ? [selectedTarget] : []),
    [selectedTargets, selectedTarget]
  )

  const resolveRootTargets = useCallback((targets: StyleTargetKey[]): StyleTargetKey[] => {
    const targetSet = new Set(targets)

    return targets.filter((candidate) => {
      const node = overlayRef.current?.querySelector<HTMLElement>(`[data-slot="${candidate}"], [data-part="${candidate}"]`)
      let parent = node?.parentElement?.closest<HTMLElement>('[data-slot], [data-part]') ?? null
      while (parent !== null) {
        const parentKey = (parent.dataset.slot ?? parent.dataset.part) as StyleTargetKey | undefined
        if (parentKey !== undefined && targetSet.has(parentKey)) {
          return false
        }
        parent = parent.parentElement?.closest<HTMLElement>('[data-slot], [data-part]') ?? null
      }

      return true
    })
  }, [])

  useEffect(() => {
    if (activeSelection.length === 0) return
    if (onSlotOffsetChange === undefined && onSlotOffsetsChange === undefined) return

    const onKeyDown = (event: KeyboardEvent) => {
      const target = event.target as HTMLElement | null
      if (
        target !== null &&
        (target.tagName === 'INPUT' || target.tagName === 'TEXTAREA' || target.tagName === 'SELECT' || target.isContentEditable)
      ) {
        return
      }
      if (event.ctrlKey || event.metaKey) return

      if (event.key === 'Escape') {
        event.preventDefault()
        event.stopPropagation()
        onSelectTargets?.([])
        onSelectTarget?.(null)

        return
      }

      const step = event.shiftKey ? 2 : event.altKey ? 0.1 : 0.5
      let dx = 0
      let dy = 0

      if (event.key === 'ArrowLeft') dx = -step
      else if (event.key === 'ArrowRight') dx = step
      else if (event.key === 'ArrowUp') dy = -step
      else if (event.key === 'ArrowDown') dy = step
      else return

      event.preventDefault()

      const roots = resolveRootTargets(activeSelection)
      if (roots.length === 0) return

      const nudge = (item: StyleTargetKey): SlotOffset => {
        const base = activeConfig?.slotOffsets?.[item] ?? { x: 0, y: 0 }

        return {
          x: Math.round(Math.max(-150, Math.min(150, base.x + dx)) * 10) / 10,
          y: Math.round(Math.max(-200, Math.min(200, base.y + dy)) * 10) / 10
        }
      }

      if (roots.length > 1 && onSlotOffsetsChange !== undefined) {
        const updates: Partial<Record<StyleTargetKey, SlotOffset>> = {}
        for (const item of roots) {
          updates[item] = nudge(item)
        }
        onSlotOffsetsChange(updates)
      } else {
        const item = roots[0]
        const next = nudge(item)
        if (onSlotOffsetChange !== undefined) {
          onSlotOffsetChange(item, next)
        } else {
          onSlotOffsetsChange?.({ [item]: next })
        }
      }
    }

    window.addEventListener('keydown', onKeyDown, true)

    return () => window.removeEventListener('keydown', onKeyDown, true)
  }, [activeSelection, activeConfig?.slotOffsets, onSlotOffsetChange, onSlotOffsetsChange, onSelectTarget, onSelectTargets, resolveRootTargets])

  const elementCss = buildCustomElementCss(activeConfig?.slotStyles)
  const offsetCss = buildCustomOffsetCss(activeConfig?.slotOffsets)
  const multiSelectCss = useMemo(() => {
    if (activeSelection.length <= 1) {
      return ''
    }

    return activeSelection
      .map((key) => `.simedia-tpl-overlay [data-slot="${key}"], .simedia-tpl-overlay [data-part="${key}"] { outline: 1.5px dashed #3b82f6 !important; outline-offset: 2px !important; }`)
      .join('\n')
  }, [activeSelection])
  const scopedCustomCss = useMemo(() => {
    const baseCss = (activeConfig?.css ?? '').replace(/\[data-role="cta"\]\s*\.tpl-source\s*\{\s*display\s*:\s*none\s*;?\s*\}/gi, '')
    const raw = `${baseCss}\n${SLOT_CSS}\n${offsetCss}\n${elementCss}\n${multiSelectCss}`

    return raw.replaceAll('.simedia-tpl-overlay', scopeSelector)
  }, [activeConfig?.css, offsetCss, elementCss, multiSelectCss, scopeSelector])

  useEffect(() => {
    if (onAvailableTargetsChange === undefined) {
      return
    }

    const overlay = overlayRef.current
    if (overlay === null) {
      onAvailableTargetsChange([])

      return
    }

    const found: StyleTargetKey[] = []
    for (const el of overlay.querySelectorAll<HTMLElement>('[data-slot], [data-part]')) {
      if (el.dataset.slotHidden === 'true') {
        continue
      }

      const key = (el.dataset.slot ?? el.dataset.part) as StyleTargetKey | undefined
      if (key !== undefined && !found.includes(key)) {
        found.push(key)
      }
    }

    onAvailableTargetsChange(found)
  }, [customHtml, onAvailableTargetsChange])

  useLayoutEffect(() => {
    if (onElementStyleChange === undefined || selectedTarget === null || overlayRef.current === null || editorRef.current === null) {
      setTargetRect(null)
      return
    }

    const overlay = overlayRef.current
    const editor = editorRef.current
    let cancelled = false

    const measure = () => {
      if (cancelled) return
      const element = overlay.querySelector<HTMLElement>(`[data-slot="${selectedTarget}"], [data-part="${selectedTarget}"]`)
      if (element === null) {
        setTargetRect(null)
        return
      }
      const elementRect = element.getBoundingClientRect()
      const editorRect = editor.getBoundingClientRect()
      const next = {
        left: elementRect.left - editorRect.left,
        top: elementRect.top - editorRect.top,
        width: elementRect.width,
        height: elementRect.height
      }
      setTargetRect((prev) =>
        prev !== null && prev.left === next.left && prev.top === next.top && prev.width === next.width && prev.height === next.height
          ? prev
          : next
      )
    }

    measure()
    const observer = new ResizeObserver(measure)
    observer.observe(editor)
    const element = overlay.querySelector<HTMLElement>(`[data-slot="${selectedTarget}"], [data-part="${selectedTarget}"]`)
    if (element !== null) observer.observe(element)
    window.addEventListener('resize', measure)

    return () => {
      cancelled = true
      observer.disconnect()
      window.removeEventListener('resize', measure)
    }
  }, [selectedTarget, aspect, activeConfig?.slotOffsets, activeConfig?.slotStyles, customHtml, onElementStyleChange !== undefined])

  const startResize = (handle: string, event: React.PointerEvent<HTMLDivElement>) => {
    if (selectedTarget === null || onElementStyleChange === undefined || targetRect === null || editorRef.current === null) return
    event.stopPropagation()
    event.preventDefault()
    const editorWidth = Math.max(1, editorRef.current.getBoundingClientRect().width)
    const style = activeConfig?.slotStyles?.[selectedTarget] ?? {}
    const offset = activeConfig?.slotOffsets?.[selectedTarget] ?? { x: 0, y: 0 }
    const mode: 'ornament' | 'text' | 'box' = isOrnamentTarget(selectedTarget)
      ? 'ornament'
      : TEXT_LABEL_TARGETS.has(selectedTarget)
        ? 'text'
        : 'box'
    const el = overlayRef.current?.querySelector<HTMLElement>(`[data-slot="${selectedTarget}"], [data-part="${selectedTarget}"]`) ?? null
    const computedPx = el !== null ? Number.parseFloat(window.getComputedStyle(el).fontSize) : Number.NaN
    const measuredFontSize = Number.isFinite(computedPx) && computedPx > 0 ? (computedPx / editorWidth) * 810 : 32
    const originFontSize = typeof style.fontSize === 'number'
      ? style.fontSize
      : Math.max(8, Math.min(120, Math.round(measuredFontSize)))

    let minContentHeight = 4
    if (mode === 'box' && el !== null) {
      const prevMinH = el.style.getPropertyValue('min-height')
      const prevMinHPrio = el.style.getPropertyPriority('min-height')
      const prevH = el.style.getPropertyValue('height')
      const prevHPrio = el.style.getPropertyPriority('height')
      el.style.setProperty('min-height', '0px', 'important')
      el.style.setProperty('height', 'auto', 'important')
      const naturalPx = el.getBoundingClientRect().height
      if (prevMinH) el.style.setProperty('min-height', prevMinH, prevMinHPrio)
      else el.style.removeProperty('min-height')
      if (prevH) el.style.setProperty('height', prevH, prevHPrio)
      else el.style.removeProperty('height')
      minContentHeight = Math.max(4, Math.round(((naturalPx / editorWidth) * 100) * 10) / 10)
    }

    const measuredH = (targetRect.height / editorWidth) * 100
    resizeDrag.current = {
      target: selectedTarget,
      handle,
      mode,
      startX: event.clientX,
      startY: event.clientY,
      originW: typeof style.width === 'number' ? style.width : (targetRect.width / editorWidth) * 100,
      originH: mode === 'box' ? Math.max(typeof style.height === 'number' ? style.height : 0, measuredH) : measuredH,
      originX: offset.x,
      originY: offset.y,
      editorWidth,
      originScale: typeof style.scale === 'number' ? style.scale : 1,
      originFontSize,
      minContentHeight
    }
    event.currentTarget.setPointerCapture(event.pointerId)
  }

  const moveResize = (event: React.PointerEvent<HTMLDivElement>) => {
    const drag = resizeDrag.current
    if (drag === null || onElementStyleChange === undefined) return
    event.stopPropagation()
    event.preventDefault()

    const { stylePatch, offsetPatch } = computeResizeUpdate(drag, event.clientX, event.clientY)
    onElementStyleChange(drag.target, stylePatch)
    if (offsetPatch !== null) onSlotOffsetChange?.(drag.target, offsetPatch)
  }

  const finishResize = (event: React.PointerEvent<HTMLDivElement>) => {
    resizeDrag.current = null
    if (event.currentTarget.hasPointerCapture(event.pointerId)) event.currentTarget.releasePointerCapture(event.pointerId)
  }

  const resizeHandles = resizeHandlesForTarget(selectedTarget)

  return (
    <div
      ref={shellRef}


      data-template-slide
      data-slide-role={resolvedRole}
      className={cn('relative isolate max-w-full shrink-0 overflow-hidden border-0 text-white ring-0', transparent ? 'bg-transparent' : 'bg-neutral-950', className)}
      style={shellStyle}
      role='img'
      aria-label={`Canvas ${aspect}. ${isCta ? 'CTA' : isContent ? 'Slide' : 'Cover'}: ${title || 'no title yet'}`}
    >
      {transparent ? null : videoUrl ? (
        <VideoLayer
          url={videoUrl}
          poster={videoPoster ?? null}
          framing={framing}
          aspect={aspect}
          muted={!videoKeepAudio}
          clipStart={videoClipStart}
          clipEnd={videoClipEnd}
          videoRef={videoRef}
          onTimeUpdate={onVideoTimeUpdate}
          onPlayingChange={onVideoPlayingChange}
        />
      ) : (
        <Photo url={imageUrl} framing={framing} aspect={aspect} backdrop={backdrop} loading={imageLoading} scrim={showTemplate && !custom} />
      )}

      {transparent && showTemplate && (
        <div aria-hidden='true' className='absolute -inset-px' style={{ background: PHOTO_SCRIM }} />
      )}

      {custom ? (
        <>
          {activeConfig?.html ? (
            <>
              <style>{scopedCustomCss}</style>
              <div
                ref={overlayRef}
                data-tpl-scope={scopeId}
                className={cn(
                  'simedia-tpl-overlay absolute inset-0 z-10',
                  onSlotOffsetChange !== undefined && '[&_[data-slot]]:pointer-events-auto [&_[data-part]]:pointer-events-auto [&_[data-slot]]:cursor-grab [&_[data-part]]:cursor-grab [&_[data-slot]]:touch-none [&_[data-part]]:touch-none [&_[data-slot]]:select-none [&_[data-part]]:select-none [&_[data-slot]:hover]:outline [&_[data-part]:hover]:outline [&_[data-slot]:hover]:outline-2 [&_[data-part]:hover]:outline-2 [&_[data-slot]:hover]:outline-dashed [&_[data-part]:hover]:outline-dashed [&_[data-slot]:hover]:outline-blue-500/80 [&_[data-part]:hover]:outline-blue-500/80'
                )}
                style={{
                  '--simedia-headline-scale': textStyleScale(style, isContent ? 'slide_title' : 'cover_title'),
                  '--simedia-body-scale': textStyleScale(style, isContent ? 'slide_body' : 'cover_opening'),
                } as CSSProperties}
                onPointerDown={(event) => {
                  if (document.activeElement instanceof HTMLElement) {
                    document.activeElement.blur()
                  }

                  onSelectLayer?.(null)
                  onSelectLayers?.([])

                  const element = (event.target as HTMLElement).closest('[data-slot], [data-part]') as HTMLElement | null
                  const key = (element?.dataset.slot ?? element?.dataset.part) as StyleTargetKey | undefined

                  if (key === undefined || element === null) {
                    onSelectTarget?.(null)
                    onSelectTargets?.([])

                    return
                  }

                  let nextTargets: StyleTargetKey[]
                  if (event.shiftKey) {
                    nextTargets = activeSelection.includes(key)
                      ? activeSelection.filter((item) => item !== key)
                      : [...activeSelection, key]
                    onSelectTargets?.(nextTargets)
                    onSelectTarget?.(nextTargets[nextTargets.length - 1] ?? null)
                    if (!nextTargets.includes(key)) {
                      return
                    }
                  } else if (activeSelection.includes(key) && activeSelection.length > 1) {
                    nextTargets = activeSelection
                  } else {
                    nextTargets = [key]
                    onSelectTargets?.(nextTargets)
                    onSelectTarget?.(key)
                  }

                  if (onSlotOffsetChange === undefined && onSlotOffsetsChange === undefined) return
                  const canvasRect = event.currentTarget.getBoundingClientRect()
                  const canvasWidth = Math.max(1, canvasRect.width)
                  const elRect = element.getBoundingClientRect()
                  const origin = activeConfig?.slotOffsets?.[key] ?? { x: 0, y: 0 }
                  const parentCard = element.parentElement?.closest<HTMLElement>('[data-part="card"]') ?? null
                  const { snapX, snapY } = buildSnapCandidates(
                    canvasRect,
                    elRect,
                    parentCard !== null ? parentCard.getBoundingClientRect() : null,
                    origin
                  )

                  // Avoid double-translating descendants when their parent container is also selected.
                  const rootTargets = resolveRootTargets(nextTargets)

                  const origins: Partial<Record<StyleTargetKey, SlotOffset>> = {}
                  for (const item of rootTargets) {
                    origins[item] = activeConfig?.slotOffsets?.[item] ?? { x: 0, y: 0 }
                  }
                  groupDragOrigins.current = origins

                  slotDrag.current = {
                    target: key,
                    startX: event.clientX,
                    startY: event.clientY,
                    originX: origin.x,
                    originY: origin.y,
                    width: canvasWidth,
                    snapX,
                    snapY
                  }
                  event.currentTarget.setPointerCapture(event.pointerId)
                  event.preventDefault()
                }}
                onPointerMove={(event) => {
                  const drag = slotDrag.current
                  if (drag === null) return
                  const { x, y, vertical, horizontal } = resolveSnappedOffset(drag, event.clientX, event.clientY, event.altKey)

                  setActiveGuides((prev) => (prev.vertical === vertical && prev.horizontal === horizontal ? prev : { vertical, horizontal }))

                  const origins = groupDragOrigins.current
                  const originKeys = origins ? (Object.keys(origins) as StyleTargetKey[]) : []

                  if (originKeys.length > 0 && (originKeys.length > 1 || !originKeys.includes(drag.target))) {
                    const dx = x - drag.originX
                    const dy = y - drag.originY
                    const updates: Partial<Record<StyleTargetKey, SlotOffset>> = {}

                    for (const item of originKeys) {
                      const base = origins?.[item] ?? { x: 0, y: 0 }
                      updates[item] = {
                        x: Math.round(Math.max(-150, Math.min(150, base.x + dx)) * 10) / 10,
                        y: Math.round(Math.max(-200, Math.min(200, base.y + dy)) * 10) / 10
                      }
                    }

                    if (originKeys.length === 1 && onSlotOffsetChange !== undefined) {
                      onSlotOffsetChange(originKeys[0], updates[originKeys[0]]!)
                    } else {
                      onSlotOffsetsChange?.(updates)
                    }
                  } else {
                    onSlotOffsetChange?.(drag.target, { x, y })
                  }

                  event.preventDefault()
                }}
                onPointerUp={(event) => {
                  slotDrag.current = null
                  groupDragOrigins.current = null
                  setActiveGuides({ vertical: null, horizontal: null })
                  if (event.currentTarget.hasPointerCapture(event.pointerId)) {
                    event.currentTarget.releasePointerCapture(event.pointerId)
                  }
                }}
                onPointerCancel={() => {
                  slotDrag.current = null
                  groupDragOrigins.current = null
                  setActiveGuides({ vertical: null, horizontal: null })
                }}
              >
                <div className='relative size-full' data-role={resolvedRole} dangerouslySetInnerHTML={{ __html: customHtml }} />
              </div>
              <TemplateSlideEditorOverlay
                activeGuides={activeGuides}
                showResizeEditor={onElementStyleChange !== undefined && selectedTarget !== null && activeSelection.length <= 1}
                editorRef={editorRef}
                targetRect={targetRect}
                resizeHandles={resizeHandles}
                onStartResize={startResize}
                onMoveResize={moveResize}
                onFinishResize={finishResize}
              />
              {(activeConfig.layers.length > 0 || onUpdateLayer !== undefined || showSafeGuides) ? (
                <TemplateLayerCanvas
                  layers={activeConfig.layers}
                  aspect={aspect}
                  values={{
                    category: activeConfig.slots.category === false || !showCategory ? '' : category,
                    headline: activeConfig.slots.headline === false || hideHeadline ? '' : title,
                    opening: activeConfig.slots.opening === false || hideOpening ? '' : (body ?? ''),
                    handle: activeConfig.slots.handle === false || hideHandle ? '' : handle,
                    source: activeConfig.slots.source === false || !showSource ? '' : formatSourceBadge(newsSource)
                  }}
                  hiddenSlots={hiddenSlots}
                  showCategory={showCategory}
                  showSource={showSource}
                  headlineScale={textStyleScale(style, isContent ? 'slide_title' : 'cover_title')}
                  bodyScale={textStyleScale(style, isContent ? 'slide_body' : 'cover_opening')}
                  imageLoading={imageLoading}
                  zClassName='z-20'
                  showSafeGuides={showSafeGuides}
                  selectedLayerId={selectedLayerId}
                  selectedLayerIds={selectedLayerIds}
                  onSelectLayer={(id) => {
                    if (id !== null) {
                      onSelectTarget?.(null)
                      onSelectTargets?.([])
                    }
                    onSelectLayer?.(id)
                  }}
                  onSelectLayers={(ids) => {
                    if (ids.length > 0) {
                      onSelectTarget?.(null)
                      onSelectTargets?.([])
                    }
                    onSelectLayers?.(ids)
                  }}
                  onUpdateLayer={onUpdateLayer}
                  onUpdateLayers={onUpdateLayers}
                  onDeleteLayers={onDeleteLayers}
                />
              ) : null}
            </>
          ) : (activeConfig !== null && (activeConfig.layers.length > 0 || manualCanvas)) ? (
            <>
              {onUpdateLayer !== undefined ? (
                <div
                  aria-hidden='true'
                  className='absolute inset-0 z-10'
                  onPointerDown={() => {
                    onSelectLayer?.(null)
                    onSelectLayers?.([])
                  }}
                />
              ) : null}
              <TemplateLayerCanvas
                layers={activeConfig.layers}
                aspect={aspect}
                values={{
                  category: !showCategory ? '' : category,
                  headline: hideHeadline ? '' : title,
                  opening: hideOpening ? '' : (body ?? ''),
                  handle: hideHandle ? '' : handle,
                  source: !showSource ? '' : formatSourceBadge(newsSource)
                }}
                hiddenSlots={hiddenSlots}
                showCategory={showCategory}
                showSource={showSource}
                headlineScale={textStyleScale(style, isContent ? 'slide_title' : 'cover_title')}
                bodyScale={textStyleScale(style, isContent ? 'slide_body' : 'cover_opening')}
                imageLoading={imageLoading}
                zClassName='z-10'
                showSafeGuides={showSafeGuides}
                selectedLayerId={selectedLayerId}
                selectedLayerIds={selectedLayerIds}
                onSelectLayer={onSelectLayer}
                onSelectLayers={onSelectLayers}
                onUpdateLayer={onUpdateLayer}
                onUpdateLayers={onUpdateLayers}
                onDeleteLayers={onDeleteLayers}
              />
            </>
          ) : (
        <>
          <div
            aria-hidden='true'
            className='absolute inset-0'
            style={{ background: customConfig.colors.scrim, opacity: customConfig.colors.scrimOpacity / 100 }}
          />
          {(() => {
            const frameKey = resolvedRole === 'single' ? 'cover' : resolvedRole
            const frame = customConfig.frames[frameKey] ?? customConfig.frames.cover

            return frame !== null ? (
              <img src={frame} alt='' aria-hidden='true' className='pointer-events-none absolute inset-0 size-full object-cover' />
            ) : null
          })()}
          <div
            className='relative z-10 flex h-full'
            style={{
              padding: `${customConfig.layout.paddingY}% ${customConfig.layout.paddingX}%`,
              alignItems: customConfig.layout.verticalAlign === 'top' ? 'flex-start' : customConfig.layout.verticalAlign === 'center' ? 'center' : 'flex-end',
              justifyContent: customConfig.layout.textAlign === 'center' ? 'center' : 'flex-start'
            }}
          >
            <div className='flex max-w-[90%] flex-col gap-3' style={{ textAlign: customConfig.layout.textAlign }}>
              {customConfig.slots.category && showCategory ? (
                <span
                  className='w-fit rounded-full px-3 py-1 text-[1.8cqw] font-bold tracking-[0.08em] uppercase'
                  style={{ backgroundColor: customConfig.colors.tag, color: customConfig.colors.ink }}
                >
                  {category}
                </span>
              ) : null}
              {customConfig.slots.headline && !hideHeadline ? (
                <p
                  className='font-extrabold break-words'
                  style={{ color: customConfig.colors.ink, fontSize: `calc(${isContent ? t.contentTitleFont : t.titleFont} * var(--copy-fit, 1))`, lineHeight: 1.09 }}
                >
                  {title}
                </p>
              ) : null}
              {customConfig.slots.opening && !hideOpening && body ? (
                <p
                  className='break-words text-white'
                  style={{ fontSize: `calc(${isContent ? t.contentBodyFont : t.bodyFont} * var(--copy-fit, 1))`, lineHeight: 1.42 }}
                >
                  {body}
                </p>
              ) : null}
              {customConfig.slots.handle && !hideHandle ? (
                <p className='text-[1.8cqw] font-medium tracking-[0.08em] uppercase' style={{ color: customConfig.colors.ink }}>
                  {handle}
                </p>
              ) : null}
            </div>
          </div>
        </>
          )}
        </>
      ) : !showTemplate ? null : layout === 'instadeck-card' ? (
        <InstaDeckCard
          role={resolvedRole}
          title={title}
          showTitle={!hideHeadline}
          body={hideOpening ? '' : isContent ? (opening ?? '') : (isCta ? (opening ?? '') : '')}
          handle={hideHandle ? '' : handle}
          t={t}
        />
      ) : isCta ? (
        <ClosingPanel title={title} showTitle={!hideHeadline} body={hideOpening ? '' : (body ?? '')} t={t} />
      ) : (
        <div
          className='relative z-10 grid h-full'
          style={{
            // Row percentages resolve against the canvas height, unlike vertical padding.
            gridTemplateRows:
              transparent && aspect === '9/16'
                ? `minmax(0, 1fr) auto ${FOOTER_HEIGHT} ${REELS_BOTTOM_SAFE}`
                : `minmax(0, 1fr) auto ${FOOTER_HEIGHT}`
          }}
        >
          <div />
          <div
            ref={copyRef}
            style={
              {
                padding: `0 ${SIDE_INSET} ${t.copyBottomGap}`,
                minWidth: 0,
                '--copy-fit': fitScale
              } as CSSProperties & { '--copy-fit': number }
            }
          >
            {!isContent && showCategory && <Tag t={t}>{category}</Tag>}
            {!hideHeadline && (
              <p
                className='w-full max-w-full font-extrabold break-words'
                style={{
                  color: 'var(--template-ink)',
                  fontSize: `calc(${isContent ? t.contentTitleFont : t.titleFont} * var(--copy-fit, 1))`,
                  letterSpacing: isContent ? '-0.04em' : '-0.02em',
                  lineHeight: 1.09,
                  marginTop: isContent ? 0 : t.coverGap,
                  marginBottom: 0,
                  marginLeft: 0,
                  marginRight: 0,
                  textWrap: 'balance'
                }}
              >
                {title}
              </p>
            )}
            {!hideOpening && body && (
              <p
                className='w-full max-w-full break-words text-white'
                style={{
                  fontSize: `calc(${isContent ? t.contentBodyFont : t.bodyFont} * var(--copy-fit, 1))`,
                  fontWeight: 400,
                  lineHeight: 1.42,
                  marginTop: isContent ? t.contentGap : t.summaryGap,
                  marginBottom: 0,
                  marginLeft: 0,
                  marginRight: 0,
                  textAlign: 'justify',
                  textJustify: 'inter-word',
                  textWrap: 'pretty'
                }}
              >
                {body}
              </p>
            )}
          </div>
          <Footer
            label={resolvedRole === 'single' ? footerLabel : 'Geser'}
            handle={hideHandle ? '' : handle}
            t={t}
          />
        </div>
      )}

      {showTemplate && !custom && (
        <CreditLines
          lines={creditLines}
          className='absolute top-[2.2%] right-[4%] z-20 max-w-[70%] items-end text-right'
        />
      )}
    </div>
  )
}

export default TemplateSlide
