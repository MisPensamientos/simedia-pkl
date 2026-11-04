/**
 * Sample posts for the Instagram reference picker.
 *
 * There is no backend endpoint that lists an account's own posts in this stage, so this stays a
 * client catalogue. Every image is a local asset under `public/mock/`.
 *
 * shortcut: replace with a real listing once the account API exposes published media.
 */

import type { InstagramPost } from '@/types/narvia-types'

export const INSTAGRAM_POSTS: InstagramPost[] = [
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

