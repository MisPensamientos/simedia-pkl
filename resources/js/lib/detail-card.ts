import type { ContentAspect } from '@/types/narvia-types'

const CARD_MAX_HEIGHT = 'min(640px, calc(100dvh - 8rem))'
const CARD_FOOTER = 44

/**
 * The card is the post's own ratio, and its width is the only free dimension.
 *
 * The available height is the height cap minus the account footer. Multiplying that by the
 * aspect gives the widest canvas that still fits; the viewport and the design maximum cap it.
 * Height then comes back from that width, so the canvas can never be stretched by a fixed box.
 */
export const detailCardSize = (aspect: ContentAspect): { width: string; height: string } => {
  const maxWidth = aspect === '1/1' ? 560 : 520
  const ratio = aspect === '1/1' ? 1 : aspect === '9/16' ? 9 / 16 : 4 / 5
  const width = `min(${maxWidth}px, calc((${CARD_MAX_HEIGHT} - ${CARD_FOOTER}px) * ${ratio}), calc(100vw - 2rem))`
  const height = `calc(${width} * ${(1 / ratio).toFixed(4)} + ${CARD_FOOTER}px)`

  return { width, height }
}
