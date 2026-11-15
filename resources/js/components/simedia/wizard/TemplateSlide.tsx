import { useEffect, useRef, useState } from 'react'
import type { CSSProperties, RefObject } from 'react'

import { ArrowRightIcon } from '@phosphor-icons/react'

import { framingStyle } from '@/lib/wizard'
import { normalizeTextStyle, textStyleCqw, textStyleScale } from '@/lib/text-style'
import { cn } from '@/lib/utils'
import type { MediaFraming, TextStyle, WizardAspect } from '@/types/wizard'
import type { TemplateBackdrop } from '@/types/narvia-types'

const SIDE_INSET = '7%'
const FOOTER_HEIGHT = '12%'
const COPY_MAX_RATIO = 0.68
// Instagram covers the bottom of a Reel with its caption, handle, and controls. Keep the template
// copy above that chrome instead of hiding the headline behind it.
const REELS_BOTTOM_SAFE = '22%'
const FONT_FAMILY = 'var(--font-template), ui-sans-serif, system-ui, sans-serif'
const DEFAULT_CONTENT_BODY = 'A short explanation that makes this point easy to follow.'

export type TemplateRole = 'cover' | 'content' | 'cta' | 'single'

export type TemplateSlideProps = {
  aspect: WizardAspect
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
  /** Draw only the template layers, with no photo or canvas background, for a video overlay. */
  transparent?: boolean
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
    ctaHandle: c(3.6),
    ctaBody: styled('cta_text'),
    ctaRuleGap: c(6),
    ctaPad: c(11.4),
    ctaPadTop: c(4),
    ctaPadBottom: c(3.2)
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
  backdrop
}: {
  url: string | null
  framing: MediaFraming
  aspect: WizardAspect
  backdrop?: TemplateBackdrop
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
      <img src={url} alt='' aria-hidden='true' className='absolute inset-0 size-full scale-110 object-cover opacity-35 blur-2xl'
        loading='lazy'
        decoding='async' />
      <div className='absolute inset-0' style={{ transform: photo.wrapper }}>
        <img
          src={url}
          alt=''
          onLoad={(event) => {
            const image = event.currentTarget

            setNaturalAspect(image.naturalWidth / image.naturalHeight)
          }}
          onError={() => setFailed(true)}
          loading='lazy'
          decoding='async'
          className={cn('absolute top-1/2 left-1/2', photo.imageClass)}
          style={{ transform: `translate(-50%, -50%) ${photo.image}` }}
        />
      </div>
      <div
        aria-hidden='true'
        className='absolute inset-0'
        style={{ background: PHOTO_SCRIM }}
      />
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

const CtaPanel = ({
  values,
  handle,
  t,
  square
}: {
  values: { text: string; keyword?: string }
  handle: string
  t: Tokens
  square: boolean
}) => {
  const boxRef = useRef<HTMLDivElement>(null)
  const copyRef = useRef<HTMLDivElement>(null)

  useEffect(() => {
    const box = boxRef.current
    const copy = copyRef.current

    if (!box || !copy) {
      return
    }

    let cancelled = false

    const measure = () => {
      if (cancelled) {
        return
      }

      box.style.setProperty('--cta-fit', '1')

      const naturalHeight = copy.scrollHeight
      const availableHeight = copy.clientHeight

      if (naturalHeight > availableHeight + 1) {
        box.style.setProperty('--cta-fit', String(Math.max(0.78, availableHeight / Math.max(naturalHeight, 1))))
        box.dataset.ctaFit = 'adjusted'
      } else {
        box.style.removeProperty('--cta-fit')
        delete box.dataset.ctaFit
      }
    }

    const frame = requestAnimationFrame(measure)

    document.fonts?.ready.then(measure).catch(() => undefined)

    return () => {
      cancelled = true
      cancelAnimationFrame(frame)
    }
  }, [t.ctaBody, values.text, handle])

  return (
    <div className='relative z-10 grid h-full place-items-center'>
      <div
        ref={boxRef}
        className='bg-black text-white'
        style={{
          width: '64%',
          height: square ? '66%' : '68%',
          display: 'flex',
          flexDirection: 'column',
          minWidth: 0,
          minHeight: 0,
          margin: 'auto',
          paddingLeft: t.ctaPad,
          paddingRight: t.ctaPad,
          paddingTop: t.ctaPadTop,
          paddingBottom: t.ctaPadBottom,
          boxSizing: 'border-box',
          // The closing slide carries the template's colour on its frame, so it belongs to the
          // same design as the cover rather than being a generic black card.
          border: '1px solid var(--template-accent)'
        }}
      >
        <div ref={copyRef} className='flex min-h-0 min-w-0 flex-1 flex-col justify-center'>
          <p
            className='w-full max-w-full font-medium break-words'
            style={{ fontSize: `calc(${t.ctaBody} * var(--cta-fit, 1))`, lineHeight: 1.1, minWidth: 0 }}
          >
            {values.text || 'Follow for more stories like this.'}
          </p>
        </div>
        <div style={{ marginTop: 'auto' }}>
          <span className='inline-block max-w-full'>
            <span
              aria-hidden='true'
              className='block'
              style={{
                height: 1,
                marginBottom: `calc(${t.ctaRuleGap} / 2)`,
                backgroundImage: 'linear-gradient(90deg, #ffffff, transparent)'
              }}
            />
            <p
              className='max-w-full font-extrabold'
              style={{
                fontSize: t.ctaHandle,
                lineHeight: 1,
                minWidth: 0,
                overflow: 'hidden',
                textOverflow: 'ellipsis',
                whiteSpace: 'nowrap',
                margin: 0
              }}
            >
              {handle}
            </p>
          </span>
        </div>
      </div>
    </div>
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
  accent,
  tagBackground,
  footerBackground,
  backdrop,
  imageUrl,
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
  category = 'NEWS',
  headline,
  opening,
  handle = '@account',
  footerLabel = 'Read more',
  textStyle,
  role,
  isSlide = false,
  className
}: TemplateSlideProps) => {
  const resolvedRole: TemplateRole = role ?? (isSlide ? 'content' : 'single')
  const isContent = resolvedRole === 'content'
  const isCta = resolvedRole === 'cta'
  const style = normalizeTextStyle(textStyle)
  const t = tokens(aspect, style)
  const title = isCta ? (headline ?? '') : headline || (isContent ? 'POINT TITLE' : 'MAIN CONTENT TITLE')
  const body = isContent ? (opening?.trim() ? opening : DEFAULT_CONTENT_BODY) : opening
  const titleScale = isContent ? textStyleScale(style, 'slide_title') : textStyleScale(style, 'cover_title')
  const bodyScale = isContent ? textStyleScale(style, 'slide_body') : textStyleScale(style, 'cover_opening')
  const fitFloor = Math.max(0.78, 0.78 / titleScale, body ? 0.78 / bodyScale : 0)
  const estimatedScale = estimateCopyScale({ title, body, isContent, aspect, style })
  const [measuredScale, setMeasuredScale] = useState<number | null>(null)
  const copyRef = useRef<HTMLDivElement>(null)
  const shellRef = useRef<HTMLDivElement>(null)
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
        <Photo url={imageUrl} framing={framing} aspect={aspect} backdrop={backdrop} />
      )}

      {transparent && (
        <div aria-hidden='true' className='absolute inset-0' style={{ background: PHOTO_SCRIM }} />
      )}

      {isCta ? (
        <CtaPanel values={{ text: body ?? '', keyword: title || undefined }} handle={handle} t={t} square={aspect === '1/1'} />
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
            label={resolvedRole === 'single' ? footerLabel : 'Swipe'}
            handle={handle}
            t={t}
          />
        </div>
      )}
    </div>
  )
}

export default TemplateSlide
