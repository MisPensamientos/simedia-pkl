import TemplateSlide from '@/components/simedia/wizard/TemplateSlide'
import { TEMPLATES } from '@/configs/templates'
import { DEFAULT_TEXT_STYLE } from '@/lib/text-style'
import { DEFAULT_FRAMING, displayAccountHandle } from '@/lib/wizard'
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
  slideIndex = 1,
  className
}: {
  content: Content
  /** Which slide to draw: 0 is the cover, matching the detail dialog's carousel position. */
  slideIndex?: number
  className?: string
}) => {
  const templateId = content.targets?.[0]?.template_id ?? null
  const template = templateId === null ? null : (TEMPLATES.find((entry) => entry.id === templateId) ?? null)
  const version =
    content.versions?.find((entry) => entry.id === content.selected_version_id) ?? content.versions?.[0]
  const imageUrl = contentTargetImage(content, slideIndex)

  if (template === null) {
    return <img src={imageUrl ?? content.media_url ?? ''} alt='' decoding='async' className={className} />
  }

  const isCover = slideIndex === 0

  return (
    <TemplateSlide
      aspect={content.aspect as WizardAspect}
      accent={template.accent}
      tagBackground={template.tagBackground}
      footerBackground={template.footerBackground}
      imageUrl={imageUrl}
      framing={DEFAULT_FRAMING}
      category={(version?.cover_category ?? 'NEWS').toUpperCase()}
      headline={slideHeadline(content, slideIndex)}
      opening={isCover ? (version?.supporting_text ?? '') : slideBody(content, slideIndex)}
      handle={displayAccountHandle(version?.cover_handle ?? '')}
      textStyle={DEFAULT_TEXT_STYLE}
      isSlide={!isCover}
      className={className}
    />
  )
}

/** The picture for one slide, falling back to the content's cover. */
const contentTargetImage = (content: Content, index: number): string | null => {
  const slides = content.targets?.[0]?.media_urls ?? []
  const slide = slides[index]

  return slide !== undefined && slide !== '' ? slide : content.media_url
}

const slideHeadline = (content: Content, index: number): string => {
  const version =
    content.versions?.find((entry) => entry.id === content.selected_version_id) ?? content.versions?.[0]
  const headlines = version?.slide_headlines ?? []

  return headlines[index]?.trim() || version?.headline || content.title
}

const slideBody = (content: Content, index: number): string => {
  const version =
    content.versions?.find((entry) => entry.id === content.selected_version_id) ?? content.versions?.[0]

  return version?.slide_bodies?.[index]?.trim() || ''
}

export default ContentPreview
