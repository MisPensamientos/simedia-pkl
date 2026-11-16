import { useEffect, useState } from 'react'

import {
  ArrowSquareOutIcon,
  ChatCircleIcon,
  HeartIcon,
  ImageSquareIcon,
  SparkleIcon,
  SpinnerIcon,
  TrendDownIcon,
  TrendUpIcon
} from '@phosphor-icons/react'
import { router } from '@inertiajs/react'

import { useCreate } from '@/components/simedia/create/CreateProvider'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { formatCount } from '@/lib/analytics'
import { contentRequest, generateContent } from '@/lib/content-generation'
import { relativeTime } from '@/lib/relative-time'
import { SENTIMENT_LABEL, stanceInstructions, suggestedStance } from '@/lib/sentiment'
import { cn } from '@/lib/utils'
import { draftFromContent } from '@/lib/wizard'
import type { Content, InstagramAccount, NewsItem } from '@/types/narvia-types'
import type { SentimentPost, SentimentStance } from '@/types/sentiment'

const STANCE_LABEL: Record<SentimentStance, string> = { contra: 'Contra', pro: 'Pro' }
const STANCE_HINT: Record<SentimentStance, string> = {
  contra: 'Create a full draft arguing against this post.',
  pro: 'Create a full draft supporting this post.'
}

type Phase = 'writing' | 'drawing'

