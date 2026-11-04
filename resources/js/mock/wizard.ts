/**
 * Sample data for the Create wizard: news, templates, AI versions, and AI images.
 *
 * Every value is fictional and neutral. Images point at local SVGs under `public/mock/`; nothing is
 * hotlinked from a publisher.
 */

import type { InstagramAccount, InstagramPost, NarviaTemplate, NewsItem } from '@/types/narvia-types'
import type { WizardDraft, WizardReference, WizardVersion } from '@/types/wizard'
import {
  DEFAULT_FRAMING,
  carouselSlideCount,
  formatForMediaCount,
  slidesFor
} from '@/lib/wizard'

export const MOCK_NEWS: NewsItem[] = [
  {
    id: 1,
    title: 'City bus service extends to five more districts',
    source: 'Sample Newsroom',
    url: 'https://example.invalid/news/bus-service',
    publishedAt: '2026-10-28T02:15:00Z',
    summary: 'The expanded routes add five districts and target full operation by the start of next quarter.',
    imageUrl: '/mock/news-1-a.svg',
    locationId: null,
    category: 'National',
    isBreaking: false,
    scope: 'national'
  },
  {
    id: 2,
    title: 'Local fishers co-op starts digital catch records',
    source: 'Sample Newsroom',
    url: 'https://example.invalid/news/fishers-coop',
    publishedAt: '2026-10-27T07:40:00Z',
    summary: 'Digital records make catch tracing and member payouts easier to follow.',
    imageUrl: '/mock/news-2-a.svg',
    locationId: 'loc-news-2',
    category: 'Local',
    isBreaking: false,
    scope: 'local'
  },
  {
    id: 3,
    title: 'High school runs a literacy week with a mobile library',
    source: 'Sample Newsroom',
    url: 'https://example.invalid/news/literacy-week',
    publishedAt: '2026-10-27T01:05:00Z',
    summary: 'The week brings a mobile library and writing workshops to students.',
    imageUrl: '/mock/news-3-a.svg',
    locationId: 'loc-news-3',
    category: 'Local',
    isBreaking: false,
    scope: 'local'
  },
  {
    id: 4,
    title: 'Neighbourhood waste bank reports more households this term',
    source: 'Sample Newsroom',
    url: 'https://example.invalid/news/waste-bank',
    publishedAt: '2026-10-26T09:30:00Z',
    summary: 'Household sorting programmes at the neighbourhood level brought in new members.',
    imageUrl: '/mock/news-4-a.svg',
    locationId: 'loc-news-4',
    category: 'Local',
    isBreaking: false,
    scope: 'local'
  },
  {
    id: 5,
    title: 'Farmers group tests drip irrigation on dry land',
    source: 'Sample Newsroom',
    url: 'https://example.invalid/news/drip-irrigation',
    publishedAt: '2026-10-25T03:20:00Z',
    summary: 'Drip irrigation saves water and raises yields on land that used to depend on rain.',
    imageUrl: '/mock/news-5-a.svg',
    locationId: null,
    category: 'National',
    isBreaking: false,
    scope: 'national'
  },
  {
    id: 6,
    title: 'Regional hospital adds mental health consultations',
    source: 'Sample Newsroom',
    url: 'https://example.invalid/news/mental-health',
    publishedAt: '2026-10-24T06:10:00Z',
    summary: 'The new service offers scheduled consultations and referrals from nearby clinics.',
    imageUrl: '/mock/news-6-a.svg',
    locationId: null,
    category: 'National',
    isBreaking: false,
    scope: 'national'
  },
  {
    id: 7,
    title: 'District library opens a weekend reading room',
    source: 'Sample Newsroom',
    url: 'https://example.invalid/news/weekend-reading-room',
    publishedAt: '2026-10-23T05:25:00Z',
    summary: 'The reading room opens on Saturdays and lends books to families across the district.',
    imageUrl: '/mock/news-4-a.svg',
    locationId: 'loc-news-7',
    category: 'Local',
    isBreaking: false,
    scope: 'local'
  },
  {
    id: 8,
    title: 'Rail operator adds overnight services on two lines',
    source: 'Sample Newsroom',
    url: 'https://example.invalid/news/overnight-services',
    publishedAt: '2026-10-22T04:50:00Z',
    summary: 'The added departures cover the two busiest lines and run through the night.',
    imageUrl: '/mock/news-5-a.svg',
    locationId: null,
    category: 'National',
    isBreaking: false,
    scope: 'national'
  },
  {
    id: 9,
    title: 'Neighbourhood clinic extends its evening hours',
    source: 'Sample Newsroom',
    url: 'https://example.invalid/news/clinic-evening-hours',
    publishedAt: '2026-10-21T08:15:00Z',
    summary: 'The clinic now stays open until eight on weekdays to reach patients after work.',
    imageUrl: '/mock/news-6-a.svg',
    locationId: 'loc-news-9',
    category: 'Local',
    isBreaking: false,
    scope: 'local'
  },
  {
    id: 10,
    title: 'Coastal provinces agree on a shared ferry timetable',
    source: 'Sample Newsroom',
    url: 'https://example.invalid/news/ferry-timetable',
    publishedAt: '2026-10-20T03:35:00Z',
    summary: 'One timetable replaces separate schedules and keeps crossings aligned across ports.',
    imageUrl: '/mock/news-1-a.svg',
    locationId: null,
    category: 'National',
    isBreaking: false,
    scope: 'national'
  },
  {
    id: 11,
    title: 'New footpath links the market to the riverbank',
    source: 'Sample Newsroom',
    url: 'https://example.invalid/news/riverbank-footpath',
    publishedAt: '2026-10-19T06:40:00Z',
    summary: 'The paved path shortens the walk from the market to the riverbank by ten minutes.',
    imageUrl: '/mock/news-2-a.svg',
    locationId: 'loc-news-11',
    category: 'Local',
    isBreaking: false,
    scope: 'local'
  },
  {
    id: 12,
    title: 'Household survey moves to online forms this year',
    source: 'Sample Newsroom',
    url: 'https://example.invalid/news/household-survey',
    publishedAt: '2026-10-18T01:55:00Z',
    summary: 'Households can fill the survey online, with paper forms still available on request.',
    imageUrl: '/mock/news-3-a.svg',
    locationId: null,
    category: 'National',
    isBreaking: false,
    scope: 'national'
  }
]

