import type { ContentAspect } from '@/types/narvia-types'

export type DetailCardAspect = ContentAspect | '16/9'

const CARD_MAX_HEIGHT = 'min(640px, calc(100dvh - 8rem))'
const REELS_MAX_HEIGHT = 'min(820px, calc(100dvh - 3rem))'
const CARD_FOOTER = 44

/**
 * Map an image's pixel dimensions to the closest detail card aspect ratio.
 */
export const classifyDetailAspect = (width: number, height: number): DetailCardAspect => {
  if (width <= 0 || height <= 0) {
    return '4/5'
  }

  const ratio = width / height

  if (ratio < 0.68) {
    return '9/16'
  }

  if (ratio < 0.9) {
    return '4/5'
  }

  if (ratio <= 1.25) {
    return '1/1'
  }

  return '16/9'
}

/**
 * The card is the post's own ratio, and its width is the only free dimension.
 *
 * The available height is the height cap minus the account footer. Multiplying that by the
 * aspect gives the widest canvas that still fits; the viewport and the design maximum cap it.
 * Height then comes back from that width, so the canvas can never be stretched by a fixed box.
 */
export const detailCardSize = (aspect: DetailCardAspect): { width: string; height: string } => {
  const maxWidth = aspect === '16/9' ? 720 : aspect === '1/1' ? 560 : 520
  const maxHeight = aspect === '9/16' ? REELS_MAX_HEIGHT : CARD_MAX_HEIGHT
  const ratio = aspect === '16/9' ? 16 / 9 : aspect === '1/1' ? 1 : aspect === '9/16' ? 9 / 16 : 4 / 5
  const width = `min(${maxWidth}px, calc((${maxHeight} - ${CARD_FOOTER}px) * ${ratio}), calc(100vw - 2rem))`
  const height = `calc(${width} * ${(1 / ratio).toFixed(4)} + ${CARD_FOOTER}px)`

  return { width, height }
}
