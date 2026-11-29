import { useRef, useState } from 'react'

import { usePage } from '@inertiajs/react'

import TemplateSlide from '@/components/simedia/wizard/TemplateSlide'
import { VideoPlayToggle } from '@/components/simedia/VideoPlayToggle'
import { TEMPLATES } from '@/configs/templates'
import { slideUrls } from '@/lib/content-grid'
import { normalizeTextStyle } from '@/lib/text-style'
import { DEFAULT_COVER_CATEGORY, DEFAULT_FRAMING, displayAccountHandle, isSlideTemplateEnabled, normalizeFraming } from '@/lib/wizard'
import { displayMediaUrl, displayMediaUrls } from '@/lib/media-preview'
import { cn } from '@/lib/utils'
import type { Content } from '@/types/narvia-types'
import type { WizardAspect } from '@/types/wizard'

/**
 * How a saved content looks as a post: the design it was written for, with its own copy.
 *
 * A raw photo is the source material, not the post. Every account chooses a template during setup
 * and every draft is written against one, so the preview draws that canvas with the content's own
 * headline, category and picture. A content whose target carries no template — an older row, or one
 * saved before the account had a design — falls back to the plain photo rather than pretending.
 */
export const ContentPreview = ({
  content,
  slideIndex = 0,
  handle,
  className,
  playable = false
}: {
  content: Content
  /** Which slide to draw: 0 is the cover, matching the detail dialog's carousel position. */
  slideIndex?: number
  /** The target account handle, when the caller has the account row. */
  handle?: string | null
  className?: string
  /** The detail dialog may play a Reel or a video slide; cards stay still. */
  playable?: boolean
}) => {
  const { customTemplates = [] } = usePage<{ customTemplates?: import('@/types/narvia-types').NarviaTemplate[] }>().props
  const templateId = content.targets?.[0]?.template_id ?? null
  const template = templateId === null
    ? null
    : (customTemplates.find((entry) => entry.id === templateId) ?? TEMPLATES.find((entry) => entry.id === templateId) ?? null)
  const version =
    content.versions?.find((entry) => entry.id === content.selected_version_id) ?? content.versions?.[0]
  const isReel = content.content_type === 'Reels'
  // The rendered cover already carries the template, so using it here would draw the design twice.
  const rawCover = displayMediaUrl(version?.slide_covers?.[slideIndex]?.trim() || null)
  const sourceSlides = displayMediaUrls(slideUrls(content))
  const slideSource = sourceSlides[slideIndex] ?? content.media_url ?? ''
  const isVideoSlide = isReel
    || version?.slide_media_types?.[slideIndex] === 'video'
    || /\.(mp4|mov|webm)(?:[?#]|$)/i.test(slideSource)
  const videoSource = displayMediaUrl(isReel ? content.media_url : slideSource)
  const renderedCover = displayMediaUrl(content.targets?.[0]?.rendered_media_urls?.[slideIndex] ?? null)
  const staticCover = isVideoSlide && !playable ? rawCover : null
  const imageUrl = isVideoSlide ? staticCover : (sourceSlides[slideIndex] ?? displayMediaUrl(content.media_url))
  // A card is a still: only the playable detail dialog receives the video element.
  const videoUrl = isVideoSlide && playable ? videoSource : null
  const clip = isVideoSlide ? (version?.slide_clips?.[slideIndex] ?? null) : null
  const videoRef = useRef<HTMLVideoElement>(null)
  const [playing, setPlaying] = useState(false)

  if (!playable && isVideoSlide && staticCover === null && renderedCover !== null) {
    return <img src={renderedCover} alt='' decoding='async' loading='lazy' className={cn('object-cover', className)} />
  }

  if (template === null) {
    const fallback = imageUrl ?? rawCover ?? renderedCover ?? displayMediaUrl(content.media_url) ?? ''

    return <img src={fallback} alt='' decoding='async' className={className} />
  }

  const isCover = slideIndex === 0
  const isCta = content.content_type === 'Carousel' && !isCover && slideIndex === sourceSlides.length - 1
  const role = isCta ? 'cta' : isCover ? (content.content_type === 'Carousel' ? 'cover' : 'single') : 'content'

  const slide = (
    <TemplateSlide
      aspect={content.aspect as WizardAspect}
      layout={template.layout}
      customConfig={template.customConfig ?? null}
      slideIndex={slideIndex}
      slideCount={sourceSlides.length}
      showCategory={version?.show_category ?? true}
      hiddenSlots={Array.isArray(version?.slide_hidden_slots?.[slideIndex]) ? (version.slide_hidden_slots[slideIndex] ?? []) : []}
      showSource={version?.slide_show_source?.[slideIndex] ?? version?.show_source ?? false}
      newsSource={version?.slide_sources?.[slideIndex] || content.news_source}
      accent={template.accent}
      tagBackground={template.tagBackground}
      footerBackground={template.footerBackground}
      imageUrl={imageUrl}
      videoUrl={videoUrl ?? undefined}
      videoPoster={videoUrl ? (rawCover ?? imageUrl) : undefined}
      videoKeepAudio={false}
      videoClipStart={clip?.start}
      videoClipEnd={clip?.end}
      videoRef={playable && videoUrl ? videoRef : undefined}
      onVideoPlayingChange={playable && videoUrl ? setPlaying : undefined}
      framing={normalizeFraming(version?.slide_framings?.[slideIndex] ?? DEFAULT_FRAMING)}
      category={version?.cover_category?.trim() || DEFAULT_COVER_CATEGORY}
      headline={slideHeadline(content, slideIndex)}
      opening={isCover ? (version?.supporting_text ?? '') : slideBody(content, slideIndex)}
      handle={displayAccountHandle(handle ?? version?.cover_handle ?? '')}
      textStyle={normalizeTextStyle(content.text_style)}
      role={role}
      templateEnabled={isSlideTemplateEnabled({ templateEnabled: version?.slide_template_enabled?.[slideIndex] !== false })}
      className={playable && videoUrl ? 'h-full! w-full!' : className}
    />
  )

  if (!playable || !videoUrl) {
    return slide
  }

  return (
    <div className={cn('relative', className)}>
      {slide}
      <VideoPlayToggle
        playing={playing}
        onToggle={() => {
          if (videoRef.current?.paused) {
            void videoRef.current.play()
          } else {
            videoRef.current?.pause()
          }
        }}
      />
    </div>
  )
}

const slideHeadline = (content: Content, index: number): string => {
  const version =
    content.versions?.find((entry) => entry.id === content.selected_version_id) ?? content.versions?.[0]
  const headlines = version?.slide_headlines ?? []

  if (index === 0) {
    return version?.headline?.trim() || headlines[0]?.trim() || content.title
  }

  return headlines[index]?.trim() || version?.headline || content.title
}

const slideBody = (content: Content, index: number): string => {
  const version =
    content.versions?.find((entry) => entry.id === content.selected_version_id) ?? content.versions?.[0]

  return version?.slide_bodies?.[index]?.trim() || ''
}

export default ContentPreview