/**
 * Sample posts for the Instagram reference picker.
 *
 * Static samples: no account is read in this stage. Every image is a local asset under `public/mock/`.
 */
export const MOCK_INSTAGRAM_POSTS: InstagramPost[] = [
  {
    id: 'post-1',
    handle: '@sample.newsroom',
    type: 'Carousel',
    slideCount: 3,
    headline: 'Five new bus routes open this month',
    opening: 'The routes reach five districts and run from early morning until late evening.',
    caption: 'Five districts now have a bus route of their own. Swipe for the full list.',
    hashtags: ['#transit', '#city'],
    publishedAt: '2026-10-29T04:00:00Z',
    imageUrls: ['/mock/ai-1.svg', '/mock/ai-2.svg', '/mock/ai-3.svg'],
    scope: 'national'
  },
  {
    id: 'post-2',
    handle: '@sample.magazine',
    type: 'Single Image',
    slideCount: 1,
    headline: 'A morning at the harbour market',
    opening: 'Traders start before sunrise and close once the last boat is unloaded.',
    caption: 'A morning at the harbour market, in eight frames.',
    hashtags: ['#harbour', '#market'],
    publishedAt: '2026-10-28T01:30:00Z',
    imageUrls: ['/mock/ai-2.svg'],
    scope: 'local'
  },
  {
    id: 'post-3',
    handle: '@sample.coastal',
    type: 'Carousel',
    slideCount: 4,
    headline: 'What the tide leaves behind',
    opening: 'Four stretches of beach, and what each one collects after high tide.',
    caption: 'What the tide leaves behind. Swipe to the end for the clean-up schedule.',
    hashtags: ['#coast', '#tide'],
    publishedAt: '2026-10-27T02:15:00Z',
    imageUrls: ['/mock/ai-3.svg', '/mock/ai-1.svg', '/mock/ai-2.svg', '/mock/ai-3.svg'],
    scope: 'local'
  },
  {
    id: 'post-4',
    handle: '@sample.kitchen',
    type: 'Single Image',
    slideCount: 1,
    headline: 'One pan, three dinners',
    opening: 'Three weeknight dinners that share the same pan and the same hour.',
    caption: 'One pan, three dinners, one shopping list.',
    hashtags: ['#recipe', '#weeknight'],
    publishedAt: '2026-10-26T09:00:00Z',
    imageUrls: ['/mock/ai-1.svg'],
    scope: 'national'
  },
  {
    id: 'post-5',
    handle: '@sample.newsroom',
    type: 'Carousel',
    slideCount: 5,
    headline: 'The waste bank in numbers',
    opening: 'Household participation, sorted tonnage, and what the co-op pays out.',
    caption: 'Five slides on a neighbourhood waste bank that grew this term.',
    hashtags: ['#waste', '#community'],
    publishedAt: '2026-10-25T06:45:00Z',
    imageUrls: ['/mock/ai-2.svg', '/mock/ai-3.svg', '/mock/ai-1.svg', '/mock/ai-2.svg', '/mock/ai-3.svg'],
    scope: 'local'
  }
]

