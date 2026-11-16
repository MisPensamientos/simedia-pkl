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

/**
 * What the AI needs beyond the seed: the direction of the draft and the optional article evidence.
 *
 * Create's generator reads `instructions` from the generation row; Sentiment uses it so Contra and
 * Pro cannot produce the same draft from the same post.
 */
export const stanceInstructions = (
  stance: SentimentStance,
  article: { title: string; source: string; summary: string | null; url: string } | null
): string => {
  const direction =
    stance === 'contra'
      ? 'Write the draft as a counter to the Instagram post. Argue against the claim it makes.'
      : 'Write the draft supporting the Instagram post. Defend the position it takes.'

  if (article === null) {
    return direction
  }

  const summary = (article.summary ?? '').trim()
  const reference = [
    `Reference article: “${article.title}” — ${article.source}.`,
    `URL: ${article.url}`,
    summary
  ]
    .filter((part) => part !== '')
    .join('\n')

  return `${direction}\n\nUse the article only for facts:\n${reference}`.slice(0, 1000)
}

/** Direction and article evidence for a draft whose subject is the article itself. */
export const articleStanceInstructions = (
  stance: SentimentStance,
  article: { title: string; source: string; summary: string | null; url: string }
): string => {
  const direction =
    stance === 'contra'
      ? 'Write the draft as a counter to this news article. Argue against the position it reports.'
      : 'Write the draft supporting this news article. Defend the position it reports.'

  return `${direction}\n\nArticle: “${article.title}” — ${article.source}.\nURL: ${article.url}\n${(article.summary ?? '').trim()}`.slice(
    0,
    1000
  )
}
