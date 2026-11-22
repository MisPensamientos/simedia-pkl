import { useEffect, useId, useLayoutEffect, useMemo, useRef, useState } from 'react'
import type { CSSProperties, RefObject } from 'react'

import { ArrowRightIcon, BellIcon, BookmarkSimpleIcon, PaperPlaneTiltIcon } from '@phosphor-icons/react'

import { renderCustomTemplateHtml, type SlotOffset } from '@/lib/custom-template-render'
import { resolveRoleTemplateConfig } from '@/lib/template-role-config'
import { framingStyle } from '@/lib/wizard'
import { creditLines as creditLinesFor } from '@/lib/photo-credit'
import { normalizeTextStyle, textStyleCqw, textStyleScale } from '@/lib/text-style'
import { cn } from '@/lib/utils'
import type { MediaFraming, TextStyle, WizardAspect } from '@/types/wizard'
import type { CustomTemplateConfig, ElementColorStyle, StyleTargetKey } from '@/types/template-config'
import type { TemplateBackdrop, TemplateLayout } from '@/types/narvia-types'

const SIDE_INSET = '7%'
const FOOTER_HEIGHT = '12%'
const COPY_MAX_RATIO = 0.68
// Instagram covers the bottom of a Reel with its caption, handle, and controls. Keep the template
// copy above that chrome instead of hiding the headline behind it.
const REELS_BOTTOM_SAFE = '22%'
const FONT_FAMILY = 'var(--font-template), ui-sans-serif, system-ui, sans-serif'
const DEFAULT_CONTENT_BODY = 'Penjelasan singkat agar poin ini mudah diikuti.'
const SLOT_KEYS = ['category', 'headline', 'opening', 'handle', 'source'] as const
const TEXT_LABEL_TARGETS = new Set<string>(['headline', 'opening', 'handle', 'source'])
const isOrnamentTarget = (target: string): boolean => target === 'ornament' || /^ornament-\d+$/.test(target)
const ALL_RESIZE_HANDLES = [
  ['nw', 0, 0, 'nwse-resize'], ['n', 50, 0, 'ns-resize'], ['ne', 100, 0, 'nesw-resize'],
  ['e', 100, 50, 'ew-resize'], ['se', 100, 100, 'nwse-resize'], ['s', 50, 100, 'ns-resize'],
  ['sw', 0, 100, 'nesw-resize'], ['w', 0, 50, 'ew-resize']
] as const
const SNAP_THRESHOLD_CQW = 1.2

type SnapCandidate = {
  offset: number
  linePos: number
  spanStart: number
  spanLength: number
}
const SLOT_CSS = '.simedia-tpl-overlay { background: transparent !important; border: none !important; padding: 0 !important; font-size: 1cqw; line-height: 1; }\n' + SLOT_KEYS.map((key) => `.simedia-tpl-overlay [data-slot="${key}"] { translate: var(--slot-${key}-x, 0cqw) var(--slot-${key}-y, 0cqw) !important; }`).join('\n') + '\n.simedia-tpl-overlay span[data-slot] { display: inline-block; }\n.simedia-tpl-overlay [data-slot-hidden="true"] { visibility: hidden; pointer-events: none; }'

export type TemplateRole = 'cover' | 'content' | 'cta' | 'single'

export type TemplateSlideProps = {
  aspect: WizardAspect
  layout?: TemplateLayout
  customConfig?: CustomTemplateConfig | null
  /** When present, slot elements in the custom HTML become draggable. */
  onSlotOffsetChange?: (target: StyleTargetKey, offset: SlotOffset) => void
  onElementStyleChange?: (target: StyleTargetKey, patch: Partial<ElementColorStyle>) => void
  selectedTarget?: StyleTargetKey | null
  onSelectTarget?: (target: StyleTargetKey | null) => void
  slideIndex?: number
  slideCount?: number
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
  aspect === '9/16' ? 0.9 : aspect === '1/1' ? 0.85 : aspect === '16/9' ? 0.8 : 1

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

type Tokens = ReturnType<typeof tokens>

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
  const maxHeight = (aspect === '9/16' ? 177 : aspect === '1/1' ? 100 : aspect === '16/9' ? 78 : 125) * COPY_MAX_RATIO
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
  const frameAspect = aspect === '9/16' ? 9 / 16 : aspect === '1/1' ? 1 : aspect === '16/9' ? 16 / 9 : 4 / 5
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
          className='absolute inset-0'
          style={{ background: PHOTO_SCRIM }}
        />
      )}
    </>
  )
}

