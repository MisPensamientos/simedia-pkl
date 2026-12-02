/**
 * Pure rules for the Create wizard: per-step gating, slide assembly, and the save payload.
 *
 * Nothing here touches React, so every rule can be read and tested on its own.
 */

import type {
  MediaFraming,
  TextStyle,
  WizardAspect,
  WizardDraft,
  WizardFormat,
  WizardMedia,
  WizardReference,
  WizardSavePayload,
  WizardSlide,
  WizardStep
} from '@/types/wizard'
import type { Content, InstagramPost, NarviaTemplate, NewsItem } from '@/types/narvia-types'
import type { SlotKey } from '@/types/template-config'
import { VIDEO_INPUT_MAX_SECONDS, VIDEO_MIN_SECONDS, videoMaxSeconds } from '@/lib/video-limits'
import { resolveRoleTemplateConfig } from '@/lib/template-role-config'
import type { TemplateRole } from '@/components/simedia/wizard/TemplateSlide'
import { slideUrls } from '@/lib/content-grid'
import { normalizeTextStyle } from '@/lib/text-style'
import { appendCreditLines, creditLines } from '@/lib/photo-credit'

export const DEFAULT_COVER_CATEGORY = 'BERITA'

export const WIZARD_STEPS = ['Media', 'Detail', 'Publication'] as const

/** The questions answered before the wizard opens, in the order the setup asks them. */
export const SETUP_STEPS = ['Account', 'How', 'Reference'] as const

/**
 * Every step of Create in one list.
 *
 * Setup and wizard share it so the operator sees a single journey: a manual draft skips the two
 * questions its path never asks instead of showing them as crossed out.
 */
export const flowSteps = (ai: boolean): string[] =>
  ai ? [...SETUP_STEPS, ...WIZARD_STEPS] : ['Account', 'How', ...WIZARD_STEPS]

/** How many of those steps belong to the setup, which is what the wizard's offset needs. */
export const flowSetupCount = (ai: boolean): number => (ai ? SETUP_STEPS.length : 2)

export const DEFAULT_FRAMING: MediaFraming = { fit: 'cover', x: 50, y: 50, zoom: 1 }

/** Older rows have no flag; only an explicit false turns the overlay off. */
export const isSlideTemplateEnabled = (slide: Pick<WizardSlide, 'templateEnabled'> | null | undefined): boolean =>
  slide?.templateEnabled !== false

/** A custom template may hide a standard slot; built-ins and old drafts keep every slot. */
export const isTemplateSlotEnabled = (
  template: NarviaTemplate | null | undefined,
  key: 'category' | 'headline' | 'opening' | 'handle' | 'source',
  role?: TemplateRole
): boolean => {
  const config = template?.customConfig
  if (config === null || config === undefined) {
    return true
  }

  const resolved = resolveRoleTemplateConfig(config, role ?? 'cover')

  if (!resolved.html.trim() && resolved.layers.length > 0) {
    return resolved.layers.some((layer) => layer.type === 'slot' && layer.visible && layer.slotKey === key)
  }

  return resolved.slots[key] !== false
}

const clamp = (value: number, min: number, max: number) => Math.min(max, Math.max(min, value))

/** Normalises framing from state or from an older media row. */
export const normalizeFraming = (value?: Partial<MediaFraming> | null): MediaFraming => ({
  fit: value?.fit === 'cover' ? 'cover' : value?.fit === 'contain' ? 'contain' : DEFAULT_FRAMING.fit,
  x: clamp(typeof value?.x === 'number' && Number.isFinite(value.x) ? value.x : DEFAULT_FRAMING.x, 0, 100),
  y: clamp(typeof value?.y === 'number' && Number.isFinite(value.y) ? value.y : DEFAULT_FRAMING.y, 0, 100),
  zoom: clamp(
    typeof value?.zoom === 'number' && Number.isFinite(value.zoom) ? value.zoom : DEFAULT_FRAMING.zoom,
    1,
    3
  )
})

