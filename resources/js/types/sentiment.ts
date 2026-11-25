import type { Content, NewsItem } from '@/types/narvia-types'

export type SentimentClass = 'positive' | 'negative'

export type SentimentStance = 'contra' | 'pro'

export type SentimentPostAspect = '1/1' | '4/5' | '9/16' | '16/9'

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
  aspect?: SentimentPostAspect | null
  image_urls: string[]
  video_url?: string | null
  published_at: string | null
  sentiment: SentimentClass | null
  sentiment_reason: string | null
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
