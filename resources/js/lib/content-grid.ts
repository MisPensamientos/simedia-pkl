import type { Platform } from '@/configs/platforms'
import { relativeTime } from '@/lib/relative-time'
import type {
  Content,
  InstagramAccount,
  Publication,
  PublicationState
} from '@/types/narvia-types'

/** One published row: the content, its representative publication, and that publication's account. */
export type PublishedRow = {
  content: Content
  publication: Publication
  account: InstagramAccount | null
}

export type PublicationGrid = {
  /** Every content with status `Draft`, including cancelled, failed, or pending schedules. */
  drafts: Content[]
  /** Every content with status `Published`, paired with its representative publication. */
  published: PublishedRow[]
  /** Representative publication for any content that has at least one attempt (including Drafts). */
  publicationsByContent: Map<number, PublishedRow>
}

/** Flat row for the shared grid: three tab sources, one grid. */
export type GridRow = {
  id: number
  title: string
  imageUrl: string | null
  /**
   * The content the tile draws as its post. The grid renders it through `ContentPreview`, so a
   * published card shows the same template the detail dialog does instead of the source photo.
   */
  content?: Content
  stateLabel: string
  time: string
  meta: string

  /** The platform whose icon the tile shows beside `meta`; omitted where `meta` is not an account. */
  platform?: Platform['value']

  /** Slides in the post, so the card can mark a carousel without opening it. */
  slideCount?: number

  /** Present only on the Analytics grid: the counts the tile reveals on hover. */
  stats?: { likes: number; comments: number; views: number }
}

export const STATE_LABEL: Record<PublicationState, string> = {
  PUBLISHED: 'Published',
  PENDING: 'Pending',
  SUBMITTING: 'Sending',
  FAILED: 'Failed',
  UNKNOWN: 'Unknown',
  CANCELLED: 'Cancelled'
}

/**
 * When a post went out.
 *
 * `published_at` first: a scheduled post's attempt row is created at scheduling time, so reading the
 * attempt first would put a post scheduled three weeks early three weeks early in every date-bounded
 * view. The fallbacks cover the rows written before this column existed.
 *
 * One definition because the Dashboard's activity bars, its recent list, and the Analytics window
 * must all agree on which day a post belongs to.
 */
export const publishedAt = (publication: Publication): string | null =>
  publication.published_at ?? publication.latest_attempt?.at ?? publication.updated_at

/** The shared published-card rows for Content and Dashboard. */
export const publishedGridRows = (rows: PublishedRow[]): GridRow[] =>
  rows.map((row) => {
    const at = publishedAt(row.publication)

    return {
      id: row.content.id,
      title: row.content.title,
      imageUrl: row.content.media_url ?? row.content.targets?.[0]?.preview_url ?? null,
      content: row.content,
      stateLabel: STATE_LABEL[row.publication.state],
      time: at === null ? '' : relativeTime(at),
      meta: row.account?.handle ?? 'Unassigned',
      platform: 'instagram',
      slideCount: slideUrls(row.content).length
    }
  })

/** Trailing empty slots are padding, not slides; a gap in the middle keeps its position. */
const untilLastFilled = (urls: (string | null)[]): (string | null)[] => {
  const kept = [...urls]

  while (kept.length > 0 && (kept[kept.length - 1] === null || kept[kept.length - 1] === '')) {
    kept.pop()
  }

  return kept
}

/**
 * The pictures the carousel shows: the target's frozen media list when it has one, otherwise the
 * slides on the text version the draft was written with, otherwise the single cover.
 *
 * A draft the wizard saved has no target media yet, so reading the target alone made every draft
 * carousel look like one slide — no badge, no slides in the dialog. One definition, because the
 * badge on the card, the slides in the dialog, the preview inside each slide, and the edit hand-off
 * must all agree.
 */
export const slideUrls = (content: Content): (string | null)[] => {
  const targetSlides = untilLastFilled(content.targets?.[0]?.media_urls ?? [])
  const version =
    content.versions?.find((entry) => entry.id === content.selected_version_id) ?? content.versions?.[0]
  const versionSlides = untilLastFilled(version?.slide_media_urls ?? [])

  // An image batch fills the selected version slide by slide; the target's media list can still be
  // the one-cover seed from Sentiment. The longer list is the one that contains the drawn slides.
  if (versionSlides.length > targetSlides.length) {
    return versionSlides
  }

  if (targetSlides.length > 0) {
    return targetSlides
  }

  return versionSlides.length > 0 ? versionSlides : content.media_url ? [content.media_url] : []
}

/**
 * Group by content so a retry never adds a second row: a content shows its publication once.
 *
 * ISO timestamps sort correctly as plain strings, so `localeCompare` stands in for date parsing.
 */
const representative = (group: Publication[]): Publication =>
  group.find((publication) => publication.state === 'PUBLISHED') ??
  group.reduce((latest, publication) =>
    (publication.updated_at ?? '').localeCompare(latest.updated_at ?? '') > 0 ? publication : latest
  )

const byUpdatedAtDesc = (left: string | null, right: string | null): number =>
  (right ?? '').localeCompare(left ?? '')

export const buildPublicationGrid = (
  contents: Content[],
  publications: Publication[],
  accounts: InstagramAccount[]
): PublicationGrid => {
  const accountsById = new Map(accounts.map((account) => [account.id, account]))
  const contentsById = new Map(contents.map((content) => [content.id, content]))
  const groups = new Map<number, Publication[]>()

  for (const publication of publications) {
    const group = groups.get(publication.content_id)

    if (group) {
      group.push(publication)
    } else {
      groups.set(publication.content_id, [publication])
    }
  }

  const published: PublishedRow[] = []
  const publicationsByContent = new Map<number, PublishedRow>()

  for (const [contentId, group] of groups) {
    const content = contentsById.get(contentId)

    if (content) {
      const publication = representative(group)
      const row: PublishedRow = {
        content,
        publication,
        account: accountsById.get(publication.account_id) ?? null
      }

      publicationsByContent.set(contentId, row)

      if (content.status === 'Published') {
        published.push(row)
      }
    }
  }

  const drafts = contents.filter((content) => content.status === 'Draft')

  published.sort(
    (left, right) =>
      byUpdatedAtDesc(left.publication.updated_at, right.publication.updated_at) ||
      right.publication.id - left.publication.id
  )
  drafts.sort((left, right) => byUpdatedAtDesc(left.updated_at, right.updated_at) || right.id - left.id)

  return { drafts, published, publicationsByContent }
}

export const findPublicationRow = (
  grid: PublicationGrid,
  id: string
): { content: Content; publication: Publication | null } | null => {
  const draft = grid.drafts.find((content) => String(content.id) === id)

  if (draft) {
    return { content: draft, publication: grid.publicationsByContent.get(draft.id)?.publication ?? null }
  }

  const row = grid.published.find((entry) => String(entry.content.id) === id)

  return row ? { content: row.content, publication: row.publication } : null
}
