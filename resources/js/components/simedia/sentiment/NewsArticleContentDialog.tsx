import { useState } from 'react'

import { ArrowSquareOutIcon, ImageSquareIcon, SparkleIcon, TrendDownIcon, TrendUpIcon } from '@phosphor-icons/react'

import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { clampSlideCount } from '@/lib/ai-process'
import { relativeTime } from '@/lib/relative-time'
import { SENTIMENT_LABEL } from '@/lib/sentiment'
import type { InstagramAccount, NewsItem } from '@/types/narvia-types'
import type { SentimentGenerationRequest, SentimentStance } from '@/types/sentiment'

const STANCE_LABEL: Record<SentimentStance, string> = { contra: 'Contra', pro: 'Pro' }

/**
 * The same content pipeline as a Sentiment post, with the article itself as the subject.
 *
 * The operator picks a stance; the response seeds a Content draft, Create writes the text version,
 * and the finished draft opens in the Create wizard. No Sentiment row points at it because the
 * article is not one of the searched Instagram posts.
 */
export const NewsArticleContentDialog = ({
  article,
  accounts,
  onGenerate,
  onClose
}: {
  article: NewsItem
  accounts: InstagramAccount[]
  onGenerate: (request: SentimentGenerationRequest) => void
  onClose: () => void
}) => {
  const [accountId, setAccountId] = useState<number | null>(accounts[0] === undefined ? null : Number(accounts[0].id))
  const [slides, setSlides] = useState(1)
  const [error, setError] = useState<string | null>(null)

  const selectedAccount = accounts.find((entry) => Number(entry.id) === accountId) ?? null
  const sentiment = article.sentiment ?? null
  const sentimentPositive = sentiment === 'positive'
  const SentimentIcon = sentimentPositive ? TrendUpIcon : TrendDownIcon

  const startGeneration = (stance: SentimentStance) => {
    if (accountId === null) {
      setError('Connect an Instagram account before generating a draft.')

      return
    }

    onGenerate({
      kind: 'article',
      article,
      stance,
      accountId,
      accountHandle: selectedAccount?.handle ?? '',
      slides,
      promptMode: 'auto'
    })
  }

  return (
    <Dialog open onOpenChange={(open) => !open && onClose()}>
      <DialogContent className='max-h-[calc(100dvh-2rem)] overflow-y-auto p-0 sm:max-w-2xl'>
        <div className='border-border flex flex-col gap-1 border-b p-6 pr-14'>
          <DialogTitle className='text-xl leading-7'>{article.title}</DialogTitle>
          <DialogDescription className='flex flex-wrap items-center gap-2'>
            <Badge
              variant='outline'
              className={
                sentiment === null
                  ? 'bg-background text-muted-foreground'
                  : sentimentPositive
                    ? 'border-0 bg-brand text-brand-foreground'
                    : 'border-0 bg-destructive text-destructive-foreground'
              }
            >
              {sentiment === null ? null : <SentimentIcon aria-hidden='true' className='size-3.5' weight='bold' />}
              {sentiment === null ? 'Unrated' : SENTIMENT_LABEL[sentiment]}
            </Badge>
            <span>{article.source} · {relativeTime(article.publishedAt)}</span>
          </DialogDescription>
        </div>

        <div className='flex flex-col gap-5 p-6'>
          <div className='flex gap-4'>
            <div className='bg-muted relative h-24 w-32 shrink-0 overflow-hidden rounded-lg'>
              {article.imageUrl === null ? (
                <ImageSquareIcon aria-hidden='true' className='text-muted-foreground absolute inset-0 m-auto size-6' />
              ) : (
                <img src={article.imageUrl} alt='' className='size-full object-cover' />
              )}
            </div>
            <div className='flex min-w-0 flex-col gap-2'>
              <p className='text-muted-foreground line-clamp-4 text-sm'>{article.summary}</p>
              <a
                href={article.url}
                target='_blank'
                rel='noreferrer noopener'
                className='text-muted-foreground hover:text-foreground inline-flex items-center gap-1 text-xs'
              >
                <ArrowSquareOutIcon aria-hidden='true' className='size-3.5' />
                Open article
              </a>
            </div>
          </div>

          <section className='bg-muted flex flex-col gap-1.5 rounded-lg p-4'>
            <h2 className='text-sm font-medium'>
              {sentiment === null ? 'Sentiment' : `Why ${SENTIMENT_LABEL[sentiment].toLowerCase()}`}
            </h2>
            <p className='text-muted-foreground text-sm leading-6'>
              {article.sentimentReason ?? 'No sentiment reason yet.'}
            </p>
          </section>

          <div className='grid gap-3 sm:grid-cols-[minmax(0,1fr)_5rem]'>
            <div className='flex flex-col gap-1.5'>
              <span className='text-muted-foreground text-xs font-medium'>Create with</span>
              {accounts.length > 0 ? (
                <Select
                  value={accountId === null ? '' : String(accountId)}
                  onValueChange={(value) => setAccountId(Number(value))}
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

            <div className='flex flex-col gap-1.5'>
              <label htmlFor='article-slides' className='text-muted-foreground text-xs font-medium'>
                Slides
              </label>
              <Input
                id='article-slides'
                type='number'
                min={1}
                max={5}
                value={slides}
                onChange={(event) => setSlides(Number(clampSlideCount(event.target.value)) || 1)}
                className='w-full tabular-nums'
              />
            </div>
          </div>

          {error !== null ? (
            <p role='alert' className='text-destructive text-sm'>
              {error}
            </p>
          ) : null}

          <div className='grid gap-3 sm:grid-cols-2'>
            {(['contra', 'pro'] as const).map((stance) => {
              const blocked = accountId === null

              return (
                <div key={stance} className='border-border flex flex-col gap-2 rounded-lg border p-3'>
                  <div className='flex items-center justify-between gap-2'>
                    <span className='text-sm font-medium'>{STANCE_LABEL[stance]}</span>
                  </div>
                  <p className='text-muted-foreground text-xs'>
                    {stance === 'contra'
                      ? 'Argue against the article’s framing.'
                      : 'Support the article’s framing.'}
                  </p>
                  <Button
                    type='button'
                    size='sm'
                    variant='outline'
                    disabled={blocked}
                    onClick={() => startGeneration(stance)}
                    className='self-start'
                  >
                    <SparkleIcon aria-hidden='true' />
                    Generate {stance}
                  </Button>
                </div>
              )
            })}
          </div>
        </div>
      </DialogContent>
    </Dialog>
  )
}