/**
 * Templates are design systems, not ratios: the same arrangement renders at 4:5 or 1:1, so the
 * ratio is chosen on the draft and never baked into the template. Ids therefore name the design
 * alone.
 */
export const MOCK_TEMPLATES: NarviaTemplate[] = [
  {
    id: 'simedia-single-portal',
    name: 'Media Portal Clean',
    description: 'Full-bleed photo with a news label, a large headline, and an action footer.',
    contentType: 'Single Image',
    layout: 'narvia-default',
    accent: 'oklch(0.61 0.134 161)'
  },
  {
    id: 'simedia-single-halftone',
    name: 'Economy Halftone',
    description: 'A tighter copy block over the photo, for stories that lead with the picture.',
    contentType: 'Single Image',
    layout: 'narvia-default',
    accent: 'oklch(0.6 0.118 184.704)'
  },
  {
    id: 'simedia-single-mono',
    name: 'Quiet Editorial',
    description: 'A neutral accent for stories that need a quieter tone.',
    contentType: 'Single Image',
    layout: 'narvia-default',
    accent: 'oklch(0.398 0.07 227.392)'
  },
  {
    id: 'simedia-carousel-newsroom',
    name: 'Newsroom Carousel',
    description: 'Cover, three to five content slides, and a consistent closing slide.',
    contentType: 'Carousel',
    layout: 'narvia-default',
    accent: 'oklch(0.61 0.134 161)'
  },
  {
    id: 'simedia-carousel-broadcast',
    name: 'Warm Broadcast',
    description: 'A warm accent with the footer reversed, so the handle carries the frame.',
    contentType: 'Carousel',
    layout: 'narvia-default',
    accent: 'oklch(0.828 0.189 84.429)'
  },
  {
    id: 'simedia-carousel-evening',
    name: 'Evening Feature',
    description: 'Neutral accent with emphasis on the copy.',
    contentType: 'Carousel',
    layout: 'narvia-default',
    accent: 'oklch(0.627 0.265 303.9)'
  }
]

/** The opening user version created when the wizard loads. */
export const seedUserVersion = (headline: string, opening: string): WizardVersion => ({
  id: 'version-user-1',
  label: 'Starting version',
  source: 'User',
  headline,
  opening,
  caption: '',
  hashtags: [],
  slideHeadlines: [],
  slideBodies: [],
  userEdited: false,
  createdAt: new Date().toISOString()
})

/** One sample point per slide the generated draft can hold, so no slide opens empty. */
const AI_SLIDE_POINTS = [
  'First AI point',
  'Second AI point',
  'Third AI point',
  'Fourth AI point',
  'Fifth AI point'
]

/** The closing slide carries a call to action, never a point. */
const AI_CLOSING_CALL = 'Follow for more stories like this.'

/** A sample AI version; each generation adds a new one and never overwrites an older version. */
export const mockAiVersion = (index: number, headline: string, slideCount = 3): WizardVersion => ({
  id: `version-ai-${index}`,
  label: `AI version ${index}`,
  source: 'AI',
  headline: headline || 'AI version headline',
  opening: 'AI-written opening text, included as prototype sample content.',
  caption: 'AI version caption. The image source is credited here.',
  hashtags: ['#sample', '#prototype'],
  slideHeadlines: AI_SLIDE_POINTS.slice(0, slideCount),
  slideBodies: AI_SLIDE_POINTS.slice(0, slideCount).map((_, point) =>
    point === slideCount - 1 && slideCount > 1
      ? AI_CLOSING_CALL
      : `A short explanation for point ${point + 1}.`
  ),
  userEdited: false,
  createdAt: new Date().toISOString()
})