/**
 * Category badge: an outlined pill, no fill.
 *
 * The canvas is exported to an image, so nothing decorative is used to make the text readable —
 * only a solid stroke and solid ink, both of which survive that export.
 */
const Tag = ({ children, t }: { children: string; t: Tokens }) => (
  <span
    className='inline-flex w-fit items-center uppercase'
    style={{
      backgroundColor: 'var(--template-tag-bg)',
      color: 'var(--template-ink)',
      border: '1px solid var(--template-accent)',
      fontSize: t.tagFont,
      fontWeight: 700,
      letterSpacing: '0.06em',
      lineHeight: 1,
      padding: `${t.tagPadY} ${t.tagPadX}`,
      borderRadius: '999px',
      whiteSpace: 'nowrap'
    }}
  >
    {children}
  </span>
)

const Footer = ({ label, handle, t }: { label: string; handle: string; t: Tokens }) => (
  <div className='relative z-10 grid' style={{ gridTemplateRows: '24% 44% 32%' }}>
    <div />
    <div
      className='flex items-center justify-between'
      style={{
        marginLeft: SIDE_INSET,
        marginRight: SIDE_INSET,
        paddingLeft: t.footerPadLeft,
        paddingRight: t.footerPadRight,
        gap: t.footerGap,
        boxSizing: 'border-box',
        fontSize: t.footerFont,
        // The frame takes the template's accent; the band behind it is the template's own tint,
        // so the footer reads as the same family as the news label above it.
        border: '1px solid var(--template-accent)',
        backgroundColor: 'var(--template-footer-bg)'
      }}
    >
      <span className='flex min-w-0 items-center font-medium whitespace-nowrap' style={{ gap: t.footerGap, lineHeight: 1 }}>
        {label}
        <span
          aria-hidden='true'
          className='flex shrink-0 items-center justify-center rounded-full bg-white text-black'
          style={{ width: t.footerArrow, height: t.footerArrow }}
        >
          <ArrowRightIcon className='size-[55%]' />
        </span>
      </span>
      <span className='shrink-0 font-medium text-white' style={{ lineHeight: 1 }}>
        {handle}
      </span>
    </div>
    <div />
  </div>
)

const CreditLines = ({ lines, className }: { lines: string[]; className?: string }) => {
  if (lines.length === 0) {
    return null
  }

  return (
    <div
      className={cn('flex w-fit max-w-full flex-col gap-[0.5cqw] rounded-[0.6cqw] px-[1.8cqw] py-[1cqw] text-white', className)}
      style={{ background: 'rgba(0,0,0,0.55)', fontSize: '1.7cqw', lineHeight: 1.25 }}
    >
      {lines.map((line) => <span key={line}>{line}</span>)}
    </div>
  )
}

