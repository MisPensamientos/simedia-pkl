/**
 * Wizard state types for the Create flow.
 *
 * Kept separate from the API contract types because these shapes exist only while the operator is
 * composing a draft. The save payload at the bottom mirrors `StoreContentRequest` field names, so the
 * mapping to a real endpoint stays a single function.
 */

import type { SlotKey } from '@/types/template-config'

export type ReferenceKind = 'news' | 'instagram' | 'url'

export type WizardSourceMode = 'news' | 'instagram' | 'manual'

export type ScrapedMediaItem = {
  type: 'image' | 'video'
  url: string
  coverUrl: string | null
}

export type ScrapedReference = {
  id: string
  title: string
  summary: string
  source: string
  url: string
  imageUrl: string | null
  imageUrls?: string[]
  videoUrl?: string | null
  mediaItems?: ScrapedMediaItem[]
  publishedAt: string | null
  platform: string
}

/** Where the operator chose to start the draft; `null` means from scratch. */
export type WizardReference =
  | { kind: 'news' | 'instagram'; id: string }
  | { kind: 'url'; id: string; scraped: ScrapedReference }
  | null

export type WizardStep = 0 | 1 | 2

/** Publication step choices: publish at a date and time, or save the post as a draft. */
export type WizardSchedule = {
  enabled: boolean

  /** `yyyy-mm-dd` from the native date field, empty until the operator picks one. */
  date: string

  /** `HH:mm` from the native time field, empty until the operator picks one. */
  time: string
}

/** What the last step asked for: keep a draft, schedule it, or publish it now. */
export type WizardSubmission = {
  action: 'draft' | 'schedule' | 'publish'

  /** Local `yyyy-mm-ddTHH:mm`, set only for the schedule action. */
  scheduledAt: string | null
}

export type MediaFit = 'contain' | 'cover'

export type MediaFraming = {
  fit: MediaFit
  x: number
  y: number
  zoom: number
}

export type WizardMedia = {
  id: string
  name: string
  size: number
  mime: string

  /** Local object URL for an upload, or a mock asset URL for news, Instagram, and AI images. */
  url: string
  /** Absolute https URL for the save payload; `url` may be a same-origin preview path. */
  publicUrl?: string
  source: 'upload' | 'news' | 'instagram' | 'ai'
  framing: MediaFraming
  /** A video is a Reel; images keep the existing formats. */
  kind?: 'image' | 'video'
  /** The original file of an upload, so a video is sent as bytes rather than converted to JPEG. */
  file?: File
  /** The first frame used behind the Reel cover. */
  coverUrl?: string
  /** Source length in seconds, measured by the player before the clip is saved. */
  duration?: number
  /** Selected clip, in seconds; only video media carry these. */
  clipStart?: number
  clipEnd?: number
  /** Whether the source audio is kept; defaults to true. */
  keepAudio?: boolean
  /** Source-video second chosen as the cover frame. */
  coverFrameTime?: number
  /** True only after the operator chooses a cover frame or uploads one. */
  coverSelected?: boolean
}

export type WizardSlide = {
  id: string
  mediaId: string | null
  headline: string
  body: string
  framing: MediaFraming
  /** False publishes the raw media without the template overlay. */
  templateEnabled?: boolean
  /** Per-slide toggle for showing the source badge. */
  showSource?: boolean
  /** Optional per-slide source label (e.g. from URL media scrape); falls back to draft.newsSource. */
  source?: string | null
  /** Template slots explicitly hidden on this slide (e.g. headline, opening, handle). */
  hiddenSlots?: SlotKey[]
}

export type WizardVersion = {
  id: string
  label: string
  source: 'User' | 'AI'
  headline: string
  opening: string
  caption: string
  hashtags: string[]
  slideHeadlines: string[]
  slideBodies: string[]
  userEdited: boolean
  createdAt: string
}

export type WizardFormat = 'Single Image' | 'Carousel' | 'Reels'

export type WizardAspect = '1/1' | '4/5' | '9/16'

export type TextStyleKey = 'cover_title' | 'cover_opening' | 'slide_title' | 'slide_body' | 'cta_text'

export type TextStyle = Record<TextStyleKey, number>

export type WizardDraft = {
  sourceMode: WizardSourceMode
  newsId: string | null
  /** Source carried by an existing draft even when its article is no longer in the picker. */
  newsSource: string
  newsUrl: string
  renderedMediaUrls: string[]
  renderedFingerprint: string
  accountName: string
  title: string
  category: string
  showCategory: boolean
  format: WizardFormat
  aspect: WizardAspect
  slideCount: number
  media: WizardMedia[]
  slides: WizardSlide[]
  templateId: string | null
  textStyle: TextStyle
  versions: WizardVersion[]
  selectedVersionId: string | null
  headline: string
  opening: string
  caption: string
  hashtags: string
  photoCredit: string
  showSource: boolean
  creditInCaption: boolean
  imageStyle: string | null
  schedule: WizardSchedule
}

export type WizardSavePayload = {
  title: string
  content_type: WizardFormat
  aspect: WizardAspect
  headline: string
  caption: string
  hashtags: string[]
  media_url: string | null
  news_source: string | null
  news_url: string | null
  text_style: TextStyle
  image_style: string | null
  supporting_text: string | null
  cover_category: string | null
  show_category: boolean
  cover_handle: string | null
  photo_credit: string | null
  show_source: boolean
  slide_show_source: boolean[]
  slide_sources: (string | null)[]
  credit_in_caption: boolean
  slide_headlines: string[]
  slide_bodies: string[]
  slide_media_urls: string[]
  slide_framings: MediaFraming[]
  slide_media_types: ('image' | 'video')[]
  slide_clips: ({ start: number; end: number } | null)[]
  slide_audio: (boolean | null)[]
  slide_covers: (string | null)[]
  slide_cover_selected: (boolean | null)[]
  slide_template_enabled: boolean[]
  slide_hidden_slots: SlotKey[][]
  draft_ready: true
}