/**
 * How far a photo can travel inside a frame, in frame widths and heights.
 *
 * The photo keeps its own aspect ratio and overflows the frame instead of being crop-fitted into
 * it: `object-cover` clips the photo to the element box, so no translate could ever reveal the
 * photo's own edge.
 */
const framingTravel = (frameAspect: number, naturalAspect: number, zoom: number) => {
  const wide = naturalAspect >= frameAspect
  const coverX = wide ? naturalAspect / frameAspect : 1
  const coverY = wide ? 1 : frameAspect / naturalAspect

  return { wide, x: zoom * coverX - 1, y: zoom * coverY - 1 }
}

/**
 * Draws a photo the same way in the crop screen and on the canvas.
 *
 * The photo lives in a wrapper the size of the frame, so the wrapper's translate is measured in
 * frame percentages. `x` and `y` run 0..100 across what the photo can travel at this zoom, so 0 and
 * 100 always reach the photo's own edge and 50 is the centred view.
 */
export const framingStyle = (
  framing: MediaFraming,
  frameAspect: number,
  naturalAspect: number
): { wrapper: string; image: string; imageClass: string } => {
  const { x, y, zoom } = normalizeFraming(framing)
  const travel = framingTravel(frameAspect, naturalAspect, zoom)
  // The photo follows the pointer: a lower x (dragged right) shifts it right.
  const shiftX = (0.5 - x / 100) * travel.x * 100
  const shiftY = (0.5 - y / 100) * travel.y * 100

  return {
    wrapper: `translate(${shiftX.toFixed(3)}%, ${shiftY.toFixed(3)}%)`,
    image: `scale(${zoom})`,
    imageClass: travel.wide ? 'h-full w-auto max-w-none' : 'w-full h-auto max-w-none'
  }
}

/** Pointer pixels needed to cross the whole travel, in frame pixels. Zero means locked. */
export const framingTravelPixels = (
  frameAspect: number,
  naturalAspect: number,
  zoom: number,
  frameWidth: number,
  frameHeight: number
): { x: number; y: number } => {
  const travel = framingTravel(frameAspect, naturalAspect, zoom)

  return { x: travel.x * frameWidth, y: travel.y * frameHeight }
}

export const SUPPORTED_FORMATS: WizardFormat[] = ['Single Image', 'Carousel', 'Reels']

/** Handle ready for display; exactly one leading @. */
export const displayAccountHandle = (value: string): string => {
  const normalized = value.trim().replace(/^@+/, '')

  return normalized ? `@${normalized}` : '@account'
}

/** Raw handle for the backend payload (no @). */
export const accountHandleForPayload = (value: string): string | null => {
  const normalized = value.trim().replace(/^@+/, '')

  return normalized || null
}

export const UNSUPPORTED_REASONS: Record<string, string> = {
  Story: 'Story is postponed and no Story template exists.'
}

const MEDIA_RANGES: Record<WizardFormat, { min: number; max: number }> = {
  'Single Image': { min: 1, max: 1 },
  Carousel: { min: 2, max: 5 },
  Reels: { min: 1, max: 1 }
}

export const mediaRange = (format: WizardFormat): { min: number; max: number } => MEDIA_RANGES[format]

/** Format follows the media count; there is no separate format picker. */
export const formatForMediaCount = (count: number): WizardFormat => (count <= 1 ? 'Single Image' : 'Carousel')

/** A lone video is a Reel; any other one-item draft is a single image. */
export const RATIOS = [
  { value: '1/1', label: '1:1' },
  { value: '4/5', label: '4:5' },
  { value: '9/16', label: '9:16' }
] as const

export const ratiosFor = (format: WizardFormat) =>
  format === 'Reels' ? RATIOS : RATIOS.filter((ratio) => ratio.value !== '9/16')

export const defaultAspectForMedia = (
  media: Pick<WizardMedia, 'kind'>[],
  current: WizardAspect
): WizardAspect =>
  ratiosFor(formatForMedia(media)).some((ratio) => ratio.value === current) ? current : '1/1'

