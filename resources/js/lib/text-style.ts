/**
 * Canvas text sizing.
 *
 * The stored value is a percentage (1–200, where 100 is the template base size); the canvas renders it against a set of base sizes
 * measured in container-width units on the 1080px design canvas, scaled by 0.85 for the 1/1 ratio.
 */

import type { TextStyle, TextStyleKey, WizardAspect } from '@/types/wizard'

export const DESIGN_CANVAS_WIDTH = 1080

export const TEXT_STYLE_FIELDS: readonly {
  key: TextStyleKey
  label: string
  baseCqw: number
  minPercent: number
  maxPercent: number
}[] = [
  { key: 'cover_title', label: 'Cover title', baseCqw: 8.1, minPercent: 1, maxPercent: 1000 },
  { key: 'cover_opening', label: 'Opening text', baseCqw: 2.75, minPercent: 1, maxPercent: 1000 },
  { key: 'slide_title', label: 'Point title', baseCqw: 7, minPercent: 1, maxPercent: 1000 },
  { key: 'slide_body', label: 'Explanation', baseCqw: 2.75, minPercent: 1, maxPercent: 1000 },
  { key: 'cta_text', label: 'Closing text', baseCqw: 2.75, minPercent: 1, maxPercent: 1000 }
]

export const MIN_FONT_PT = 1
export const MAX_FONT_PT = 500
export const SLIDER_MIN_FONT_PT = 8
export const SLIDER_MAX_FONT_PT = 120
/** One container-width unit on the 1080 canvas, converted at 96 DPI. */
export const CQW_TO_PT = 8.1

export const DEFAULT_TEXT_STYLE: TextStyle = {
  cover_title: 100,
  cover_opening: 100,
  slide_title: 100,
  slide_body: 100,
  cta_text: 100
}

const fieldFor = (key: TextStyleKey) => TEXT_STYLE_FIELDS.find((field) => field.key === key)!

const clamp = (value: number, min: number, max: number) => Math.min(max, Math.max(min, value))

const aspectScale = (aspect: WizardAspect): number => (aspect === '1/1' ? 0.85 : 1)

export const baseFontPt = (key: TextStyleKey, templateFontSizePt?: number | null): number => {
  if (typeof templateFontSizePt === 'number' && Number.isFinite(templateFontSizePt)
    && templateFontSizePt >= MIN_FONT_PT && templateFontSizePt <= MAX_FONT_PT) {
    return Math.round(templateFontSizePt)
  }

  return Math.round(fieldFor(key).baseCqw * CQW_TO_PT)
}

export const textStylePtRange = (
  key: TextStyleKey,
  templateFontSizePt?: number | null
): { min: number; max: number } => {
  const base = baseFontPt(key, templateFontSizePt)

  return {
    min: SLIDER_MIN_FONT_PT,
    max: Math.min(SLIDER_MAX_FONT_PT, Math.max(SLIDER_MIN_FONT_PT, Math.round(base * 2)))
  }
}

export const textStylePt = (
  key: TextStyleKey,
  percent: number,
  templateFontSizePt?: number | null
): number => Math.round(clamp((baseFontPt(key, templateFontSizePt) * percent) / 100, MIN_FONT_PT, MAX_FONT_PT))

export const ptToTextStylePercent = (
  key: TextStyleKey,
  pt: number,
  templateFontSizePt?: number | null
): number => {
  const base = Math.max(1, baseFontPt(key, templateFontSizePt))

  return Math.round(clamp((pt / base) * 100, fieldFor(key).minPercent, fieldFor(key).maxPercent))
}

const cqwAtPercent = (key: TextStyleKey, percent: number, aspect: WizardAspect): number =>
  fieldFor(key).baseCqw * aspectScale(aspect) * (percent / 100)

/** A stored value, or 100% for a missing or invalid key. */
export const normalizeTextStyle = (value?: Partial<TextStyle> | null): TextStyle => {
  const result = { ...DEFAULT_TEXT_STYLE }

  if (!value) {
    return result
  }

  for (const field of TEXT_STYLE_FIELDS) {
    const candidate = value[field.key]

    if (typeof candidate === 'number' && Number.isFinite(candidate)) {
      result[field.key] = Math.round(clamp(candidate, field.minPercent, field.maxPercent))
    }
  }

  return result
}

/** Visible pixels on the 1080 canvas for the active aspect. */
export const textStylePx = (key: TextStyleKey, percent: number, aspect: WizardAspect): number =>
  Math.round(cqwAtPercent(key, percent, aspect) * (DESIGN_CANVAS_WIDTH / 100))

export const textStylePxRange = (key: TextStyleKey, aspect: WizardAspect): { min: number; max: number } => ({
  min: textStylePx(key, fieldFor(key).minPercent, aspect),
  max: textStylePx(key, fieldFor(key).maxPercent, aspect)
})

/** Width token in cqw, for the canvas CSS. */
export const textStyleCqw = (
  key: TextStyleKey,
  style: TextStyle | null | undefined,
  aspect: WizardAspect
): number => cqwAtPercent(key, normalizeTextStyle(style)[key], aspect)

/** A field's size relative to its 100% baseline. */
export const textStyleScale = (style: TextStyle | null | undefined, key: TextStyleKey): number =>
  normalizeTextStyle(style)[key] / 100
