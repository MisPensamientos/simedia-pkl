import type { Content, NewsItem } from '@/types/narvia-types'

export type SentimentClass = 'positive' | 'negative'

export type SentimentStance = 'contra' | 'pro'

/** One searched post, as the page receives it from `SentimentPostResource`. */
export type SentimentPost = {
  id: number
  keyword: string | null
  platform: string
  short_code: string
  url: string | null
  handle: string | null
  caption: string
  hashtags: string[]
  likes: number
  comments: number
  type: string
  slide_count: number
  image_urls: string[]
  published_at: string | null
  sentiment: SentimentClass
  sentiment_reason: string
  contra: Content | null
  pro: Content | null
  contra_written_at: string | null
  pro_written_at: string | null
}


/** One card in the combined reference grid. */
export type SentimentReference =
  | { kind: 'post'; post: SentimentPost }
  | { kind: 'article'; article: NewsItem }


/** A generation handed from a detail dialog to the standalone loader dialog. */
export type SentimentGenerationRequest =
  | {
      kind: 'post'
      post: SentimentPost
      stance: SentimentStance
      accountId: number
      accountHandle: string
      slides: number
      promptMode: 'auto' | 'custom'
      customPrompt?: string
    }
  | {
      kind: 'article'
      article: NewsItem
      stance: SentimentStance
      accountId: number
      accountHandle: string
      slides: number
      promptMode: 'auto' | 'custom'
      customPrompt?: string
    }