const InstaDeckCard = ({
  role,
  title,
  body,
  handle,
  t
}: {
  role: TemplateRole
  title: string
  body: string
  handle: string
  t: Tokens
}) => {
  const brand = handle.replace(/^@/, '').toUpperCase()
  const isCover = role === 'cover' || role === 'single'
  const isClosing = role === 'cta'
  const cardStyle: CSSProperties = isCover
    ? { left: '4%', right: '4%', bottom: '10%', maxHeight: '78%' }
    : isClosing
      ? { left: '3%', right: '3%', bottom: '9%', maxHeight: '72%' }
      : { left: '6%', right: '6%', bottom: '8%', maxHeight: '58%' }
  const titleSize = isCover ? `calc(${t.titleFont} * 1.26)` : `calc(${t.contentTitleFont} * 1.17)`
  const pill = (label: string, Icon: typeof BookmarkSimpleIcon) => (
    <span
      key={label}
      className='inline-flex items-center justify-center gap-[1.2cqw] rounded-full border border-black/70 px-[3cqw] py-[2cqw]'
      style={{ fontSize: '2.35cqw', fontWeight: 600, lineHeight: 1 }}
    >
      <Icon aria-hidden='true' style={{ width: '3.1cqw', height: '3.1cqw' }} />
      {label}
    </span>
  )

  return (
    <div className='absolute inset-0 z-10'>
      <div
        className='absolute flex flex-col overflow-hidden bg-white p-[4.5cqw] text-black'
        style={cardStyle}
      >
        <p
          className='mt-[2cqw] break-words font-semibold'
          style={{ fontSize: titleSize, lineHeight: 1.02, letterSpacing: '-0.035em', margin: 0, textWrap: 'balance' }}
        >
          {title || (isClosing ? 'Kesimpulan' : 'Judul utama')}
        </p>

        {role === 'content' && body ? (
          <p
            className='mt-[2.4cqw] break-words'
            style={{ fontSize: t.contentBodyFont, lineHeight: 1.38, margin: 0, textWrap: 'pretty' }}
          >
            {body}
          </p>
        ) : null}

        {isClosing ? (
          <div className='mt-[3cqw] flex flex-wrap gap-[2cqw]'>
            {pill('Simpan', BookmarkSimpleIcon)}
            {pill('Bagikan', PaperPlaneTiltIcon)}
            {pill('Notifikasi', BellIcon)}
          </div>
        ) : null}

        {brand ? (
          <span
            className='mt-[3cqw] ml-auto uppercase'
            style={{ fontSize: '2.4cqw', fontWeight: 800, letterSpacing: '-0.02em', lineHeight: 1 }}
          >
            {brand}
          </span>
        ) : null}
      </div>

    </div>
  )
}

