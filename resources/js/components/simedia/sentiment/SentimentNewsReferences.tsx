import { ArrowSquareOutIcon, NewspaperClippingIcon, SparkleIcon, SpinnerIcon } from '@phosphor-icons/react'

import { Button } from '@/components/ui/button'
import { relativeTime } from '@/lib/relative-time'
import type { NewsItem } from '@/types/narvia-types'

/**
 * The articles the selected keyword can borrow facts from.
 *
 * This sits on the page, not only behind a card, so the operator can see whether the local news
 * cache knows the keyword before opening a post. When it does not, the button asks the publishers
 * directly.
 */
export const SentimentNewsReferences = ({
  keyword,
  news,
  searching,
  error,
  onFind,
  onGenerate
}: {
  keyword: string
  news: NewsItem[]
  searching: boolean
  error: string | null
  onFind: () => void
  onGenerate: (article: NewsItem) => void
}) => (
  <section aria-labelledby='sentiment-news' className='border-border bg-card flex flex-col gap-3 rounded-xl border p-4'>
    <div className='flex flex-wrap items-center justify-between gap-2'>
      <div className='flex min-w-0 flex-col gap-0.5'>
        <h2 id='sentiment-news' className='font-heading text-lg font-medium'>
          Reference articles
        </h2>
        <p className='text-muted-foreground text-xs'>
          Facts from our publishers for “{keyword}”, last 30 days.
        </p>
      </div>
      <Button type='button' size='sm' variant='outline' disabled={searching} onClick={onFind}>
        {searching ? <SpinnerIcon aria-hidden='true' className='animate-spin motion-reduce:animate-none' /> : null}
        {searching ? 'Searching…' : news.length > 0 ? 'Refresh articles' : 'Find articles'}
      </Button>
    </div>

    {error !== null ? (
      <p role='alert' className='text-destructive text-sm'>
        {error}
      </p>
    ) : null}

    {news.length === 0 ? (
      <p className='text-muted-foreground flex items-center gap-2 text-sm'>
        <NewspaperClippingIcon aria-hidden='true' className='size-4 shrink-0' />
        No cached article mentions this keyword. Find articles from Antara, Kompas, Detik, CNN, CNBC, Kumparan, or Narasi.
      </p>
    ) : (
      <ul className='grid gap-x-4 gap-y-2 sm:grid-cols-2'>
        {news.map((article) => (
          <li key={article.id} className='border-border min-w-0 border-b pb-2 last:border-b-0'>
            <div className='flex min-w-0 items-start gap-2'>
            <a
              href={article.url}
              target='_blank'
              rel='noreferrer noopener'
              className='group flex min-w-0 flex-1 items-start gap-2'
            >
              <span className='bg-muted relative size-12 shrink-0 overflow-hidden rounded-md'>
                {article.imageUrl === null ? (
                  <NewspaperClippingIcon
                    aria-hidden='true'
                    className='text-muted-foreground absolute inset-0 m-auto size-5'
                  />
                ) : (
                  <img
                    src={article.imageUrl}
                    alt=''
                    loading='lazy'
                    decoding='async'
                    className='size-full object-cover'
                  />
                )}
              </span>
              <span className='flex min-w-0 flex-1 flex-col gap-0.5'>
                <span className='group-hover:text-muted-foreground line-clamp-2 text-sm font-medium transition-colors'>
                  {article.title}
                </span>
                <span className='text-muted-foreground text-xs'>
                  {article.source} · {relativeTime(article.publishedAt)}
                </span>
              </span>
              <ArrowSquareOutIcon aria-hidden='true' className='text-muted-foreground mt-0.5 size-3.5 shrink-0' />
            </a>
            <Button
              type='button'
              size='sm'
              variant='ghost'
              className='shrink-0'
              aria-label={`Create content from ${article.title}`}
              onClick={() => onGenerate(article)}
            >
              <SparkleIcon aria-hidden='true' />
              Generate
            </Button>
            </div>
          </li>
        ))}
      </ul>
    )}
  </section>
)