export const formatForMedia = (media: Pick<WizardMedia, 'kind'>[]): WizardFormat => {
  if (media.length === 1 && media[0]?.kind === 'video') {
    return 'Reels'
  }

  return media.length > 1 ? 'Carousel' : 'Single Image'
}

/** Media counts that may continue: one for a single image, three to five for a carousel. */
export const isValidMediaCount = (count: number): boolean => count === 1 || (count >= 2 && count <= 5)

/** Slides the wizard renders: one per picture, and a carousel never drops below its smallest size. */
export const carouselSlideCount = (draft: Pick<WizardDraft, 'format' | 'slideCount' | 'media'>): number =>
  draft.format === 'Reels' ? 1 : draft.format === 'Carousel' ? Math.max(2, draft.media.length) : 1

/** One slide per media slot; empty slots are kept so they can be filled later. */
export const slidesFor = (
  mediaCount: number,
  current: WizardSlide[],
  totalCount = mediaCount
): WizardSlide[] =>
  Array.from({ length: Math.max(mediaCount, totalCount) }, (_, index) => {
    const existing = current[index]

    return (
      existing ?? {
        id: `slide-${index + 1}`,
        mediaId: null,
        headline: '',
        body: '',
        framing: DEFAULT_FRAMING
      }
    )
  })

const videoClipValid = (media: WizardMedia | undefined, format: WizardFormat): boolean => {
  if (media?.kind !== 'video') {
    return true
  }

  const start = media.clipStart ?? 0
  const end = media.clipEnd ?? media.duration

  return end !== undefined
    && (media.duration === undefined || media.duration <= VIDEO_INPUT_MAX_SECONDS)
    && end - start >= VIDEO_MIN_SECONDS
    && end <= videoMaxSeconds(format)
}

/** Editorial Card reads category and opening from the account, so the model and editor leave them alone. */
export const STATIC_FIELDS_LOCKED_TEMPLATE_IDS = new Set<string>()

export const locksStaticFields = (templateId: string | null | undefined): boolean =>
  templateId !== null && templateId !== undefined && STATIC_FIELDS_LOCKED_TEMPLATE_IDS.has(templateId)

export const stepComplete = (step: WizardStep, draft: WizardDraft, template?: NarviaTemplate | null): boolean => {
  switch (step) {
    case 0: {
      const count = draft.media.length

      if (!isValidMediaCount(count)) {
        return false
      }

      if (draft.format === 'Reels') {
        return count === 1 && videoClipValid(draft.media[0], draft.format)
      }

      if (count === 1) {
        return draft.format === 'Single Image'
      }

      return draft.format === 'Carousel'
    }

    case 1: {
      if (!stepComplete(0, draft)) {
        return false
      }

      if (!draft.title.trim() || !draft.caption.trim() || !draft.hashtags.trim()) {
        return false
      }

      if (isTemplateSlotEnabled(template, 'headline', 'cover') && isSlideTemplateEnabled(draft.slides[0]) && !draft.headline.trim()) {
        return false
      }

      if (draft.format === 'Reels' || draft.format === 'Single Image') {
        return true
      }

      if (draft.slides.length < 2) {
        return false
      }

      const contentSlides = draft.slides.slice(1, -1)
      const ctaSlide = draft.slides[draft.slides.length - 1]

      // The cover continues its main headline; the closing slide owns both its conclusion title and closing text.
      return (
        contentSlides.every((slide) => !isSlideTemplateEnabled(slide) || ((!isTemplateSlotEnabled(template, 'headline', 'content') || slide.headline.trim()) && (!isTemplateSlotEnabled(template, 'opening', 'content') || slide.body.trim()))) &&
        (!ctaSlide || !isSlideTemplateEnabled(ctaSlide) || ((!isTemplateSlotEnabled(template, 'headline', 'cta') || Boolean(ctaSlide?.headline.trim())) && (!isTemplateSlotEnabled(template, 'opening', 'cta') || Boolean(ctaSlide?.body.trim()))))
      )
    }

    case 2:
      return stepComplete(0, draft) && stepComplete(1, draft)

    default:
      return false
  }
}

