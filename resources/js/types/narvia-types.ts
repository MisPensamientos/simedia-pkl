/**
 * Data shapes that follow the API contract in `docs/architecture.md` and the backend resource
 * shapes. Field names stay as the API spells them so integration only swaps the data source.
 *
 * Wizard-only state lives in `types/wizard.ts`; the template layout key keeps its historical
 * `narvia-default` value because it is a contract value, not a brand name.
 */

import type { SlotKey } from '@/types/template-config'

export type ContentStatus = 'Draft' | 'Published'

export type ContentType = 'Reels' | 'Single Image' | 'Carousel' | 'Story'

export type ContentAspect = '4/5' | '1/1' | '9/16'

export type VersionSource = 'User' | 'AI'

export type PublicationState = 'PENDING' | 'SUBMITTING' | 'PUBLISHED' | 'FAILED' | 'UNKNOWN' | 'CANCELLED'

export type AccountStatus = 'connected' | 'disconnected' | 'error'

export type ContentVersion = {
  id: number
  label: string
  source: VersionSource
  headline: string
  caption: string
  hashtags: string[]
  user_edited: boolean
  created_at: string | null
  /**
   * Optional elements, sent only when this version actually set them. Absent means "not managed by
   * this version", which is why every one is optional rather than defaulted.
   */
  supporting_text?: string | null
  cover_category?: string | null
  show_category?: boolean
  cover_handle?: string | null
  photo_credit?: string | null
  show_source?: boolean
  slide_show_source?: (boolean | null)[] | null
  slide_sources?: (string | null)[] | null
  credit_in_caption?: boolean
  slide_headlines?: string[]
  slide_bodies?: string[]
  slide_visual_briefs?: string[]
  slide_media_urls?: (string | null)[]
  slide_framings?: (Record<string, unknown> | null)[] | null
  slide_media_types?: ('image' | 'video')[]
  slide_clips?: ({ start: number; end: number } | null)[]
  slide_audio?: (boolean | null)[]
  slide_covers?: (string | null)[]
  slide_cover_selected?: (boolean | null)[]
  slide_template_overlays?: (string | null)[]
  slide_template_enabled?: (boolean | null)[] | null
  slide_hidden_slots?: (SlotKey[] | null)[] | null
}

export type ContentTarget = {
  account_id: string
  template_id: string | null
  media_urls: string[]
  rendered_media_urls: string[]
  rendered_fingerprint: string | null
  rendered_video_urls: (string | null)[]
  rendered_video_fingerprints: (string | null)[]
  preview_url: string | null
}

export type Content = {
  id: number
  owner_id: string
  title: string
  content_type: ContentType
  aspect: ContentAspect
  status: ContentStatus
  media_url: string | null
  news_source: string | null
  news_url: string | null
  text_style: { cover_title: number; cover_opening: number; slide_title: number; slide_body: number; cta_text: number } | null
  image_style: string | null
  draft_ready: boolean
  selected_version_id: number | null
  versions?: ContentVersion[]
  targets?: ContentTarget[]
  created_at: string | null
  updated_at: string | null
}

export type InstagramAccount = {
  id: string
  owner_id: string
  handle: string
  username: string | null

  /** Account location, shown as a small label in the account picker. */
  location?: string | null

  /** The design the account publishes with, chosen in its setup; a new draft starts from it. */
  template_id?: string | null

  /** The destination platform; the Content filter narrows by it. */
  platform?: string
  profile_picture_url: string | null
  ig_user_id: string | null
  connected: boolean
  status: AccountStatus
  external_status: string | null
  connected_at: string | null
  last_verified_at: string | null
  last_error: string | null
  capabilities: {
    authorization: boolean
    publication: boolean
    reconciliation: boolean
    analytics: boolean
  }
}

export type PublicationAttempt = {
  id: number
  state: PublicationState
  at: string | null
  detail: string
  external_container_id: string | null
  external_post_id: string | null
  publication_url: string | null
}

export type Publication = {
  id: number
  content_id: number
  account_id: string
  state: PublicationState
  scheduled_at_utc: string | null
  /** When the post actually went out; null until it publishes. */
  published_at?: string | null
  mode: string
  attempts_count: number
  latest_attempt: PublicationAttempt | null
  publication_url: string | null
  external_post_id: string | null
  created_at: string | null
  updated_at: string | null
}

export type DashboardSummary = {
  counts: {
    connected_accounts: number
    total_accounts: number
    published_publications: number
    in_process_contents: number
    needs_attention_publications: number
    content_breakdown: {
      published: number
      failed: number
      draft: number
    }
  }
  publication_activity: { date: string; published: number; failed: number }[]
  accounts: InstagramAccount[]
  recent_publications: {
    publication: Publication
    content: Content
    account: InstagramAccount | null
  }[]
}

export type PageMeta = {
  current_page: number
  last_page: number
  per_page: number
  total: number
  from: number | null
  to: number | null
}

