import type { SentimentClass, SentimentStance } from '@/types/sentiment'

/** The class label the page prints. Text always carries the state; colour never alone. */
export const SENTIMENT_LABEL: Record<SentimentClass, string> = {
  positive: 'Positive',
  negative: 'Negative'
}

/**
 * The stance offered first, not the stance allowed.
 *
 * A negative post invites a counter and a positive one invites support, so the matching button is
 * the primary one — but both are always enabled, because the operator decides the angle.
 */
export const suggestedStance = (sentiment: SentimentClass): SentimentStance =>
  sentiment === 'negative' ? 'contra' : 'pro'

/** The first sentence of a caption, for a card title. */
export const captionHeadline = (caption: string, limit = 120): string => {
  const first = caption.trim().split(/[.!?\n]/u)[0] ?? caption

  return first.length > limit ? `${first.slice(0, limit - 1).trimEnd()}…` : first.trim()
}
