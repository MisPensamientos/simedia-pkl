import { useEffect, useState } from 'react'

import { NewspaperClippingIcon, PulseIcon, SpinnerIcon, TrendDownIcon, TrendUpIcon } from '@phosphor-icons/react'
import { router, usePage } from '@inertiajs/react'
import { toast } from 'sonner'

import { SentimentReferenceCard } from '@/components/simedia/sentiment/SentimentReferenceCard'
import { SentimentDetailDialog } from '@/components/simedia/sentiment/SentimentDetailDialog'
import { GenerationDialog } from '@/components/simedia/sentiment/GenerationDialog'
import { NewsArticleContentDialog } from '@/components/simedia/sentiment/NewsArticleContentDialog'
import { SentimentSearchBar } from '@/components/simedia/sentiment/SentimentSearchBar'
import { SimediaEmptyState, SimediaPageHeader } from '@/components/simedia/SimediaUi'
import { Button } from '@/components/ui/button'
import { Skeleton } from '@/components/ui/skeleton'
import { contentRequest } from '@/lib/content-generation'
import { SENTIMENT_LABEL } from '@/lib/sentiment'
import AppLayout from '@/layouts/AppLayout'
import type { InstagramAccount, NewsItem } from '@/types/narvia-types'
import type { SentimentGenerationRequest, SentimentPost, SentimentReference } from '@/types/sentiment'

type SentimentPageProps = {
  keywords: string[]
  selectedKeyword: string | null
  posts: SentimentPost[]
  accounts: InstagramAccount[]
  news: NewsItem[]
}

const SearchSkeleton = () => (
  <div aria-hidden='true' className='grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4'>
    {Array.from({ length: 8 }, (_, index) => (
      <div key={index} className='border-border flex flex-col overflow-hidden rounded-xl border'>
        <Skeleton className='aspect-[4/3] w-full rounded-none' />
        <div className='flex flex-col gap-2 p-4'>
          <Skeleton className='h-4 w-2/3' />
          <Skeleton className='h-4 w-full' />
          <Skeleton className='h-4 w-4/5' />
        </div>
      </div>
    ))}
  </div>
)

/**
 * What Instagram says about one keyword, and two writing angles for every post.
 *
 * Search is a paid mutation, so it never runs on load and a saved keyword is opened as a link. The
 * page reads its rows as props: no second fetch, no board that disagrees with the server.
 */
