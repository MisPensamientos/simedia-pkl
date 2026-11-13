import type { WizardFormat } from '@/types/wizard'

export const VIDEO_MIN_SECONDS = 3
export const REEL_MAX_SECONDS = 900
export const CAROUSEL_VIDEO_MAX_SECONDS = 60
export const VIDEO_INPUT_MAX_SECONDS = 20 * 60

/** The longest clip Instagram accepts for the current format. */
export const videoMaxSeconds = (format: WizardFormat): number =>
  format === 'Reels' ? REEL_MAX_SECONDS : CAROUSEL_VIDEO_MAX_SECONDS