/** Steps that may be opened: all completed ones, never skipping an incomplete one. */
export const highestReachableStep = (draft: WizardDraft): WizardStep => {
  if (!stepComplete(0, draft)) {
    return 0
  }

  if (!stepComplete(1, draft)) {
    return 1
  }

  return 2
}

export const parseHashtags = (raw: string): string[] =>
  raw
    .split(/[,\s]+/)
    .map((tag) => tag.trim())
    .filter(Boolean)
    .map((tag) => (tag.startsWith('#') ? tag : `#${tag}`))

/**
 * Contain-fit classes for a TemplateSlide inside a `[container-type:size]` stage so every aspect
 * ratio fills the largest exact rectangle without clipping on any viewport height.
 */
export const canvasContainClass = (aspect: WizardAspect): string => {
  switch (aspect) {
    case '1/1':
      return 'h-[min(100cqh,100cqw)]! w-[min(100cqh,100cqw)]!'
    case '4/5':
      return 'h-[min(100cqh,calc(100cqw*5/4))]! w-[min(100cqw,calc(100cqh*4/5))]!'
    case '9/16':
      return 'h-[min(100cqh,calc(100cqw*16/9))]! w-[min(100cqw,calc(100cqh*9/16))]!'
  }
}

/**
 * The draft values a chosen reference starts the wizard with.
 *
 * Media and slides are built the same way the Media step builds them, so the wizard opens on a
 * complete first step and the operator lands on Detail.
 *
 * shortcut: Instagram provenance has no save-payload field, add one when the backend accepts it.
 */
