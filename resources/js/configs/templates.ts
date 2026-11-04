/**
 * Design systems the Create wizard can render.
 *
 * A template is an arrangement, not a ratio: the same template draws at 4:5 or 1:1 and the draft
 * chooses which, so no template carries an aspect. Ids therefore name the design alone.
 *
 * These are client definitions, not server data: the backend never stores a template, it stores the
 * id a draft picked.
 */

import type { NarviaTemplate } from '@/types/narvia-types'

export const TEMPLATES: NarviaTemplate[] = [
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
    description: 'Neutral accent with emphasis on the copy.',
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