/** One post, its verdict, and a real Content draft for each stance. */
export const SentimentDetailDialog = ({
  post,
  accounts,
  news,
  onClose
}: {
  post: SentimentPost
  accounts: InstagramAccount[]
  news: NewsItem[]
  onClose: () => void
}) => {
  const { openCreate } = useCreate()
  const [contents, setContents] = useState<{ contra: Content | null; pro: Content | null }>({
    contra: post.contra,
    pro: post.pro
  })
  const [accountId, setAccountId] = useState<number | null>(accounts[0] === undefined ? null : Number(accounts[0].id))
  const [articles, setArticles] = useState<NewsItem[]>(news)
  const [newsId, setNewsId] = useState<number | null>(news[0]?.id ?? null)
  const [newsSearching, setNewsSearching] = useState(false)
  const [newsError, setNewsError] = useState<string | null>(null)
  const [busy, setBusy] = useState<SentimentStance | null>(null)
  const [phase, setPhase] = useState<Phase | null>(null)
  const [error, setError] = useState<string | null>(null)

  useEffect(() => {
    setContents({ contra: post.contra, pro: post.pro })
  }, [post.contra, post.pro])

  const generate = async (stance: SentimentStance) => {
    if (accountId === null) {
      setError('Connect an Instagram account before generating a draft.')

      return
    }

    setBusy(stance)
    setPhase('writing')
    setError(null)

    try {
      const response = await contentRequest<{
        data: { content: Content; sentiment: SentimentPost }
      }>('POST', `/api/v1/sentiment-posts/${post.id}/contents`, {
        stance,
        account_id: accountId,
        news_item_id: selectedArticle?.id ?? null
      })

      const content = response.data.content
      setContents((current) => ({ ...current, [stance]: content }))

      if (content.selected_version_id === null) {
        throw new Error('The draft was saved without a text version.')
      }

      const slides =
        content.content_type === 'Carousel'
          ? Math.max(2, content.versions?.[0]?.slide_headlines?.length ?? 2)
          : 1

      await generateContent({
        contentId: content.id,
        versionId: content.selected_version_id,
        slides,
        seedMedia: content.media_url === null ? [] : [content.media_url],
        onPhase: setPhase,
        instructions: stanceInstructions(stance, selectedArticle)
      })

      router.reload({ only: ['posts'] })
    } catch (caught) {
      setError(caught instanceof Error ? caught.message : 'The draft could not be generated.')
    } finally {
      setBusy(null)
      setPhase(null)
    }
  }

  const openDraft = (content: Content) => {
    const handle = accounts.find((entry) => String(entry.id) === String(content.targets?.[0]?.account_id))?.handle ?? ''
    sessionStorage.setItem(`simedia:edit-draft:${content.id}`, JSON.stringify(draftFromContent(content, handle)))
    onClose()
    openCreate(content.id)
  }

  const findArticles = async () => {
    setNewsSearching(true)
    setNewsError(null)

    try {
      const payload = await contentRequest<{ data: NewsItem[]; warnings?: string[] }>(
        'POST',
        '/api/v1/news/search',
        { keyword: post.keyword }
      )

      setArticles(payload.data)
      setNewsId(payload.data[0]?.id ?? null)

      if (payload.data.length === 0) {
        setNewsError(payload.warnings?.[0] ?? 'No article mentions this keyword in the last 30 days.')
      }
    } catch (caught) {
      setNewsError(caught instanceof Error ? caught.message : 'The article search failed.')
    } finally {
      setNewsSearching(false)
    }
  }

  const selectedAccount = accounts.find((entry) => Number(entry.id) === accountId) ?? null
  const selectedArticle = articles.find((entry) => entry.id === newsId) ?? null
  const positive = post.sentiment === 'positive'
  const suggested = suggestedStance(post.sentiment)
  const StatusIcon = positive ? TrendUpIcon : TrendDownIcon

  return (
    <Dialog open onOpenChange={(open) => !open && onClose()}>
      <DialogContent className='max-h-[calc(100dvh-2rem)] overflow-y-auto p-0 sm:max-w-4xl'>
        <div className='border-border flex flex-col gap-1 border-b p-6 pr-14'>
          <DialogTitle className='text-xl leading-7'>{post.handle ?? 'Instagram post'}</DialogTitle>
          <DialogDescription className='flex flex-wrap items-center gap-x-3 gap-y-1'>
            <span>{post.published_at === null ? 'Publication date unknown' : relativeTime(post.published_at)}</span>
            <span aria-hidden='true'>·</span>
            <span>{post.type}</span>
            <span aria-hidden='true'>·</span>
            <span>
              {post.slide_count} {post.slide_count === 1 ? 'image' : 'images'}
            </span>
          </DialogDescription>
        </div>

        <div className='grid gap-6 p-6 lg:grid-cols-[minmax(0,0.9fr)_minmax(0,1.1fr)]'>
          <div className='flex min-w-0 flex-col gap-4'>
            <div className='bg-muted relative aspect-[4/3] overflow-hidden rounded-lg'>
              {post.image_urls[0] ? (
                <img
                  src={post.image_urls[0]}
                  alt=''
                  width={960}
                  height={720}
                  className='size-full object-cover'
                />
              ) : (
                <span className='text-muted-foreground flex size-full flex-col items-center justify-center gap-2 text-sm'>
                  <ImageSquareIcon aria-hidden='true' className='size-6' />
                  No image
                </span>
              )}
              <Badge
                variant='outline'
                className={cn(
                  'absolute top-2 left-2 gap-1 border-0 px-2',
                  positive ? 'bg-brand text-brand-foreground' : 'bg-destructive text-destructive-foreground'
                )}
              >
                <StatusIcon aria-hidden='true' className='size-3.5' weight='bold' />
                {SENTIMENT_LABEL[post.sentiment]}
              </Badge>
            </div>

            <div className='flex flex-wrap items-center gap-3 text-xs'>
              <span className='text-muted-foreground inline-flex items-center gap-1'>
                <HeartIcon aria-hidden='true' className='size-3.5' />
                <span className='font-mono tabular-nums'>{formatCount(post.likes)}</span>
                likes
              </span>
              <span className='text-muted-foreground inline-flex items-center gap-1'>
                <ChatCircleIcon aria-hidden='true' className='size-3.5' />
                <span className='font-mono tabular-nums'>{formatCount(post.comments)}</span>
                comments
              </span>
              {post.url !== null ? (
                <a
                  href={post.url}
                  target='_blank'
                  rel='noreferrer noopener'
                  className='text-muted-foreground hover:text-foreground ml-auto inline-flex items-center gap-1'
                >
                  <ArrowSquareOutIcon aria-hidden='true' className='size-3.5' />
                  Open in Instagram
                </a>
              ) : null}
            </div>

            <p className='text-sm leading-6 whitespace-pre-line'>{post.caption}</p>
          </div>

          <div className='flex min-w-0 flex-col gap-5'>
            <section aria-labelledby='sentiment-reason' className='bg-muted flex flex-col gap-1.5 rounded-lg p-4'>
              <h2 id='sentiment-reason' className='text-sm font-medium'>
                Why {SENTIMENT_LABEL[post.sentiment].toLowerCase()}
              </h2>
              <p className='text-muted-foreground text-sm leading-6'>{post.sentiment_reason}</p>
            </section>

            <div className='border-border flex flex-col gap-2 border-t pt-4'>
              <div className='flex items-center justify-between gap-2'>
                <span className='text-muted-foreground text-xs font-medium'>Reference article</span>
                <Button
                  type='button'
                  size='sm'
                  variant='ghost'
                  disabled={newsSearching || busy !== null}
                  onClick={() => void findArticles()}
                >
                  {newsSearching ? <SpinnerIcon aria-hidden='true' className='animate-spin motion-reduce:animate-none' /> : null}
                  {newsSearching ? 'Searching…' : articles.length > 0 ? 'Refresh references' : 'Find articles'}
                </Button>
              </div>
              {newsError !== null ? (
                <p role='alert' className='text-destructive text-xs'>
                  {newsError}
                </p>
              ) : null}
              {articles.length > 0 ? (
                <>
                  <Select
                    value={newsId === null ? 'none' : String(newsId)}
                    onValueChange={(value) => setNewsId(value === 'none' ? null : Number(value))}
                    disabled={busy !== null}
                  >
                    <SelectTrigger className='w-full' aria-label='Reference article for this draft'>
                      <SelectValue placeholder='No reference'>
                        {selectedArticle === null ? 'No reference' : selectedArticle.title}
                      </SelectValue>
                    </SelectTrigger>
                    <SelectContent>
                      <SelectItem value='none'>No reference</SelectItem>
                      {articles.map((article) => (
                        <SelectItem key={article.id} value={String(article.id)}>
                          {article.title} — {article.source}
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                  {selectedArticle === null ? (
                    <p className='text-muted-foreground text-xs'>
                      The draft will use the Instagram post alone.
                    </p>
                  ) : (
                    <div className='flex flex-col gap-1'>
                      <p className='text-muted-foreground line-clamp-2 text-xs'>{selectedArticle.summary}</p>
                      <a
                        href={selectedArticle.url}
                        target='_blank'
                        rel='noreferrer noopener'
                        className='text-muted-foreground hover:text-foreground inline-flex items-center gap-1 text-xs'
                      >
                        <ArrowSquareOutIcon aria-hidden='true' className='size-3.5' />
                        {selectedArticle.source}
                      </a>
                    </div>
                  )}
                </>
              ) : (
                <p className='text-muted-foreground text-xs'>
                  No matching article. Find articles from the publishers, or use the Instagram post alone.
                </p>
              )}
            </div>

            <div className='flex flex-col gap-1.5'>
              <span className='text-muted-foreground text-xs font-medium'>Create with</span>
              {accounts.length > 0 ? (
                <Select
                  value={accountId === null ? '' : String(accountId)}
                  onValueChange={(value) => setAccountId(Number(value))}
                  disabled={busy !== null}
                >
                  <SelectTrigger className='w-full' aria-label='Account for the generated draft'>
                    <SelectValue placeholder='Choose an account'>
                      {selectedAccount === null ? 'Choose an account' : `@${selectedAccount.handle}`}
                    </SelectValue>
                  </SelectTrigger>
                  <SelectContent>
                    {accounts.map((account) => (
                      <SelectItem key={account.id} value={String(account.id)}>
                        @{account.handle}
                        {account.location === null ? '' : ` · ${account.location}`}
                      </SelectItem>
                    ))}
                  </SelectContent>
                </Select>
              ) : (
                <p className='text-muted-foreground text-sm'>
                  Connect an Instagram account before generating a draft.{' '}
                  <a href='/simedia/accounts' className='text-foreground underline underline-offset-4'>
                    Open Accounts
                  </a>
                </p>
              )}
            </div>

            {error !== null ? (
              <p role='alert' className='text-destructive text-sm'>
                {error}
              </p>
            ) : null}

            <div className='grid gap-5 sm:grid-cols-2'>
              {(['contra', 'pro'] as const).map((stance) => {
                const content = contents[stance]
                const running = busy === stance
                const blocked = busy !== null || accountId === null
                const isSuggested = stance === suggested
                const version = content?.versions?.find((entry) => entry.id === content.selected_version_id)
                const contentAccount = content === null
                  ? null
                  : accounts.find((entry) => String(entry.id) === String(content.targets?.[0]?.account_id)) ?? null

                return (
                  <section
                    key={stance}
                    aria-label={STANCE_LABEL[stance]}
                    className='border-border flex min-w-0 flex-col gap-2.5 border-t pt-4'
                  >
                    <div className='flex items-center justify-between gap-2'>
                      <h3 className='text-sm font-medium'>{STANCE_LABEL[stance]}</h3>
                      {isSuggested ? <span className='text-muted-foreground text-[11px]'>Suggested</span> : null}
                    </div>

                    {running ? (
                      <div role='status' className='flex flex-col gap-2 py-2'>
                        <p className='inline-flex items-center gap-2 text-sm'>
                          <SpinnerIcon aria-hidden='true' className='size-4 animate-spin motion-reduce:animate-none' />
                          {phase === 'drawing' ? 'Drawing slides…' : 'Writing the draft…'}
                        </p>
                        <p className='text-muted-foreground text-xs'>
                          Create&apos;s AI pipeline is generating the full content.
                        </p>
                      </div>
                    ) : content === null ? (
                      <>
                        <p className='text-muted-foreground text-xs'>{STANCE_HINT[stance]}</p>
                        <Button
                          type='button'
                          size='sm'
                          variant={isSuggested ? 'default' : 'outline'}
                          disabled={blocked}
                          onClick={() => void generate(stance)}
                          className='self-start'
                        >
                          <SparkleIcon aria-hidden='true' />
                          Generate {STANCE_LABEL[stance].toLowerCase()} content
                        </Button>
                      </>
                    ) : (
                      <div className='flex flex-col gap-3'>
                        <div className='bg-muted aspect-[4/3] overflow-hidden rounded-md'>
                          {content.media_url === null ? (
                            <span className='text-muted-foreground flex size-full flex-col items-center justify-center gap-1.5 text-xs'>
                              <ImageSquareIcon aria-hidden='true' className='size-5' />
                              No image
                            </span>
                          ) : (
                            <img
                              src={content.media_url}
                              alt=''
                              loading='lazy'
                              className='size-full object-cover'
                            />
                          )}
                        </div>
                        <div className='flex flex-col gap-0.5'>
                          <p className='line-clamp-2 text-sm font-medium'>{version?.headline ?? content.title}</p>
                          <p className='text-muted-foreground text-xs'>
                            {content.content_type} · Draft · needs review
                          </p>
                          <p className='text-muted-foreground text-xs'>
                            With {contentAccount === null ? 'an unavailable account' : `@${contentAccount.handle}`}
                          </p>
                        </div>
                        <div className='flex flex-wrap gap-2'>
                          <Button type='button' size='sm' onClick={() => openDraft(content)}>
                            Open in Create
                          </Button>
                          <Button
                            type='button'
                            size='sm'
                            variant='ghost'
                            disabled={blocked}
                            onClick={() => void generate(stance)}
                          >
                            <SparkleIcon aria-hidden='true' />
                            Generate again
                          </Button>
                        </div>
                      </div>
                    )}
                  </section>
                )
              })}
            </div>
          </div>
        </div>
      </DialogContent>
    </Dialog>
  )
}
