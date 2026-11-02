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
  drafts: Content[]
  published: PublishedRow[]
}

/** Flat row for the shared grid: three tab sources, one grid. */
export type GridRow = {
  id: number
  title: string
  imageUrl: string | null
  stateLabel: string
  time: string
  meta: string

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

  for (const [contentId, group] of groups) {
    const content = contentsById.get(contentId)

    if (content) {
      const publication = representative(group)

      published.push({
        content,
        publication,
        account: accountsById.get(publication.account_id) ?? null
      })
    }
  }

  const drafts = contents.filter((content) => !groups.has(content.id))

  published.sort(
    (left, right) =>
      byUpdatedAtDesc(left.publication.updated_at, right.publication.updated_at) ||
      right.publication.id - left.publication.id
  )
  drafts.sort((left, right) => byUpdatedAtDesc(left.updated_at, right.updated_at) || right.id - left.id)

  return { drafts, published }
}

export const findPublicationRow = (
  grid: PublicationGrid,
  id: string
): { content: Content; publication: Publication | null } | null => {
  const draft = grid.drafts.find((content) => String(content.id) === id)

  if (draft) {
    return { content: draft, publication: null }
  }

  const row = grid.published.find((entry) => String(entry.content.id) === id)

  return row ? { content: row.content, publication: row.publication } : null
}