/**
 * The draft a finished AI run lands on.
 *
 * The images are sample assets from `/public/mock`, one per requested slide, and the copy is the
 * sample version from `mock/wizard.ts`. Media is filled, so the wizard opens on Media with the
 * generated pictures already in place.
 *
 * shortcut: the copy and images are sample data; swap the source for the generation endpoints when
 * the create endpoint exists.
 */
export const aiSeedForReference = (
  reference: WizardReference,
  news: NewsItem[],
  posts: InstagramPost[],
  slideCount: number
): Partial<WizardDraft> => {
  const count = Math.min(Math.max(slideCount, 1), 5)
  const item = reference?.kind === 'news' ? news.find((entry) => String(entry.id) === reference.id) : null
  const post = reference?.kind === 'instagram' ? posts.find((entry) => entry.id === reference.id) : null

  if (!item && !post) {
    return {}
  }

  const title = item?.title ?? post?.headline ?? ''
  const version = mockAiVersion(1, title, count)
  const media: WizardDraft['media'] = Array.from({ length: count }, (_, index) => ({
    id: `ai-${index}-${Date.now()}`,
    name: `ai-${index + 1}`,
    size: 0,
    mime: 'image/svg+xml',
    url: MOCK_AI_IMAGES[index % MOCK_AI_IMAGES.length].url,
    source: 'ai',
    framing: DEFAULT_FRAMING
  }))
  const format = formatForMediaCount(media.length)
  const slides = slidesFor(media.length, [], carouselSlideCount({ format, slideCount: media.length, media }))

  return {
    sourceMode: item ? 'news' : 'instagram',
    newsId: item ? String(item.id) : null,
    // An Instagram draft credits the post's own account; a news draft keeps the publish account.
    ...(post ? { accountName: post.handle.replace(/^@/, '') } : {}),
    title,
    // Category is a required field on Detail and is drawn on the cover, so the generated draft
    // fills it rather than leaving the operator to fix a blocked step.
    category: item ? 'NEWS' : 'INSTAGRAM',
    headline: version.headline,
    opening: version.opening,
    caption: version.caption,
    hashtags: version.hashtags.join(' '),
    media,
    format,
    slideCount: media.length,
    // Every slide gets copy, including the closing one: a carousel with an empty final slide would
    // block Detail the moment the operator arrives.
    slides: slides.map((slide, index) => ({
      ...slide,
      headline: version.slideHeadlines[index] ?? slide.headline,
      body: version.slideBodies[index] ?? slide.body
    })),
    versions: [version],
    selectedVersionId: version.id,
    imageStyle: 'photo'
  }
}

const account = (id: string, handle: string, username: string, location: string, avatar: string): InstagramAccount => ({
  id,
  owner_id: 'owner-mock',
  handle,
  username,
  location,
  profile_picture_url: avatar,
  ig_user_id: `mock-${id}`,
  connected: true,
  status: 'connected',
  external_status: 'connected',
  connected_at: '2026-10-01T00:00:00Z',
  last_verified_at: '2026-10-29T00:00:00Z',
  last_error: null,
  capabilities: { authorization: true, publication: true, reconciliation: true, analytics: true }
})

export const MOCK_ACCOUNTS: InstagramAccount[] = [
  account('account-sample-1', 'sample.newsroom', 'Sample Newsroom', 'Jakarta', '/mock/avatar-generic.svg'),
  account('account-sample-2', 'sample.magazine', 'Sample Magazine', 'Bandung', '/mock/avatar-generic.svg'),
  account('account-sample-3', 'sample.coastal', 'Sample Coastal', 'Belitung', '/mock/avatar-generic.svg'),
  account('account-sample-4', 'sample.kitchen', 'Sample Kitchen', 'Semarang', '/mock/avatar-generic.svg')
]

export const MOCK_AI_IMAGES = [
  { id: 'ai-image-1', url: '/mock/ai-1.svg' },
  { id: 'ai-image-2', url: '/mock/ai-2.svg' },
  { id: 'ai-image-3', url: '/mock/ai-3.svg' }
]

export const IMAGE_STYLES = [
  { value: 'photo', label: 'Photo' },
  { value: 'realistic', label: 'Realistic' },
  { value: 'anime', label: 'Anime' },
  { value: 'cinematic', label: 'Cinematic' },
  { value: 'digital', label: 'Digital' },
  { value: '3d', label: '3D' },
  { value: 'cyberpunk', label: 'Cyberpunk' },
  { value: 'fantasy', label: 'Fantasy' }
] as const
