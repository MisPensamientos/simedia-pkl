/**
 * Sample content and publication rows for the Content library.
 *
 * Every value is fictional and neutral, and every image is a local asset under `public/mock/`.
 * Content carries no caption of its own: the card and the dialog read it from the selected version.
 *
 * shortcut: publication rows have no URL yet — the real API returns one, and the dialog shows the
 * link action only when it arrives.
 */

import type {
  Content,
  ContentAspect,
  ContentType,
  Publication,
  PublicationState
} from '@/types/narvia-types'
import { MOCK_ACCOUNTS } from '@/mock/wizard'

/** Content and its publication share an account: sample rows cycle through the four accounts. */
const accountFor = (contentId: number): string => MOCK_ACCOUNTS[(contentId - 1) % MOCK_ACCOUNTS.length].id

const twoDaysBefore = (iso: string): string =>
  new Date(new Date(iso).getTime() - 2 * 24 * 60 * 60 * 1000).toISOString()

const content = (
  id: number,
  title: string,
  contentType: ContentType,
  aspect: ContentAspect,
  images: string[],
  updatedAt: string,
  newsSource: string | null = null
): Omit<Content, 'status'> => ({
  id,
  owner_id: 'owner-mock',
  title,
  content_type: contentType,
  aspect,
  media_url: images[0] ?? null,
  news_source: newsSource,
  news_url: null,
  text_style: null,
  image_style: 'photo',
  draft_ready: true,
  selected_version_id: 1,
  versions: [
    {
      id: 1,
      label: 'Starting version',
      source: 'User',
      headline: title,
      caption: `A sample caption for "${title}".`,
      hashtags: ['#sample', '#simedia'],
      user_edited: false,
      created_at: updatedAt
    }
  ],
  targets: [
    {
      account_id: accountFor(id),
      template_id: contentType === 'Carousel' ? 'simedia-carousel-newsroom' : 'simedia-single-portal',
      media_urls: images,
      preview_url: images[0] ?? null
    }
  ],
  created_at: twoDaysBefore(updatedAt),
  updated_at: updatedAt
})

export const MOCK_CONTENTS: Content[] = [
  {
    ...content(1, 'Harbour market at first light', 'Carousel', '4/5', ['/mock/news-1-a.svg', '/mock/news-1-b.svg'], '2026-10-31T09:10:00Z', 'Sample Newsroom'),
    status: 'Draft'
  },
  {
    ...content(2, 'Five bus routes, one map', 'Single Image', '1/1', ['/mock/news-2-a.svg'], '2026-10-30T04:25:00Z', 'Sample Newsroom'),
    status: 'Draft'
  },
  {
    ...content(3, 'What the tide leaves behind', 'Carousel', '4/5', ['/mock/news-3-a.svg', '/mock/news-3-b.svg', '/mock/news-3-c.svg'], '2026-10-29T02:40:00Z', 'Sample Newsroom'),
    status: 'Draft'
  },
  {
    ...content(4, 'Drip irrigation on dry land', 'Single Image', '4/5', ['/mock/news-5-a.svg'], '2026-10-27T11:05:00Z'),
    status: 'Draft'
  },
  {
    ...content(5, 'City bus service extends to five more districts', 'Single Image', '4/5', ['/mock/news-1-b.svg'], '2026-11-01T01:30:00Z'),
    status: 'Published'
  },
  {
    ...content(6, 'The waste bank in numbers', 'Carousel', '4/5', ['/mock/news-4-a.svg', '/mock/ai-2.svg'], '2026-10-31T06:00:00Z'),
    status: 'Published'
  },
  {
    ...content(7, 'A morning at the harbour market', 'Carousel', '4/5', ['/mock/news-6-a.svg', '/mock/ai-3.svg'], '2026-10-30T08:15:00Z'),
    status: 'Published'
  },
  {
    ...content(8, 'One pan, three dinners', 'Single Image', '1/1', ['/mock/ai-1.svg'], '2026-10-29T05:45:00Z'),
    status: 'Published'
  },
  {
    ...content(9, 'Literacy week with a mobile library', 'Carousel', '4/5', ['/mock/news-3-b.svg', '/mock/news-5-b.svg'], '2026-10-28T03:20:00Z'),
    status: 'Published'
  },
  {
    ...content(10, 'Waste sorting grew this term', 'Single Image', '4/5', ['/mock/news-4-a.svg'], '2026-10-26T07:00:00Z'),
    status: 'Draft'
  },
  {
    ...content(11, 'Cold storage keeps the catch fresh', 'Carousel', '4/5', ['/mock/news-6-a.svg', '/mock/news-2-a.svg'], '2026-10-27T04:10:00Z', 'Sample Newsroom'),
    status: 'Published'
  },
  {
    ...content(12, 'A classroom under the mango tree', 'Single Image', '4/5', ['/mock/news-5-b.svg'], '2026-10-26T06:35:00Z', 'Sample Newsroom'),
    status: 'Published'
  },
  {
    ...content(13, 'Street lights come back on', 'Single Image', '1/1', ['/mock/ai-3.svg'], '2026-10-25T02:15:00Z'),
    status: 'Published'
  },
  {
    ...content(14, 'Two wells for the dry season', 'Carousel', '4/5', ['/mock/news-1-a.svg', '/mock/news-4-a.svg'], '2026-10-24T08:50:00Z', 'Sample Newsroom'),
    status: 'Published'
  },
  {
    ...content(15, 'The repair shop opens on Saturdays', 'Single Image', '4/5', ['/mock/news-2-a.svg'], '2026-10-23T03:05:00Z'),
    status: 'Published'
  },
  {
    ...content(16, 'Flood maps for the lower district', 'Carousel', '4/5', ['/mock/news-3-c.svg', '/mock/ai-2.svg'], '2026-10-22T05:25:00Z', 'Sample Newsroom'),
    status: 'Published'
  },
  {
    ...content(17, 'Sewing class turns old sails into bags', 'Single Image', '1/1', ['/mock/ai-1.svg'], '2026-10-21T07:40:00Z'),
    status: 'Published'
  },
  {
    ...content(18, 'A week of rain, in pictures', 'Carousel', '4/5', ['/mock/news-3-a.svg', '/mock/news-1-b.svg'], '2026-10-25T09:30:00Z', 'Sample Newsroom'),
    status: 'Draft'
  },
  {
    ...content(19, 'The mobile clinic route', 'Single Image', '1/1', ['/mock/news-4-a.svg'], '2026-10-24T06:15:00Z'),
    status: 'Draft'
  },
  {
    ...content(20, 'Bicycles for the morning school run', 'Single Image', '4/5', ['/mock/news-6-a.svg'], '2026-10-23T10:45:00Z'),
    status: 'Draft'
  }
]

