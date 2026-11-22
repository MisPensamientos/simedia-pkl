import { useEffect, useState } from 'react'

import {
  ArrowSquareOutIcon,
  ChatCircleIcon,
  HeartIcon,
  ImageSquareIcon,
  SparkleIcon,
  TrendDownIcon,
  TrendUpIcon
} from '@phosphor-icons/react'

import { useCreate } from '@/components/simedia/create/CreateProvider'
import { PostCaption } from '@/components/simedia/sentiment/PostCaption'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Textarea } from '@/components/ui/textarea'
import { clampSlideCount } from '@/lib/ai-process'
import { formatCount } from '@/lib/analytics'
import { relativeTime } from '@/lib/relative-time'
import { SENTIMENT_LABEL, suggestedStance } from '@/lib/sentiment'
import { cn } from '@/lib/utils'
import { draftFromContent } from '@/lib/wizard'
import type { Content, InstagramAccount } from '@/types/narvia-types'
import type { SentimentGenerationRequest, SentimentPost, SentimentStance } from '@/types/sentiment'

const STANCE_LABEL: Record<SentimentStance, string> = { contra: 'Contra', pro: 'Pro' }
const PLATFORM_LABEL: Record<string, string> = {
  instagram: 'Instagram',
  tiktok: 'TikTok',
  youtube: 'YouTube',
  x: 'X',
  facebook: 'Facebook',
  threads: 'Threads',
  vimeo: 'Vimeo',
  web: 'Web'
}
const STANCE_HINT: Record<SentimentStance, string> = {
  contra: 'Create a full draft arguing against this post.',
  pro: 'Create a full draft supporting this post.'
}

