/**
 * Design systems the Create wizard can render.
 *
 * A template is an arrangement, not a ratio: the same template draws at 4:5 or 1:1 and the draft
 * chooses which, so no template carries an aspect. Ids therefore name the design alone.
 *
 * The canonical templates now come from the database. This list remains the compatibility fallback
 * for old drafts and tests; `config/templates.php` keeps the legacy ids valid for validation.
 *
 * Colours are oklch strings because the canvas is a fixed design surface, not app chrome: it does
 * not follow the light/dark theme, and the three values a template carries are exactly the ones
 * `TemplateSlide` writes onto its own CSS variables.
 */

import type { NarviaTemplate, TemplateBackdrop } from '@/types/narvia-types'

/**
 * The stand-in picture a preview draws when it has no photo.
 *
 * A flat near-black field told the operator nothing about how a template reads over a picture, and
 * a borrowed stock photo would hide the design being chosen. This is a gradient in the template's
 * own hue, and the canvas prints its label, so it is never mistaken for a photograph.
 */
const syntheticBackdrop = (hue: number): TemplateBackdrop => ({
  kind: 'synthetic',
  label: 'Latar sintetis',
  gradient: `linear-gradient(165deg, oklch(0.34 0.05 ${hue}) 0%, oklch(0.19 0.03 ${hue}) 58%, oklch(0.11 0.01 ${hue}) 100%)`
})

export const TEMPLATES: NarviaTemplate[] = [
  {
    id: 'simedia-single-portal',
    name: 'Media Portal Clean',
    description: 'Full-bleed photo with a news label, a large headline, and an action footer.',
    contentType: 'Single Image',
    layout: 'narvia-default',
    accent: 'oklch(0.61 0.134 161)',
    tagBackground: 'oklch(0.35 0.09 161)',
    footerBackground: 'oklch(0.27 0.06 161 / 55%)',
    backdrop: syntheticBackdrop(161)
  },
  {
    id: 'simedia-portal-pine',
    name: 'Media Portal Clean — Pine',
    description: 'Green news label and footer frame, for stories that sit close to the brand.',
    contentType: 'Single Image',
    layout: 'narvia-default',
    accent: 'oklch(0.61 0.134 161)',
    tagBackground: 'oklch(0.35 0.09 161)',
    footerBackground: 'oklch(0.27 0.06 161 / 55%)',
    backdrop: syntheticBackdrop(161)
  },
  {
    id: 'simedia-portal-ink',
    name: 'Media Portal Clean — Ink',
    description: 'A blue frame that reads as broadcast rather than newspaper.',
    contentType: 'Single Image',
    layout: 'narvia-default',
    accent: 'oklch(0.55 0.12 250)',
    tagBackground: 'oklch(0.32 0.08 250)',
    footerBackground: 'oklch(0.24 0.05 250 / 55%)',
    backdrop: syntheticBackdrop(250)
  },
  {
    id: 'simedia-portal-ember',
    name: 'Media Portal Clean — Ember',
    description: 'A warm frame for features and human-interest stories.',
    contentType: 'Single Image',
    layout: 'narvia-default',
    accent: 'oklch(0.63 0.17 45)',
    tagBackground: 'oklch(0.38 0.11 45)',
    footerBackground: 'oklch(0.28 0.07 45 / 55%)',
    backdrop: syntheticBackdrop(45)
  },
  {
    id: 'simedia-single-halftone',
    name: 'Economy Halftone',
    description: 'A tighter copy block over the photo, for stories that lead with the picture.',
    contentType: 'Single Image',
    layout: 'narvia-default',
    accent: 'oklch(0.6 0.118 184.704)',
    tagBackground: 'oklch(0.34 0.07 184.704)',
    footerBackground: 'oklch(0.26 0.05 184.704 / 55%)',
    backdrop: syntheticBackdrop(184.704)
  },
  {
    id: 'simedia-single-mono',
    name: 'Quiet Editorial',
    description: 'Neutral accent with emphasis on the copy.',
    contentType: 'Single Image',
    layout: 'narvia-default',
    accent: 'oklch(0.398 0.07 227.392)',
    tagBackground: 'oklch(0.28 0.05 227.392)',
    footerBackground: 'oklch(0.22 0.03 227.392 / 55%)',
    backdrop: syntheticBackdrop(227.392)
  },
  {
    id: 'simedia-carousel-newsroom',
    name: 'Newsroom Carousel',
    description: 'Cover, three to five content slides, and a consistent closing slide.',
    contentType: 'Carousel',
    layout: 'narvia-default',
    accent: 'oklch(0.61 0.134 161)',
    tagBackground: 'oklch(0.35 0.09 161)',
    footerBackground: 'oklch(0.27 0.06 161 / 55%)',
    backdrop: syntheticBackdrop(161)
  },
  {
    id: 'simedia-carousel-broadcast',
    name: 'Warm Broadcast',
    description: 'A warm accent with the footer reversed, so the handle carries the frame.',
    contentType: 'Carousel',
    layout: 'narvia-default',
    accent: 'oklch(0.828 0.189 84.429)',
    tagBackground: 'oklch(0.44 0.11 84.429)',
    footerBackground: 'oklch(0.3 0.08 84.429 / 55%)',
    backdrop: syntheticBackdrop(84.429)
  },
  {
    id: 'simedia-carousel-evening',
    name: 'Evening Feature',
    description: 'Neutral accent with emphasis on the copy.',
    contentType: 'Carousel',
    layout: 'narvia-default',
    accent: 'oklch(0.627 0.265 303.9)',
    tagBackground: 'oklch(0.36 0.14 303.9)',
    footerBackground: 'oklch(0.26 0.09 303.9 / 55%)',
    backdrop: syntheticBackdrop(303.9)
  }
,
  {
    id: 'simedia-carousel-instadeck',
    name: 'Editorial Card',
    description: 'White editorial cards over a full-bleed photo.',
    contentType: 'Carousel',
    layout: 'instadeck-card',
    accent: 'oklch(0 0 0)',
    tagBackground: 'oklch(0 0 0)',
    footerBackground: 'oklch(0 0 0 / 45%)',
    backdrop: syntheticBackdrop(0)
  }
]

/**
 * The ids that only exist so stored rows keep resolving.
 *
 * `simedia-single-portal` is what `AccountRowResource`, the factories, and older content rows still
 * carry. It is the same design as Pine, so offering both in the picker would show the operator two
 * identical cards with different names.
 */
export const COMPATIBILITY_TEMPLATE_IDS = ['simedia-single-portal']

/** What the pickers offer, which is every template a person can meaningfully choose. */
export const PICKABLE_TEMPLATES = TEMPLATES.filter(
  (template) => !COMPATIBILITY_TEMPLATE_IDS.includes(template.id)
)

/** Shared sample photo for template previews across the Templates page, editor, and Account pickers. */
export const TEMPLATE_SAMPLE_PHOTO_URL = 'https://images.unsplash.com/photo-1500530855697-b586d89ba3ee?w=1080&q=80'