export const draftSeedForReference = (
  reference: WizardReference,
  news: NewsItem[],
  posts: InstagramPost[]
): Partial<WizardDraft> => {
  const mediaFrom = (
    urls: string[],
    source: WizardDraft['media'][number]['source'],
    publicUrl?: string
  ): WizardDraft['media'] =>
    urls.slice(0, 5).map((url, index) => ({
      id: `${reference?.kind ?? 'ref'}-${index}-${Date.now()}`,
      name: `reference-${index + 1}`,
      size: 0,
      mime: 'image/svg+xml',
      url,
      source,
      framing: DEFAULT_FRAMING,
      ...(publicUrl ? { publicUrl } : {})
    }))

  if (reference?.kind === 'news') {
    const item = news.find((entry) => String(entry.id) === reference.id)

    if (!item) {
      return {}
    }

    const media = item.imageUrl ? mediaFrom([item.imageUrl], 'news') : []
    const format = formatForMediaCount(media.length)

    return {
      sourceMode: 'news',
      newsId: String(item.id),
      newsSource: item.source,
      newsUrl: item.url,
      title: item.title,
      headline: item.title,
      media,
      format,
      slideCount: Math.max(1, media.length),
      slides: slidesFor(media.length, [], carouselSlideCount({ format, slideCount: media.length, media }))
    }
  }

  if (reference?.kind === 'instagram') {
    const post = posts.find((entry) => String(entry.id) === reference.id)

    if (!post) {
      return {}
    }

    // A Reel carries its own video; an image post starts from its cover only.
    const cover = post.preview_urls?.[0] ?? post.image_urls[0]
    const video = post.type === 'Reels' && post.video_url ? post.video_url : null
    const media: WizardDraft['media'] = video
      ? [{
          id: `instagram-reel-${post.id}-${Date.now()}`,
          name: 'reference-reel.mp4',
          size: 0,
          mime: 'video/mp4',
          url: video,
          source: 'instagram' as const,
          framing: DEFAULT_FRAMING,
          kind: 'video' as const,
          coverUrl: cover ?? undefined,
          coverSelected: false
        }]
      : cover
        ? mediaFrom([cover], 'instagram', post.image_urls[0])
        : []
    const format = video ? 'Reels' : formatForMediaCount(media.length)
    const aspect = video ? '9/16' : undefined

    return {
      sourceMode: 'instagram',
      newsId: null,
      newsSource: '',
      newsUrl: '',
      accountName: (post.handle ?? '').replace(/^@/, ''),
      title: post.headline,
      headline: post.headline,
      opening: post.opening,
      caption: post.caption,
      hashtags: post.hashtags.join(' '),
      media,
      format,
      ...(aspect ? { aspect } : {}),
      slideCount: Math.max(1, media.length),
      slides: slidesFor(media.length, [], carouselSlideCount({ format, slideCount: media.length, media }))
    }
  }

  if (reference?.kind === 'url') {
    const item = reference.scraped
    const scrapedItems = item.mediaItems ?? []
    const video = item.videoUrl ?? null
    const images = item.imageUrls && item.imageUrls.length > 0
      ? item.imageUrls
      : item.imageUrl
        ? [item.imageUrl]
        : []
    const media: WizardDraft['media'] = scrapedItems.length > 0
      ? scrapedItems.slice(0, 5).map((entry, index) =>
          entry.type === 'video'
            ? {
                id: `url-video-${item.id}-${index}-${Date.now()}`,
                name: `reference-video-${index + 1}.mp4`,
                size: 0,
                mime: 'video/mp4',
                url: entry.url,
                source: 'news' as const,
                framing: DEFAULT_FRAMING,
                kind: 'video' as const,
                coverUrl: entry.coverUrl ?? undefined,
                coverSelected: false
              }
            : {
                id: `url-image-${item.id}-${index}-${Date.now()}`,
                name: `reference-${index + 1}`,
                size: 0,
                mime: 'image/jpeg',
                url: entry.url,
                source: 'news' as const,
                framing: DEFAULT_FRAMING
              }
        )
      : video
        ? [{
            id: `url-video-${item.id}-${Date.now()}`,
            name: 'reference-video.mp4',
            size: 0,
            mime: 'video/mp4',
            url: video,
            source: 'news' as const,
            framing: DEFAULT_FRAMING,
            kind: 'video' as const,
            coverUrl: images[0] ?? undefined,
            coverSelected: false
          }]
        : images.length > 0
          ? mediaFrom(images, 'news')
          : []
    const onlyVideo = media.length === 1 && media[0]?.kind === 'video'
    const format = onlyVideo ? 'Reels' : formatForMediaCount(media.length)
    const aspect = onlyVideo ? '9/16' : undefined

    return {
      sourceMode: 'news',
      newsId: null,
      newsSource: item.source,
      newsUrl: item.url,
      title: item.title,
      headline: item.title,
      opening: item.summary,
      caption: item.summary,
      media,
      format,
      ...(aspect ? { aspect } : {}),
      slideCount: Math.max(1, media.length),
      slides: slidesFor(media.length, [], carouselSlideCount({ format, slideCount: media.length, media }))
    }
  }

  return {}
}

/**
 * The wizard draft for a content row already saved on the Content page.
 *
 * Editing starts from what the row already holds — media, framing, slide copy, caption — instead of
 * from a blank draft, so the operator is correcting the post rather than retyping it. The caption
 * lives on the content's selected version, which is the one the detail dialog shows.
 */