/**
 * One publication row per published content, plus an older failed attempt for content 5.
 *
 * The state is passed once per row and fills both the row and its latest attempt, so a row can
 * never claim a state its attempt does not have.
 */
const publication = (
  id: number,
  contentId: number,
  attempt: { state: PublicationState; at: string; detail: string },
  updatedAt: string
): Publication => {
  const created = MOCK_CONTENTS.find((row) => row.id === contentId)?.created_at ?? updatedAt

  return {
    id,
    content_id: contentId,
    account_id: accountFor(contentId),
    state: attempt.state,
    scheduled_at_utc: null,
    mode: 'Manual',
    attempts_count: 1,
    latest_attempt: {
      id: 1,
      state: attempt.state,
      at: attempt.at,
      detail: attempt.detail,
      external_container_id: 'mock-container',
      external_post_id: `mock-post-${id}`,
      publication_url: null
    },
    publication_url: null,
    external_post_id: `mock-post-${id}`,
    created_at: created,
    updated_at: updatedAt
  }
}

export const MOCK_PUBLICATIONS: Publication[] = [
  publication(1, 5, { state: 'PUBLISHED', at: '2026-11-01T01:30:00Z', detail: 'Attempt 1' }, '2026-11-01T01:30:00Z'),
  publication(2, 6, { state: 'PUBLISHED', at: '2026-10-31T06:00:00Z', detail: 'Attempt 1' }, '2026-10-31T06:00:00Z'),
  publication(3, 7, { state: 'PUBLISHED', at: '2026-10-30T08:15:00Z', detail: 'Attempt 1' }, '2026-10-30T08:15:00Z'),
  publication(4, 8, { state: 'PUBLISHED', at: '2026-10-29T05:45:00Z', detail: 'Attempt 1' }, '2026-10-29T05:45:00Z'),
  publication(5, 9, { state: 'PUBLISHED', at: '2026-10-28T03:20:00Z', detail: 'Attempt 1' }, '2026-10-28T03:20:00Z'),
  publication(6, 5, { state: 'FAILED', at: '2026-10-31T22:00:00Z', detail: 'The media was not reachable.' }, '2026-10-31T22:00:00Z'),
  publication(7, 11, { state: 'PUBLISHED', at: '2026-10-27T04:10:00Z', detail: 'Attempt 1' }, '2026-10-27T04:10:00Z'),
  publication(8, 12, { state: 'PUBLISHED', at: '2026-10-26T06:35:00Z', detail: 'Attempt 1' }, '2026-10-26T06:35:00Z'),
  publication(9, 13, { state: 'PUBLISHED', at: '2026-10-25T02:15:00Z', detail: 'Attempt 1' }, '2026-10-25T02:15:00Z'),
  publication(10, 14, { state: 'PUBLISHED', at: '2026-10-24T08:50:00Z', detail: 'Attempt 1' }, '2026-10-24T08:50:00Z'),
  publication(11, 15, { state: 'PUBLISHED', at: '2026-10-23T03:05:00Z', detail: 'Attempt 1' }, '2026-10-23T03:05:00Z'),
  publication(12, 16, { state: 'PUBLISHED', at: '2026-10-22T05:25:00Z', detail: 'Attempt 1' }, '2026-10-22T05:25:00Z'),
  publication(13, 17, { state: 'PUBLISHED', at: '2026-10-21T07:40:00Z', detail: 'Attempt 1' }, '2026-10-21T07:40:00Z')
]

console.assert(
  MOCK_PUBLICATIONS.every((row) => MOCK_CONTENTS.some((content) => content.id === row.content_id)),
  'Every publication points at a sample content'
)
console.assert(
  MOCK_CONTENTS.filter((content) => content.status === 'Published').every((content) =>
    MOCK_PUBLICATIONS.some((row) => row.content_id === content.id)
  ),
  'Every published content has a publication row'
)