/** One scraped article, the shape the news refresh writes into `news_items`. */
export type NewsItem = {
  id: number
  title: string
  source: string
  url: string
  publishedAt: string
  summary: string
  sentiment?: 'positive' | 'negative' | null
  sentimentReason?: string | null
  /** One picture, not a list: a publisher's article meta carries a single hero image. */
  imageUrl: string | null
  locationId: string | null
  category: string | null
  isBreaking: boolean
  /** Which edition the story belongs to; the source picker filters on it. */
  scope: 'national' | 'local'
}

/** A post already published by one of the operator's accounts, used as a reference. */
/** One scraped reference post, as `InstagramPostResource` sends it. */
export type InstagramPost = {
  id: number
  short_code: string
  handle: string | null
  type: 'Single Image' | 'Carousel' | 'Reels'
  slide_count: number
  headline: string
  opening: string
  caption: string
  hashtags: string[]
  likes: number
  comments: number
  image_urls: string[]
  video_url?: string | null
  preview_urls: string[]
  /** Classifier verdict; null for rows written before the column existed. */
  usable: boolean | null
  published_at: string | null
  /** The province the post was scraped for; the picker filters on it. */
  location: string
}

/** One province the account setup wizard offers, grouped by island in the picker. */
export type Province = {
  id: string
  name: string
  island: string
}

import type { CustomTemplateConfig } from '@/types/template-config'

export type TemplateLayout = 'narvia-default' | 'instadeck-card' | 'custom-overlay'

/**
 * What stands in for a photo when a template is previewed without one.
 *
 * `synthetic` is the only kind on purpose: the preview draws a gradient in code and labels it, so
 * nobody mistakes a placeholder for a real photograph. A template that later ships a real sample
 * image would add a second kind here rather than pretend the gradient is one.
 */
export type TemplateBackdrop = {
  kind: 'synthetic'
  /** Shown on the canvas, in small caps, so the preview states what it is. */
  label: string
  /** A CSS background value; the canvas draws it behind the copy. */
  gradient: string
}

export type NarviaTemplate = {
  id: string
  name: string
  description: string
  contentType: 'Single Image' | 'Carousel'
  layout: TemplateLayout
  /** The colour the canvas uses for the news label, the footer frame, and the CTA. */
  accent: string
  /** The label pill's background; darker than the accent so the ink stays readable. */
  tagBackground: string
  /** The footer band's background, usually the accent at low opacity over the photo. */
  footerBackground: string
  /** The substitute picture a preview uses when there is no photo to show. */
  backdrop: TemplateBackdrop
  customConfig?: CustomTemplateConfig | null
}

/** Progress of one AI text request, as the server reports it. */
export type AiGenerationStatus = 'pending' | 'processing' | 'completed' | 'failed'

/** What the model returned, with the same names the text version uses. */
export type ContentGenerationOutput = {
  headline: string
  caption: string
  hashtags: string[]
  supporting_text: string | null
  cover_category: string | null
  slide_headlines: string[] | null
  slide_bodies: string[] | null
  slide_visual_briefs?: string[] | null
}

export type ContentGeneration = {
  id: number
  status: AiGenerationStatus
  scope: 'all' | 'slides' | 'caption'
  version_id: number | null
  output: ContentGenerationOutput | null
  error: string | null
  created_at: string | null
  updated_at: string | null
}

export type ImageGenerationImage = {
  id: number
  slide_index: number
  status: 'pending' | 'processing' | 'completed' | 'failed'
  url: string | null
  width: number | null
  height: number | null
  error: string | null
  duration_ms: number | null
}

export type ImageGenerationBatch = {
  id: number
  content_id: number
  version_id: number | null
  status: 'pending' | 'processing' | 'waiting' | 'completed' | 'partial' | 'failed'
  total_count: number
  generated_count: number
  error: string | null
  items: ImageGenerationImage[]
}

/** One day of the chart series; `date` is `yyyy-mm-dd` so string sorting is chronological. */
export type MetricPoint = {
  date: string
  likes: number
  comments: number
  views: number
}

/** Totals for one published post, keyed by the content id the grid already uses. */
export type PostMetric = {
  content_id: number
  likes: number
  comments: number
  views: number
}

/** Account-level profile snapshot & 30-day insights synced from Instagram Graph API. */
export type AccountInsightsSummary = {
  period_days?: number
  views?: number
  reach?: number
  likes?: number
  comments?: number
  shares?: number
  saves?: number
  total_interactions?: number
  accounts_engaged?: number
}

export type AccountInsightsStats = {
  followers_count: number | null
  follows_count: number | null
  media_count: number | null
  insights_synced_at: string | null
  insights_summary: AccountInsightsSummary | null
}

/** An organic Instagram post published outside simedia, synced via INSTAGRAM_GET_IG_USER_MEDIA. */
export type ExternalInstagramMedia = {
  id: number
  account_id: string
  external_media_id: string
  media_type: string
  media_product_type: string | null
  caption: string | null
  media_url: string | null
  thumbnail_url: string | null
  permalink: string | null
  published_at: string | null
  views: number
  reach: number
  likes: number
  comments: number
  shares: number
  saved: number
}