export const draftFromContent = (content: Content, accountHandle: string): Partial<WizardDraft> => {
  const isReel = content.content_type === 'Reels'
  const version =
    content.versions?.find((entry) => entry.id === content.selected_version_id) ?? content.versions?.[0]
  const reelCover = version?.slide_covers?.[0]?.trim() || null
  const reelClip = isReel ? (version?.slide_clips?.[0] ?? null) : null
  const media: WizardDraft['media'] = isReel
    ? content.media_url
      ? [{
          id: `content-${content.id}-reel`,
          name: 'reel.mp4',
          size: 0,
          mime: 'video/mp4',
          url: content.media_url,
          source: 'upload' as const,
          framing: DEFAULT_FRAMING,
          kind: 'video' as const,
          coverUrl: reelCover ?? undefined,
          coverSelected: version?.slide_cover_selected?.[0] === true,
          ...(reelClip ? { clipStart: reelClip.start, clipEnd: reelClip.end, duration: reelClip.end } : {})
        }]
      : []
    : slideUrls(content).flatMap((url, index) => {
        if (typeof url !== 'string' || url === '') {
          return []
        }

        const video = version?.slide_media_types?.[index] === 'video' || /\.(mp4|mov|webm)(?:[?#]|$)/i.test(url)
        const cover = version?.slide_covers?.[index]?.trim() || undefined
        const clip = version?.slide_clips?.[index] ?? null

        return [{
          id: `content-${content.id}-media-${index}`,
          name: video ? `slide-${index + 1}.mp4` : `slide-${index + 1}`,
          size: 0,
          mime: video ? 'video/mp4' : 'image/svg+xml',
          url,
          source: content.news_source ? ('news' as const) : ('upload' as const),
          framing: DEFAULT_FRAMING,
          kind: video ? ('video' as const) : ('image' as const),
          ...(cover ? { coverUrl: cover } : {}),
          coverSelected: version?.slide_cover_selected?.[index] === true,
          ...(clip ? { clipStart: clip.start, clipEnd: clip.end, duration: clip.end } : {})
        }]
      })
  const total = isReel ? 1 : Math.max(1, media.length)
  const format = isReel ? 'Reels' : content.content_type === 'Carousel' ? 'Carousel' : 'Single Image'
  // The saved copy lives on the selected version; a slide keeps its own words so editing never
  // replaces the operator's text with blanks.
  const seeds = slidesFor(total, [], carouselSlideCount({ format, slideCount: total, media }))

  return {
    sourceMode: content.news_source ? 'news' : 'manual',
    newsId: null,
    newsSource: content.news_source ?? '',
    newsUrl: content.news_url ?? '',
    renderedMediaUrls: content.targets?.[0]?.rendered_media_urls ?? [],
    renderedFingerprint: content.targets?.[0]?.rendered_fingerprint ?? '',
    accountName: accountHandle,
    title: content.title,
    category: version?.cover_category ?? '',
    showCategory: version?.show_category ?? true,
    headline: version?.headline?.trim() || content.title,
    opening: version?.supporting_text ?? '',
    caption: version?.caption ?? '',
    hashtags: version?.hashtags?.join(' ') ?? '',
    photoCredit: version?.photo_credit ?? '',
    showSource: version?.show_source ?? false,
    creditInCaption: version?.credit_in_caption ?? false,
    format,
    aspect: content.aspect,
    slideCount: total,
    media,
    slides: seeds.map((slide, index) => ({
      ...slide,
      headline: version?.slide_headlines?.[index]?.trim() || slide.headline,
      body: version?.slide_bodies?.[index]?.trim() || slide.body,
      templateEnabled: version?.slide_template_enabled?.[index] !== false,
      showSource: version?.slide_show_source?.[index] ?? version?.show_source ?? false,
      source: version?.slide_sources?.[index]?.trim() || null,
      hiddenSlots: Array.isArray(version?.slide_hidden_slots?.[index])
        ? [...(version.slide_hidden_slots[index] ?? [])]
        : []
    })),
    templateId: content.targets?.[0]?.template_id ?? null,
    textStyle: normalizeTextStyle(content.text_style),
    imageStyle: content.image_style,
    selectedVersionId:
      version !== undefined
        ? String(version.id)
        : content.selected_version_id !== null
          ? String(content.selected_version_id)
          : null
  }
}

/**
 * Move one slide and its media together, keeping the cover's root text in sync.
 *
 * The cover's words live on the draft root rather than in slides[0], so normalise them into the
 * slide array before the move and copy the new first slide back out afterwards.
 */
export const reorderDraftSlides = (draft: WizardDraft, from: number, to: number): WizardDraft => {
  const slides = Array.isArray(draft.slides) ? draft.slides : []
  const media = Array.isArray(draft.media) ? draft.media : []

  if (from === to || from < 0 || to < 0 || from >= slides.length || to >= slides.length) {
    return draft
  }

  const nextSlides = slides.map((slide, index) =>
    index === 0 ? { ...slide, headline: draft.headline, body: draft.opening } : slide
  )
  const nextMedia = [...media]
  const [movedSlide] = nextSlides.splice(from, 1)
  const [movedMedia] = nextMedia.splice(from, 1)

  if (movedSlide === undefined || movedMedia === undefined) {
    return draft
  }

  nextSlides.splice(to, 0, movedSlide)
  nextMedia.splice(to, 0, movedMedia)
  const format = formatForMedia(nextMedia)

  return {
    ...draft,
    media: nextMedia,
    slides: nextSlides,
    format,
    aspect: defaultAspectForMedia(nextMedia, draft.aspect),
    slideCount: Math.max(1, nextMedia.length),
    headline: nextSlides[0]?.headline ?? '',
    opening: nextSlides[0]?.body ?? ''
  }
}

export const isSlideShowSource = (draft: Pick<WizardDraft, 'showSource' | 'slides'>, slideIndex: number): boolean => {
  const slide = draft.slides[slideIndex]

  if (slide !== undefined && typeof slide.showSource === 'boolean') {
    return slide.showSource
  }

  return draft.showSource
}

export const slideHiddenSlots = (slide: Pick<WizardSlide, 'hiddenSlots'> | undefined | null): SlotKey[] =>
  Array.isArray(slide?.hiddenSlots) ? slide.hiddenSlots : []

export const isSlideSlotEnabled = (slide: Pick<WizardSlide, 'hiddenSlots'> | undefined | null, key: SlotKey): boolean =>
  !slideHiddenSlots(slide).includes(key)

export const slideNewsSource = (
  draft: Pick<WizardDraft, 'newsSource' | 'slides'>,
  slideIndex: number,
  fallback?: string | null
): string | null => {
  const perSlide = draft.slides[slideIndex]?.source?.trim()

  if (perSlide) {
    return perSlide
  }

  const resolved = (fallback ?? draft.newsSource ?? '').trim()

  return resolved !== '' ? resolved : null
}

export const textStyleForPayload = (style: TextStyle): TextStyle => normalizeTextStyle(style)

/** Stable fingerprint of everything that changes the rendered slide. */
export const renderFingerprint = (
  draft: WizardDraft,
  newsSource: string | null,
  mediaUrls?: (string | null)[]
): string => {
  const input = JSON.stringify({
    templateId: draft.templateId,
    aspect: draft.aspect,
    format: draft.format,
    accountName: draft.accountName,
    headline: draft.headline,
    opening: draft.opening,
    category: draft.category,
    showCategory: draft.showCategory,
    caption: draft.caption,
    hashtags: draft.hashtags,
    newsSource,
    showSource: draft.showSource,
    creditInCaption: draft.creditInCaption,
    textStyle: draft.textStyle,
    media: draft.media.map((item, index) => ({
      url: mediaUrls?.[index] ?? item.url,
      kind: item.kind ?? 'image',
      coverUrl: item.coverUrl ?? null,
      framing: item.framing,
      clipStart: item.clipStart ?? null,
      clipEnd: item.clipEnd ?? null,
      keepAudio: item.keepAudio !== false
    })),
    slides: draft.slides.map((slide, index) => ({
      headline: slide.headline,
      body: slide.body,
      templateEnabled: isSlideTemplateEnabled(slide),
      showSource: isSlideShowSource(draft, index),
      source: slideNewsSource(draft, index, newsSource),
      hiddenSlots: slideHiddenSlots(slide)
    }))
  })

  let hash = 2166136261

  for (let index = 0; index < input.length; index += 1) {
    hash ^= input.charCodeAt(index)
    hash = Math.imul(hash, 16777619)
  }

  return (hash >>> 0).toString(16).padStart(8, '0')
}

/**
 * Save payload mirroring `StoreContentRequest`.
 *
 * Media uses mock asset URLs; a local upload preview is never sent as `media_url` because the file
 * is not uploaded in this stage.
 */
export const buildSavePayload = (
  draft: WizardDraft,
  newsSource: { source: string; url: string } | null
): WizardSavePayload => {
  const isCarousel = draft.format === 'Carousel'
  const text = (value: unknown): string => (typeof value === 'string' ? value : '')
  const slides = Array.isArray(draft.slides) ? draft.slides : []
  const totalSlides = Math.max(1, draft.media.length, slides.length)
  const resolvedSource = (newsSource?.source || draft.newsSource || '').trim() || null
  const resolvedUrl = (newsSource?.url || draft.newsUrl || '').trim() || null
  const slideShowSource = Array.from({ length: totalSlides }, (_, index) => isSlideShowSource(draft, index))
  const slideSources = Array.from({ length: totalSlides }, (_, index) => slides[index]?.source?.trim() || null)
  const anyShowSource = slideShowSource.some(Boolean)
  const lines = creditLines({
    showSource: draft.creditInCaption,
    newsSource: resolvedSource
  })
  const caption = draft.creditInCaption
    ? appendCreditLines(text(draft.caption), lines)
    : text(draft.caption)
  const cover = draft.media[0]
  const coverUrl = cover ? (cover.publicUrl ?? cover.url) : null

  return {
    title: text(draft.title),
    content_type: draft.format,
    aspect: draft.aspect,
    headline: text(draft.headline).trim() !== '' ? text(draft.headline) : text(draft.title),
    caption,
    hashtags: parseHashtags(text(draft.hashtags)),
    media_url: coverUrl,
    news_source: resolvedSource,
    news_url: resolvedUrl,
    text_style: textStyleForPayload(draft.textStyle),
    image_style: draft.imageStyle,
    supporting_text: text(draft.opening) || null,
    cover_category: text(draft.category) || null,
    show_category: draft.showCategory !== false,
    cover_handle: accountHandleForPayload(text(draft.accountName)),
    photo_credit: null,
    show_source: anyShowSource,
    slide_show_source: slideShowSource,
    slide_sources: slideSources,
    credit_in_caption: draft.creditInCaption,
    slide_headlines: isCarousel ? slides.map((slide, index) => (index === 0 ? text(draft.headline) : text(slide.headline))) : [],
    slide_bodies: isCarousel ? slides.map((slide, index) => (index === 0 ? text(draft.opening) : text(slide.body))) : [],
    slide_media_urls: draft.media.map((media) => media.publicUrl ?? media.url),
    slide_framings: draft.media.map((media) => media.framing),
    slide_media_types: draft.media.map((media) => media.kind ?? 'image'),
    slide_clips: draft.media.map((media) =>
      media.kind === 'video' ? { start: media.clipStart ?? 0, end: media.clipEnd ?? media.duration ?? 0 } : null
    ),
    slide_audio: draft.media.map((media) => (media.kind === 'video' ? media.keepAudio !== false : null)),
    slide_covers: draft.media.map((media) =>
      media.kind === 'video' && media.coverUrl && (media.coverUrl.startsWith('https://') || media.coverUrl.startsWith('/storage/'))
        ? media.coverUrl
        : null
    ),
    slide_cover_selected: draft.media.map((media) =>
      media.kind === 'video' ? media.coverSelected === true : null
    ),
    slide_template_enabled: slides.map((slide) => isSlideTemplateEnabled(slide)),
    slide_hidden_slots: slides.map((slide) => slideHiddenSlots(slide)),
    draft_ready: true
  }
}

export const aspectScaleFor = (aspect: WizardAspect): number => (aspect === '1/1' ? 0.85 : 1)

/** Today as `yyyy-mm-dd` in the operator's own time zone; a schedule cannot start in the past. */
export const todayIsoDate = (): string => {
  const now = new Date()

  return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`
}