const Sentiment = () => {
  const { keywords, selectedKeyword, posts, accounts, news } = usePage<SentimentPageProps>().props
  const { errors } = usePage<{ errors: Record<string, string> }>().props
  const [value, setValue] = useState('')
  const [searching, setSearching] = useState(false)
  const [error, setError] = useState<string | null>(errors.keyword ?? null)
  const [openId, setOpenId] = useState<number | null>(null)
  const [articleForContent, setArticleForContent] = useState<NewsItem | null>(null)
  const [generation, setGeneration] = useState<SentimentGenerationRequest | null>(null)
  const [newsItems, setNewsItems] = useState<NewsItem[]>(news)
  const [newsSearching, setNewsSearching] = useState(false)
  const [newsError, setNewsError] = useState<string | null>(null)

  useEffect(() => {
    setNewsItems(news)
    setNewsError(null)
  }, [news])

  const findNews = async () => {
    if (selectedKeyword === null) {
      return
    }

    setNewsSearching(true)
    setNewsError(null)

    try {
      const payload = await contentRequest<{ data: NewsItem[]; warnings?: string[] }>(
        'POST',
        '/api/v1/news/search',
        { keyword: selectedKeyword }
      )

      setNewsItems(payload.data)

      if (payload.data.length === 0) {
        setNewsError(payload.warnings?.[0] ?? 'No article mentions this keyword in the last 30 days.')
      }
    } catch (caught) {
      setNewsError(caught instanceof Error ? caught.message : 'The article search failed.')
    } finally {
      setNewsSearching(false)
    }
  }

  const search = async () => {
    const keyword = value.trim()

    if (keyword.length < 2) {
      setError('Use a keyword between 2 and 60 characters.')

      return
    }

    setSearching(true)
    setError(null)

    try {
      const response = await fetch('/api/v1/sentiment-searches', {
        method: 'POST',
        headers: {
          Accept: 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          'Content-Type': 'application/json',
          // `(?:^|;\s*)` anchors the name so the logout cookie `XSRF-TOKEN-DELETED` is not read instead.
          'X-XSRF-TOKEN': decodeURIComponent(document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/)?.[1] ?? '')
        },
        body: JSON.stringify({ keyword })
      })

      const payload = (await response.json().catch(() => null)) as
        | {
            message?: string
            errors?: Record<string, string[]>
            data?: { keyword: string; stored: number; warning: string | null }
          }
        | null

      if (response.status === 422) {
        setError(payload?.errors?.keyword?.[0] ?? 'Use a keyword between 2 and 60 characters.')
        setSearching(false)

        return
      }

      if (!response.ok || payload?.data === undefined) {
        setError(payload?.message ?? 'The search could not run. Try again.')
        setSearching(false)

        return
      }

      if (payload.data.stored === 0) {
        setError(payload.data.warning ?? 'No post mentions that keyword.')
        setSearching(false)

        return
      }

      if (payload.data.warning !== null) {
        toast.warning(payload.data.warning)
      }

      router.visit(`/simedia/sentiment?keyword=${encodeURIComponent(payload.data.keyword)}`, {
        onFinish: () => setSearching(false)
      })
    } catch {
      setError('The search could not run. Check your connection and try again.')
      setSearching(false)
    }
  }

  const open = posts.find((post) => post.id === openId) ?? null
  const positive = posts.filter((post) => post.sentiment === 'positive').length
  const negative = posts.length - positive
  const references: SentimentReference[] = [
    ...posts.map((post) => ({ kind: 'post' as const, post })),
    ...newsItems.map((article) => ({ kind: 'article' as const, article }))
  ]

  return (
    <AppLayout>
      <div className='flex flex-col gap-6'>
        <SimediaPageHeader
          title='Sentiment'
          description='Search a keyword, read the ten most engaged recent news posts, and generate a counter or supporting draft for any of them.'
        />

        <SentimentSearchBar
          keywords={keywords}
          selectedKeyword={selectedKeyword}
          value={value}
          searching={searching}
          error={error}
          onValueChange={setValue}
          onSubmit={search}
        />



        {searching ? (
          <section aria-label='Searching posts' aria-busy='true' className='flex flex-col gap-4'>
            <p role='status' className='text-muted-foreground text-sm'>
              Searching Instagram. This can take a moment.
            </p>
            <SearchSkeleton />
          </section>
        ) : selectedKeyword === null ? (
          <SimediaEmptyState
            icon={<PulseIcon aria-hidden='true' className='size-5' />}
            title='No search yet'
            description='Search a keyword above. Only posts whose caption mentions it are kept, and each one is labelled Positive or Negative with the reason.'
          />
        ) : references.length === 0 ? (
          <SimediaEmptyState
            icon={<PulseIcon aria-hidden='true' className='size-5' />}
            title={`No references stored for “${selectedKeyword}”`}
            description='The last search found no matching post or article. Search again, or find articles from the publishers.'
          />
        ) : (
          <section aria-labelledby='sentiment-board' className='flex flex-col gap-4'>
            <div className='border-border flex flex-wrap items-end justify-between gap-x-6 gap-y-2 border-b pb-3'>
              <div className='flex min-w-0 flex-col gap-0.5'>
                <h2 id='sentiment-board' className='font-heading text-lg font-medium'>
                  References
                </h2>
                <p className='text-muted-foreground text-xs'>
                  {posts.length} {posts.length === 1 ? 'post' : 'posts'} · {newsItems.length}{' '}
                  {newsItems.length === 1 ? 'article' : 'articles'} for “{selectedKeyword}”
                </p>
              </div>
              <div className='flex flex-wrap items-center gap-4'>
                <dl className='flex items-center gap-4 text-xs'>
                  <div className='flex items-center gap-1.5'>
                    <dt className='text-muted-foreground inline-flex items-center gap-1'>
                      <TrendUpIcon aria-hidden='true' className='text-brand size-3.5' weight='bold' />
                      {SENTIMENT_LABEL.positive}
                    </dt>
                    <dd className='font-mono tabular-nums'>{positive}</dd>
                  </div>
                  <div className='flex items-center gap-1.5'>
                    <dt className='text-muted-foreground inline-flex items-center gap-1'>
                      <TrendDownIcon aria-hidden='true' className='text-destructive size-3.5' weight='bold' />
                      {SENTIMENT_LABEL.negative}
                    </dt>
                    <dd className='font-mono tabular-nums'>{negative}</dd>
                  </div>
                </dl>
                <Button type='button' size='sm' variant='outline' disabled={newsSearching} onClick={() => void findNews()}>
                  {newsSearching ? (
                    <SpinnerIcon aria-hidden='true' className='animate-spin motion-reduce:animate-none' />
                  ) : (
                    <NewspaperClippingIcon aria-hidden='true' />
                  )}
                  {newsSearching ? 'Searching…' : newsItems.length > 0 ? 'Refresh articles' : 'Find articles'}
                </Button>
              </div>
            </div>

            {newsError !== null ? (
              <p role='alert' className='text-destructive text-sm'>
                {newsError}
              </p>
            ) : null}

            <div className='grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4'>
              {references.map((reference) => (
                <SentimentReferenceCard
                  key={reference.kind === 'post' ? `post-${reference.post.id}` : `article-${reference.article.id}`}
                  reference={reference}
                  onOpen={() =>
                    reference.kind === 'post'
                      ? setOpenId(reference.post.id)
                      : setArticleForContent(reference.article)
                  }
                />
              ))}
            </div>
          </section>

        )}

        {articleForContent !== null ? (
          <NewsArticleContentDialog
            article={articleForContent}
            accounts={accounts}
            onGenerate={(request) => {
              setArticleForContent(null)
              setGeneration(request)
            }}
            onClose={() => setArticleForContent(null)}
          />
        ) : null}

        {open !== null ? (
          <SentimentDetailDialog
            post={open}
            accounts={accounts}
            onGenerate={(request) => {
              setOpenId(null)
              setGeneration(request)
            }}
            onClose={() => setOpenId(null)}
          />
        ) : null}

        {generation !== null ? (
          <GenerationDialog request={generation} onClose={() => setGeneration(null)} />
        ) : null}
      </div>
    </AppLayout>
  )
}

export default Sentiment