const ClosingPanel = ({
  title,
  body,
  t
}: {
  title: string
  body: string
  t: Tokens
}) => (
  <div
    className='relative z-10 flex h-full flex-col justify-end'
    style={{ padding: `0 ${SIDE_INSET} 7%`, gap: t.ctaButtonGap }}
  >
    <div style={{ display: 'flex', flexDirection: 'column', gap: t.summaryGap }}>
      <p
        className='font-extrabold break-words'
        style={{
          color: 'var(--template-ink)',
          fontSize: t.contentTitleFont,
          lineHeight: 1.05,
          letterSpacing: '-0.04em',
          margin: 0,
          textWrap: 'balance'
        }}
      >
        {title || 'Kesimpulan'}
      </p>
      {body ? (
        <p
          className='break-words text-white'
          style={{ fontSize: t.ctaBody, lineHeight: 1.42, margin: 0, textWrap: 'pretty' }}
        >
          {body}
        </p>
      ) : null}
    </div>

    <div
      className='flex w-full items-center justify-between'
      style={{
        background: 'var(--template-accent)',
        color: 'var(--template-ink)',
        borderRadius: '0.9cqw',
        padding: `${t.ctaButtonPadY} ${t.ctaButtonPadX}`,
        boxSizing: 'border-box'
      }}
    >
      <span style={{ fontSize: t.ctaButtonFont, fontWeight: 700, lineHeight: 1 }}>Simpan &amp; Bagikan</span>
      <span aria-hidden='true' className='flex items-center justify-center' style={{ width: t.footerArrow, height: t.footerArrow }}>
        <ArrowRightIcon className='size-[65%]' />
      </span>
    </div>
  </div>
)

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
  const frameAspect = aspect === '9/16' ? 9 / 16 : aspect === '1/1' ? 1 : aspect === '16/9' ? 16 / 9 : 4 / 5
  const media = framingStyle(framing, frameAspect, naturalAspect ?? frameAspect)

  return (
    <>
      <div className='absolute inset-[1px] overflow-hidden' style={{ transform: media.wrapper }}>
        <video
          ref={videoRef}
          src={url}
          muted={muted}
          playsInline
          preload='metadata'
          className={cn('absolute top-1/2 left-1/2 border-0 object-cover outline-none', media.imageClass)}
          style={{ transform: `translate(-50%, -50%) ${media.image}` }}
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
          className='pointer-events-none absolute inset-0 size-full object-cover'
        />
      ) : null}
      <div
        aria-hidden='true'
        className='absolute inset-0'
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
  onElementStyleChange,
  selectedTarget = null,
  onSelectTarget,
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
  category = 'BERITA',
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
  const creditLines = isCta ? [] : creditLinesFor({ showSource, newsSource })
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
  const slotDrag = useRef<{
    target: StyleTargetKey
    startX: number
    startY: number
    originX: number
    originY: number
    width: number
    snapX: SnapCandidate[]
    snapY: SnapCandidate[]
  } | null>(null)
  const [activeGuides, setActiveGuides] = useState<{ vertical: SnapCandidate | null; horizontal: SnapCandidate | null }>({
    vertical: null,
    horizontal: null
  })
  const resizeDrag = useRef<{
    target: StyleTargetKey
    handle: string
    mode: 'ornament' | 'text' | 'box'
    startX: number
    startY: number
    originW: number
    originH: number
    originX: number
    originY: number
    editorWidth: number
    originScale: number
    originFontSize: number
    minContentHeight: number
  } | null>(null)
  const [targetRect, setTargetRect] = useState<{ left: number; top: number; width: number; height: number } | null>(null)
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

  const shellStyle: CSSProperties = {
    // Height drives the frame: the column supplies 100%, the ratio derives the width, and the photo
    // is cropped inside it. A width-driven frame collapsed to zero inside a flex row, because the
    // canvas has no intrinsic content to give it a width.
    aspectRatio: aspect,
    containerType: 'inline-size',
    fontFamily: FONT_FAMILY,
    // Height follows the ratio when the caller gives the canvas a width (`className="w-full!"`).
    // Inside the wizard the caller supplies the height instead and the ratio derives the width.
    height: '100%',
    width: 'auto',
    // The template's palette, written on the canvas itself so the tag, footer and CTA read from
    // the same three variables. Without a template the `app.css` values apply.
    ...(accent ? { '--template-accent': accent } : {}),
    ...(tagBackground ? { '--template-tag-bg': tagBackground } : {}),
    ...(footerBackground ? { '--template-footer-bg': footerBackground } : {})
  } as CSSProperties

  const customHtml = useMemo(() => {
    if (activeConfig === null || activeConfig.html === '') {
      return ''
    }

    return renderCustomTemplateHtml(activeConfig.html, {
      category: activeConfig.slots.category === false ? '' : category,
      headline: title,
      opening: body ?? '',
      handle: activeConfig.slots.handle === false ? '' : handle,
      source: activeConfig.slots.source === false || !showSource ? '' : (newsSource ?? '')
    }, [
      ...(activeConfig.slots.headline === false ? ['headline' as const] : []),
      ...(activeConfig.slots.opening === false ? ['opening' as const] : [])
    ])
  }, [activeConfig?.html, activeConfig?.slots.category, activeConfig?.slots.headline, activeConfig?.slots.opening, activeConfig?.slots.handle, activeConfig?.slots.source, category, title, body, handle, showSource, newsSource])

  const elementCss = Object.entries(activeConfig?.slotStyles ?? {}).flatMap(([key, style]) => {
    const rules: string[] = []
    const textDeclarations: string[] = []
    const boxDeclarations: string[] = []

    if (typeof style?.fontSize === 'number' && style.fontSize >= 8 && style.fontSize <= 120) {
      const cqw = Number(((style.fontSize * 4) / 3 / 10.8).toFixed(3))
      const scaled = key === 'headline'
        ? `calc(${cqw}cqw * var(--simedia-headline-scale, 1))`
        : key === 'opening'
          ? `calc(${cqw}cqw * var(--simedia-body-scale, 1))`
          : `${cqw}cqw`
      textDeclarations.push(`font-size: ${scaled} !important;`)
    }
    if (typeof style?.color === 'string' && style.color !== '') {
      textDeclarations.push(`color: ${style.color} !important;`)
      if (key === 'ornament' || key.startsWith('ornament-')) textDeclarations.push(`fill: ${style.color} !important;`)
    }
    if (typeof style?.background === 'string' && style.background !== '') {
      boxDeclarations.push(`background-color: ${style.background} !important;`)
    }
    const isTextLabel = TEXT_LABEL_TARGETS.has(key)
    if (typeof style?.width === 'number' && style.width >= 5 && style.width <= 100) {
      boxDeclarations.push(`width: ${style.width}cqw !important; max-width: none !important; box-sizing: border-box !important;`)
      if (isTextLabel) {
        boxDeclarations.push('height: auto !important;')
      }
    }
    if (!isTextLabel && typeof style?.height === 'number' && style.height >= 3 && style.height <= 180) {
      boxDeclarations.push(`min-height: ${style.height}cqw !important; height: auto !important; box-sizing: border-box !important;`)
    }
    if (typeof style?.scale === 'number' && style.scale >= 0.25 && style.scale <= 4) {
      boxDeclarations.push(`scale: ${style.scale} !important; transform-origin: center !important;`)
    }
    if (key === 'category' && (typeof style?.width === 'number' || typeof style?.height === 'number')) {
      boxDeclarations.push('display: flex !important; align-items: center !important; justify-content: center !important;')
    }

    if (textDeclarations.length > 0) {
      rules.push(
        `.simedia-tpl-overlay [data-slot="${key}"], .simedia-tpl-overlay [data-slot="${key}"] *, .simedia-tpl-overlay [data-part="${key}"]${key === 'ornament' || key.startsWith('ornament-') ? `, .simedia-tpl-overlay [data-part="${key}"] *` : ''} { ${textDeclarations.join(' ')} }`
      )
    }

    if (boxDeclarations.length > 0) {
      rules.push(
        `.simedia-tpl-overlay [data-slot="${key}"], .simedia-tpl-overlay [data-part="${key}"] { ${boxDeclarations.join(' ')} }`
      )
    }

    return rules
  }).join('\n')
  const offsetCss = Object.entries(activeConfig?.slotOffsets ?? {}).flatMap(([key, offset]) => {
    if (offset === undefined) return []

    return `.simedia-tpl-overlay [data-slot="${key}"], .simedia-tpl-overlay [data-part="${key}"] { translate: ${offset.x}cqw ${offset.y}cqw !important; }`
  }).join('\n')
  const selectionCss = selectedTarget === null
    ? ''
    : `.simedia-tpl-overlay [data-slot="${selectedTarget}"], .simedia-tpl-overlay [data-part="${selectedTarget}"] { outline: 2px solid #ffffff !important; outline-offset: 3px; }`
  const scopedCustomCss = useMemo(() => {
    const raw = `${activeConfig?.css ?? ''}\n${SLOT_CSS}\n${offsetCss}\n${elementCss}\n${selectionCss}`

    return raw.replaceAll('.simedia-tpl-overlay', scopeSelector)
  }, [activeConfig?.css, offsetCss, elementCss, selectionCss, scopeSelector])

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
      setTargetRect({
        left: elementRect.left - editorRect.left,
        top: elementRect.top - editorRect.top,
        width: elementRect.width,
        height: elementRect.height
      })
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
    const dx = ((event.clientX - drag.startX) / drag.editorWidth) * 100
    const dy = ((event.clientY - drag.startY) / drag.editorWidth) * 100

    if (drag.mode === 'ornament') {
      const sx = drag.handle.includes('e') ? 1 : drag.handle.includes('w') ? -1 : 0
      const sy = drag.handle.includes('s') ? 1 : drag.handle.includes('n') ? -1 : 0
      const factor = 1 + (dx * sx + dy * sy) / Math.max(1, (drag.originW + drag.originH) / 2)
      const scale = Math.round(Math.max(0.25, Math.min(4, drag.originScale * factor)) * 100) / 100
      onElementStyleChange(drag.target, { scale })
      return
    }

    if (drag.mode === 'text') {
      if (drag.handle === 'e' || drag.handle === 'w') {
        const rawWidth = drag.handle === 'e' ? drag.originW + dx : drag.originW - dx
        const width = Math.round(Math.max(12, Math.min(96, rawWidth)) * 10) / 10
        const x = drag.handle === 'w'
          ? Math.round(Math.max(-150, Math.min(150, drag.originX + (drag.originW - width))) * 10) / 10
          : drag.originX
        onElementStyleChange(drag.target, { width, height: null })
        if (x !== drag.originX) onSlotOffsetChange?.(drag.target, { x, y: drag.originY })
        return
      }

      const sx = drag.handle.includes('e') ? 1 : -1
      const sy = drag.handle.includes('s') ? 1 : -1
      const base = Math.max(8, (drag.originW + drag.originH) / 2)
      const factor = 1 + (dx * sx + dy * sy) / base
      const fontSize = Math.round(Math.max(8, Math.min(120, drag.originFontSize * factor)))
      onElementStyleChange(drag.target, { fontSize, height: null })
      return
    }

    let width = drag.originW
    let height = drag.originH
    let x = drag.originX
    let y = drag.originY
    if (drag.handle.includes('e')) width = drag.originW + dx
    if (drag.handle.includes('w')) width = drag.originW - dx
    if (drag.handle.includes('s')) height = drag.originH + dy
    if (drag.handle.includes('n')) height = drag.originH - dy
    width = Math.round(Math.max(10, Math.min(100, width)) * 10) / 10
    height = Math.round(Math.max(drag.minContentHeight, Math.min(180, height)) * 10) / 10
    if (drag.handle.includes('w')) x = drag.originX + (drag.originW - width)
    if (drag.handle.includes('n')) y = drag.originY + (drag.originH - height)
    x = Math.round(Math.max(-150, Math.min(150, x)) * 10) / 10
    y = Math.round(Math.max(-200, Math.min(200, y)) * 10) / 10
    onElementStyleChange(drag.target, { width, height })
    if (x !== drag.originX || y !== drag.originY) onSlotOffsetChange?.(drag.target, { x, y })
  }

  const finishResize = (event: React.PointerEvent<HTMLDivElement>) => {
    resizeDrag.current = null
    if (event.currentTarget.hasPointerCapture(event.pointerId)) event.currentTarget.releasePointerCapture(event.pointerId)
  }

  const resizeHandles = selectedTarget === null
    ? []
    : isOrnamentTarget(selectedTarget)
      ? ALL_RESIZE_HANDLES.filter(([h]) => h.length === 2)
      : TEXT_LABEL_TARGETS.has(selectedTarget)
        ? ALL_RESIZE_HANDLES.filter(([h]) => h !== 'n' && h !== 's')
        : ALL_RESIZE_HANDLES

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
        <div aria-hidden='true' className='absolute inset-0' style={{ background: PHOTO_SCRIM }} />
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
                  'simedia-tpl-overlay absolute inset-0',
                  onSlotOffsetChange !== undefined && '[&_[data-slot]]:pointer-events-auto [&_[data-part]]:pointer-events-auto [&_[data-slot]]:cursor-grab [&_[data-part]]:cursor-grab [&_[data-slot]]:touch-none [&_[data-part]]:touch-none [&_[data-slot]]:select-none [&_[data-part]]:select-none [&_[data-slot]:hover]:outline [&_[data-part]:hover]:outline [&_[data-slot]:hover]:outline-2 [&_[data-part]:hover]:outline-2 [&_[data-slot]:hover]:outline-dashed [&_[data-part]:hover]:outline-dashed [&_[data-slot]:hover]:outline-white/80 [&_[data-part]:hover]:outline-white/80'
                )}
                style={{
                  '--simedia-headline-scale': textStyleScale(style, isContent ? 'slide_title' : 'cover_title'),
                  '--simedia-body-scale': textStyleScale(style, isContent ? 'slide_body' : 'cover_opening'),
                } as CSSProperties}
                onPointerDown={(event) => {
                  const element = (event.target as HTMLElement).closest('[data-slot], [data-part]') as HTMLElement | null
                  const key = (element?.dataset.slot ?? element?.dataset.part) as StyleTargetKey | undefined
                  onSelectTarget?.(key ?? null)

                  if (onSlotOffsetChange === undefined || key === undefined || element === null) return
                  const canvasRect = event.currentTarget.getBoundingClientRect()
                  const canvasWidth = Math.max(1, canvasRect.width)
                  const elRect = element.getBoundingClientRect()
                  const elCx = elRect.left + elRect.width / 2
                  const elCy = elRect.top + elRect.height / 2
                  const origin = activeConfig?.slotOffsets?.[key] ?? { x: 0, y: 0 }

                  const snapX: SnapCandidate[] = [{
                    offset: origin.x + ((canvasRect.left + canvasWidth / 2 - elCx) / canvasWidth) * 100,
                    linePos: canvasWidth / 2,
                    spanStart: 0,
                    spanLength: canvasRect.height
                  }]
                  const snapY: SnapCandidate[] = [{
                    offset: origin.y + ((canvasRect.top + canvasRect.height / 2 - elCy) / canvasWidth) * 100,
                    linePos: canvasRect.height / 2,
                    spanStart: 0,
                    spanLength: canvasWidth
                  }]

                  const parentCard = element.parentElement?.closest<HTMLElement>('[data-part="card"]') ?? null
                  if (parentCard !== null) {
                    const cardRect = parentCard.getBoundingClientRect()
                    const cardCx = cardRect.left + cardRect.width / 2
                    const cardCy = cardRect.top + cardRect.height / 2
                    snapX.push({
                      offset: origin.x + ((cardCx - elCx) / canvasWidth) * 100,
                      linePos: cardCx - canvasRect.left,
                      spanStart: cardRect.top - canvasRect.top,
                      spanLength: cardRect.height
                    })
                    snapY.push({
                      offset: origin.y + ((cardCy - elCy) / canvasWidth) * 100,
                      linePos: cardCy - canvasRect.top,
                      spanStart: cardRect.left - canvasRect.left,
                      spanLength: cardRect.width
                    })
                  }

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
                  if (drag === null || onSlotOffsetChange === undefined) return
                  let nextX = drag.originX + ((event.clientX - drag.startX) / drag.width) * 100
                  let nextY = drag.originY + ((event.clientY - drag.startY) / drag.width) * 100
                  let vertical: SnapCandidate | null = null
                  let horizontal: SnapCandidate | null = null

                  if (!event.altKey) {
                    for (const candidate of drag.snapX) {
                      if (
                        Math.abs(nextX - candidate.offset) <= SNAP_THRESHOLD_CQW &&
                        (vertical === null || Math.abs(nextX - candidate.offset) < Math.abs(nextX - vertical.offset))
                      ) {
                        vertical = candidate
                      }
                    }
                    for (const candidate of drag.snapY) {
                      if (
                        Math.abs(nextY - candidate.offset) <= SNAP_THRESHOLD_CQW &&
                        (horizontal === null || Math.abs(nextY - candidate.offset) < Math.abs(nextY - horizontal.offset))
                      ) {
                        horizontal = candidate
                      }
                    }
                    if (vertical !== null) nextX = vertical.offset
                    if (horizontal !== null) nextY = horizontal.offset
                  }

                  setActiveGuides((prev) => (prev.vertical === vertical && prev.horizontal === horizontal ? prev : { vertical, horizontal }))
                  onSlotOffsetChange(drag.target, {
                    x: Math.max(-150, Math.min(150, Math.round(nextX * 10) / 10)),
                    y: Math.max(-200, Math.min(200, Math.round(nextY * 10) / 10))
                  })
                  event.preventDefault()
                }}
                onPointerUp={(event) => {
                  slotDrag.current = null
                  setActiveGuides({ vertical: null, horizontal: null })
                  if (event.currentTarget.hasPointerCapture(event.pointerId)) {
                    event.currentTarget.releasePointerCapture(event.pointerId)
                  }
                }}
                onPointerCancel={() => {
                  slotDrag.current = null
                  setActiveGuides({ vertical: null, horizontal: null })
                }}
              >
                <div className='relative size-full' data-role={resolvedRole} dangerouslySetInnerHTML={{ __html: customHtml }} />
              </div>
              {activeGuides.vertical !== null || activeGuides.horizontal !== null ? (
                <div aria-hidden='true' className='pointer-events-none absolute inset-0 z-20'>
                  {activeGuides.vertical !== null ? (
                    <div
                      className='pointer-events-none absolute w-0 border-l border-dashed border-pink-500'
                      style={{
                        left: activeGuides.vertical.linePos,
                        top: activeGuides.vertical.spanStart,
                        height: activeGuides.vertical.spanLength
                      }}
                    />
                  ) : null}
                  {activeGuides.horizontal !== null ? (
                    <div
                      className='pointer-events-none absolute h-0 border-t border-dashed border-pink-500'
                      style={{
                        top: activeGuides.horizontal.linePos,
                        left: activeGuides.horizontal.spanStart,
                        width: activeGuides.horizontal.spanLength
                      }}
                    />
                  ) : null}
                </div>
              ) : null}
              {onElementStyleChange !== undefined && selectedTarget !== null ? (
                <div ref={editorRef} className='pointer-events-none absolute inset-0 z-20'>
                  {targetRect !== null ? (
                    <>
                      <div className='pointer-events-none absolute border border-white/90' style={{ left: targetRect.left, top: targetRect.top, width: targetRect.width, height: targetRect.height }} />
                      {resizeHandles.map(([handle, x, y, cursor]) => (
                        <div
                          key={handle}
                          role='button'
                          aria-label={`Resize ${handle}`}
                          className='pointer-events-auto absolute size-2.5 -translate-x-1/2 -translate-y-1/2 rounded-sm border border-neutral-900 bg-white'
                          style={{ left: targetRect.left + (targetRect.width * x) / 100, top: targetRect.top + (targetRect.height * y) / 100, cursor }}
                          onPointerDown={(event) => startResize(handle, event)}
                          onPointerMove={moveResize}
                          onPointerUp={finishResize}
                          onPointerCancel={finishResize}
                        />
                      ))}
                    </>
                  ) : null}
                </div>
              ) : null}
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
              {customConfig.slots.category ? (
                <span
                  className='w-fit rounded-full px-3 py-1 text-[1.8cqw] font-bold tracking-[0.08em] uppercase'
                  style={{ backgroundColor: customConfig.colors.tag, color: customConfig.colors.ink }}
                >
                  {category}
                </span>
              ) : null}
              {customConfig.slots.headline ? (
                <p
                  className='font-extrabold break-words'
                  style={{ color: customConfig.colors.ink, fontSize: `calc(${isContent ? t.contentTitleFont : t.titleFont} * var(--copy-fit, 1))`, lineHeight: 1.09 }}
                >
                  {title}
                </p>
              ) : null}
              {customConfig.slots.opening && body ? (
                <p
                  className='break-words text-white'
                  style={{ fontSize: `calc(${isContent ? t.contentBodyFont : t.bodyFont} * var(--copy-fit, 1))`, lineHeight: 1.42 }}
                >
                  {body}
                </p>
              ) : null}
              {customConfig.slots.handle ? (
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
          body={isContent ? (opening ?? '') : (isCta ? (opening ?? '') : '')}
          handle={handle}
          t={t}
        />
      ) : isCta ? (
        <ClosingPanel title={title} body={body ?? ''} t={t} />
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
            {!isContent && <Tag t={t}>{category}</Tag>}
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
            {body && (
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
            handle={handle}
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