/** One post, its verdict, and a real Content draft for each stance. */
export const SentimentDetailDialog = ({
  post,
  accounts,
  onGenerate,
  onClose
}: {
  post: SentimentPost
  accounts: InstagramAccount[]
  onGenerate: (request: SentimentGenerationRequest) => void
  onClose: () => void
}) => {
  const { openCreate } = useCreate()
  const [contents, setContents] = useState<{ contra: Content | null; pro: Content | null }>({
    contra: post.contra,
    pro: post.pro
  })
  const [accountId, setAccountId] = useState<number | null>(accounts[0] === undefined ? null : Number(accounts[0].id))
  const [slides, setSlides] = useState(() => Math.min(5, Math.max(1, post.slide_count)))
  const [error, setError] = useState<string | null>(null)
  const [promptMode, setPromptMode] = useState<'auto' | 'custom'>('auto')
  const [customPrompt, setCustomPrompt] = useState('')
  const [promptError, setPromptError] = useState<string | null>(null)

  useEffect(() => {
    const current = contents.contra ?? contents.pro

    if (current === null) {
      return
    }

    const version = current.versions?.find((entry) => entry.id === current.selected_version_id)
    const count = version?.slide_bodies?.length

    if (typeof count === 'number' && count > 0) {
      setSlides(Math.min(5, Math.max(1, count)))
    }
  }, [contents])

  useEffect(() => {
    setContents({ contra: post.contra, pro: post.pro })
  }, [post.contra, post.pro])

  const startGeneration = (stance: SentimentStance) => {
    if (promptMode === 'custom' && customPrompt.trim() === '') {
      setPromptError('Enter a custom prompt or switch to Automatic.')

      return
    }

    if (accountId === null) {
      setError('Connect an Instagram account before generating a draft.')

      return
    }

    onGenerate({
      kind: 'post',
      post,
      stance,
      accountId,
      accountHandle: selectedAccount?.handle ?? '',
      slides,
      promptMode,
      customPrompt: promptMode === 'custom' ? customPrompt.trim() : undefined
    })
  }

  const openDraft = (content: Content) => {
    const handle = accounts.find((entry) => String(entry.id) === String(content.targets?.[0]?.account_id))?.handle ?? ''
    sessionStorage.setItem(`simedia:edit-draft:${content.id}`, JSON.stringify(draftFromContent(content, handle)))
    onClose()
    openCreate(content.id)
  }

  const selectedAccount = accounts.find((entry) => Number(entry.id) === accountId) ?? null
  const positive = post.sentiment === 'positive'
  const suggested = suggestedStance(post.sentiment)
  const StatusIcon = positive ? TrendUpIcon : TrendDownIcon

  return (
    <Dialog open onOpenChange={(open) => !open && onClose()}>
      <DialogContent className='flex h-[min(52rem,calc(100dvh-2rem))] flex-col overflow-hidden p-0 sm:max-w-2xl'>
        <div className='border-border flex shrink-0 flex-col gap-1 border-b p-6 pr-14'>
          <DialogTitle className='text-xl leading-7'>{post.handle ?? 'Instagram post'}</DialogTitle>
          <DialogDescription className='flex flex-wrap items-center gap-2'>
            <Badge variant='outline' className='bg-background text-foreground px-2'>
              {PLATFORM_LABEL[post.platform] ?? post.platform}
            </Badge>
            <Badge
              variant='outline'
              className={cn(
                'gap-1 border-0 px-2',
                positive ? 'bg-brand text-brand-foreground' : 'bg-destructive text-destructive-foreground'
              )}
            >
              <StatusIcon aria-hidden='true' className='size-3.5' weight='bold' />
              {SENTIMENT_LABEL[post.sentiment]}
            </Badge>
            <span>{post.published_at === null ? 'Publication date unknown' : relativeTime(post.published_at)}</span>
            <span aria-hidden='true'>·</span>
            <span>{post.type}</span>
            <span aria-hidden='true'>·</span>
            <span>
              {post.slide_count} {post.slide_count === 1 ? 'image' : 'images'}
            </span>
          </DialogDescription>
        </div>

        <div className='min-h-0 flex-1 overflow-y-auto p-6'>
          <div className='flex gap-4'>
            <div className='bg-muted relative h-24 w-32 shrink-0 overflow-hidden rounded-lg'>
              {post.image_urls[0] ? (
                <img
                  src={post.image_urls[0]}
                  alt=''
                  width={960}
                  height={720}
                  className='size-full object-cover'
                />
              ) : (
                <span className='text-muted-foreground flex size-full flex-col items-center justify-center gap-1.5 text-xs'>
                  <ImageSquareIcon aria-hidden='true' className='size-5' />
                  No image
                </span>
              )}
            </div>

            <div className='flex min-w-0 flex-1 flex-col gap-2'>
              <PostCaption text={post.caption} />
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
                    Open original post
                  </a>
                ) : null}
              </div>
            </div>
          </div>

          <section aria-labelledby='sentiment-reason' className='bg-muted flex flex-col gap-1.5 rounded-lg p-4'>
            <h2 id='sentiment-reason' className='text-sm font-medium'>
              Why {SENTIMENT_LABEL[post.sentiment].toLowerCase()}
            </h2>
            <p className='text-muted-foreground text-sm leading-6'>{post.sentiment_reason}</p>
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
              <label htmlFor='sentiment-slides' className='text-muted-foreground text-xs font-medium'>
                Slides
              </label>
              <Input
                id='sentiment-slides'
                type='number'
                min={1}
                max={5}
                value={slides}
                onChange={(event) => setSlides(Number(clampSlideCount(event.target.value)) || 1)}
                className='w-full tabular-nums'
              />
            </div>
          </div>

          <section aria-labelledby='sentiment-prompt-title' className='border-border flex flex-col gap-2 border-t pt-4'>
            <h2 id='sentiment-prompt-title' className='text-sm font-medium'>
              Text generation
            </h2>
            <div className='flex gap-2' role='group' aria-label='Text generation mode'>
              <Button
                type='button'
                size='sm'
                variant={promptMode === 'auto' ? 'default' : 'outline'}
                aria-pressed={promptMode === 'auto'}
                onClick={() => {
                  setPromptMode('auto')
                  setPromptError(null)
                }}
              >
                Automatic
              </Button>
              <Button
                type='button'
                size='sm'
                variant={promptMode === 'custom' ? 'default' : 'outline'}
                aria-pressed={promptMode === 'custom'}
                onClick={() => setPromptMode('custom')}
              >
                Custom prompt
              </Button>
            </div>
            {promptMode === 'custom' ? (
              <div className='flex flex-col gap-1.5'>
                <label htmlFor='sentiment-custom-prompt' className='text-muted-foreground text-xs font-medium'>
                  Custom prompt
                </label>
                <Textarea
                  id='sentiment-custom-prompt'
                  value={customPrompt}
                  maxLength={800}
                  rows={4}
                  onChange={(event) => {
                    setCustomPrompt(event.target.value)
                    setPromptError(null)
                  }}
                  placeholder='Describe the angle, tone, key points, or call-to-action you want the AI to write…'
                  aria-invalid={promptError !== null}
                />
                <p className='text-muted-foreground text-right text-[11px] tabular-nums'>
                  {customPrompt.length} / 800
                </p>
              </div>
            ) : null}
            {promptError !== null ? (
              <p role='alert' className='text-destructive text-sm'>
                {promptError}
              </p>
            ) : null}
          </section>

          {error !== null ? (
            <p role='alert' className='text-destructive text-sm'>
              {error}
            </p>
          ) : null}

            <div className='grid gap-5 sm:grid-cols-2'>
              {(['contra', 'pro'] as const).map((stance) => {
                const content = contents[stance]
                const blocked = accountId === null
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

                    {content === null ? (
                      <>
                        <p className='text-muted-foreground text-xs'>{STANCE_HINT[stance]}</p>
                        <Button
                          type='button'
                          size='sm'
                          variant={isSuggested ? 'default' : 'outline'}
                          disabled={blocked}
                          onClick={() => startGeneration(stance)}
                          className='self-start'
                        >
                          <SparkleIcon aria-hidden='true' />
                          Generate {STANCE_LABEL[stance].toLowerCase()} content
                        </Button>
                      </>
                    ) : (
                      <div className='flex flex-col gap-3'>
                        <div className='flex items-start gap-3'>
                          <div className='bg-muted h-20 w-16 shrink-0 overflow-hidden rounded-md'>
                            {content.media_url === null ? (
                              <span className='text-muted-foreground flex size-full flex-col items-center justify-center gap-1 text-[10px]'>
                                <ImageSquareIcon aria-hidden='true' className='size-4' />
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
                          <div className='flex min-w-0 flex-1 flex-col gap-0.5'>
                            <p className='line-clamp-2 text-sm font-medium'>{version?.headline ?? content.title}</p>
                            <p className='text-muted-foreground text-xs'>
                              {content.content_type} · Draft · needs review
                            </p>
                            <p className='text-muted-foreground text-xs'>
                              With {contentAccount === null ? 'an unavailable account' : `@${contentAccount.handle}`}
                            </p>
                          </div>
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
                            onClick={() => startGeneration(stance)}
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
      </DialogContent>
    </Dialog>
  )
}
