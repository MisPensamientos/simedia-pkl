import { useEffect, useRef, useState } from 'react'

import {
  ArrowSquareOutIcon,
  ChatCircleIcon,
  FlipHorizontalIcon,
  HeartIcon,
  ImageSquareIcon,
  PlayIcon,
  SparkleIcon,
  XIcon
} from '@phosphor-icons/react'

import CardFlip from '@/components/kokonutui/card-flip'
import { CardIconBadge, SourcePlatformIcon } from '@/components/simedia/CardIconBadge'
import { useCreate } from '@/components/simedia/create/CreateProvider'
import CarouselArrow from '@/components/simedia/CarouselArrow'
import SlideDots from '@/components/simedia/SlideDots'
import SlideTrack from '@/components/simedia/SlideTrack'
import VideoPlayToggle from '@/components/simedia/VideoPlayToggle'
import { PostCaption } from '@/components/simedia/sentiment/PostCaption'
import { Button } from '@/components/ui/button'
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { useLocale } from '@/components/LocaleProvider'
import { ScrollArea } from '@/components/ui/scroll-area'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Textarea } from '@/components/ui/textarea'
import { useSlideSwipe } from '@/hooks/use-slide-swipe'
import { clampSlideCount } from '@/lib/ai-process'
import { formatCount } from '@/lib/analytics'
import { classifyDetailAspect, detailCardSize, type DetailCardAspect } from '@/lib/detail-card'
import { relativeTime } from '@/lib/relative-time'
import { suggestedStance } from '@/lib/sentiment'
import { draftFromContent } from '@/lib/wizard'
import type { Content, InstagramAccount } from '@/types/narvia-types'
import type { SentimentGenerationRequest, SentimentPost, SentimentStance } from '@/types/sentiment'

const STANCE_LABEL: Record<SentimentStance, string> = { contra: 'Contra', pro: 'Pro' }
const STANCE_HINT: Record<SentimentStance, string> = {
  contra: 'Create a full draft arguing against this post.',
  pro: 'Create a full draft supporting this post.'
}

/** One post as a flip card: the visual on the front, caption and generation controls on the back. */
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
  const { t, tText } = useLocale()
  const { openCreate } = useCreate()
  const [contents, setContents] = useState<{ contra: Content | null; pro: Content | null }>({
    contra: post.contra,
    pro: post.pro
  })
  const [accountId, setAccountId] = useState<number | null>(accounts[0] === undefined ? null : Number(accounts[0].id))
  const [slides, setSlides] = useState(() => Math.min(5, Math.max(1, post.slide_count)))
  const [error, setError] = useState<string | null>(null)
  const [flipped, setFlipped] = useState(false)
  const [activeSlide, setActiveSlide] = useState(0)
  const [customPromptOpen, setCustomPromptOpen] = useState(false)
  const [customPrompt, setCustomPrompt] = useState('')
  const [promptError, setPromptError] = useState<string | null>(null)
  const [detectedAspect, setDetectedAspect] = useState<DetailCardAspect | null>(null)
  const [playing, setPlaying] = useState(false)
  const videoRef = useRef<HTMLVideoElement | null>(null)

  const isVideo = post.type === 'Reels' || post.type === 'Video'
  const playableVideoUrl = typeof post.video_url === 'string' && post.video_url !== '' ? post.video_url : null
  const many = playableVideoUrl === null && post.image_urls.length > 1
  const safeSlide = Math.min(activeSlide, Math.max(0, post.image_urls.length - 1))
  const swipe = useSlideSwipe({ count: post.image_urls.length, index: safeSlide, onChange: setActiveSlide, keyboard: many && !flipped })
  const cardAspect: DetailCardAspect = post.aspect ?? detectedAspect ?? (isVideo ? '9/16' : '4/5')
  const size = detailCardSize(cardAspect)

  useEffect(() => {
    setActiveSlide(0)
    setFlipped(false)
    setPlaying(false)
    setDetectedAspect(null)
    setContents({ contra: post.contra, pro: post.pro })
  }, [post.id, post.contra, post.pro])

  useEffect(() => {
    const video = videoRef.current

    if (flipped && video !== null && !video.paused) {
      video.pause()
      setPlaying(false)
    }
  }, [flipped])

  const toggleVideoPlayback = () => {
    const video = videoRef.current

    if (video === null) {
      return
    }

    if (video.paused) {
      void video.play().catch(() => setPlaying(false))
    } else {
      video.pause()
    }
  }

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

  const selectedAccount = accounts.find((entry) => Number(entry.id) === accountId) ?? null
  const suggested = suggestedStance(post.sentiment)

  const startGeneration = (stance: SentimentStance, useCustomPrompt = false) => {
    if (useCustomPrompt && customPrompt.trim() === '') {
      setPromptError(t('Enter a custom prompt before generating.'))

      return
    }

    if (accountId === null) {
      setError(t('Connect an Instagram account before generating a draft.'))

      return
    }

    if (useCustomPrompt) {
      setCustomPromptOpen(false)
    }

    onGenerate({
      kind: 'post',
      post,
      stance,
      accountId,
      accountHandle: selectedAccount?.handle ?? '',
      slides,
      promptMode: useCustomPrompt ? 'custom' : 'auto',
      customPrompt: useCustomPrompt ? customPrompt.trim() : undefined
    })
  }

  const generateCustom = (stance: SentimentStance) => {
    if (customPrompt.trim() === '') {
      setPromptError(t('Enter a custom prompt before generating.'))

      return
    }

    if (accountId === null) {
      setPromptError(t('Connect an Instagram account before generating a draft.'))

      return
    }

    setPromptError(null)
    startGeneration(stance, true)
  }

  const openDraft = (content: Content) => {
    const handle = accounts.find((entry) => String(entry.id) === String(content.targets?.[0]?.account_id))?.handle ?? ''
    sessionStorage.setItem(`simedia:edit-draft:${content.id}`, JSON.stringify(draftFromContent(content, handle)))
    onClose()
    openCreate(content.id)
  }

  const front = (
    <div className='relative flex h-full w-full flex-col'>
      <div
        ref={swipe.viewportRef}
        role={many ? 'group' : undefined}
        aria-roledescription={many ? 'carousel' : undefined}
        aria-label={many ? t('Post by {handle}', { handle: post.handle ?? t('account') }) : undefined}
        onTouchStart={swipe.onTouchStart}
        onTouchEnd={swipe.onTouchEnd}
        onPointerDown={swipe.onPointerDown}
        onPointerMove={swipe.onPointerMove}
        onPointerUp={swipe.onPointerUp}
        onPointerCancel={swipe.onPointerCancel}
        onClickCapture={swipe.onClickCapture}
        className={`bg-muted relative min-h-0 w-full flex-1 overflow-hidden ${swipe.cursorClass}`}
      >
        {playableVideoUrl !== null ? (
          <div className='relative size-full'>
            <video
              ref={videoRef}
              src={playableVideoUrl}
              poster={post.image_urls[0] ?? undefined}
              playsInline
              preload='metadata'
              onLoadedMetadata={(event) => {
                if (post.aspect !== null && post.aspect !== undefined) {
                  return
                }

                const { videoWidth, videoHeight } = event.currentTarget

                if (videoWidth > 0 && videoHeight > 0) {
                  setDetectedAspect(classifyDetailAspect(videoWidth, videoHeight))
                }
              }}
              onPlay={() => setPlaying(true)}
              onPause={() => setPlaying(false)}
              onEnded={() => setPlaying(false)}
              className='size-full object-contain'
            />
            <VideoPlayToggle playing={playing} onToggle={toggleVideoPlayback} />
          </div>
        ) : post.image_urls.length > 0 ? (
          <SlideTrack index={safeSlide} dragOffset={swipe.dragOffset} dragging={swipe.dragging}>
            {post.image_urls.map((image, index) => (
              <div key={`${image}-${index}`} className='h-full w-full'>
                <img
                  src={image}
                  alt=''
                  decoding='async'
                  loading='lazy'
                  onLoad={(event) => {
                    if (post.aspect !== null && post.aspect !== undefined) {
                      return
                    }

                    const { naturalWidth, naturalHeight } = event.currentTarget

                    if (index === safeSlide && naturalWidth > 0 && naturalHeight > 0) {
                      setDetectedAspect(classifyDetailAspect(naturalWidth, naturalHeight))
                    }
                  }}
                  className='size-full object-contain'
                />
              </div>
            ))}
          </SlideTrack>
        ) : (
          <div className='text-muted-foreground flex h-full w-full items-center justify-center'>
            <div className='flex flex-col items-center gap-2'>
              <ImageSquareIcon aria-hidden='true' className='size-8' />
              <span className='text-xs'>{t('No image')}</span>
            </div>
          </div>
        )}

        {isVideo && playableVideoUrl === null ? (
          <CardIconBadge label={t('Video')} className='absolute right-2 bottom-2 z-20'>
            <PlayIcon aria-hidden='true' className='size-4' weight='fill' />
          </CardIconBadge>
        ) : null}

        {many ? (
          <>
            <CarouselArrow direction='left' label={t('Previous slide')} disabled={safeSlide === 0} onClick={() => setActiveSlide((value) => Math.max(0, value - 1))} />
            <CarouselArrow direction='right' label={t('Next slide')} disabled={safeSlide === post.image_urls.length - 1} onClick={() => setActiveSlide((value) => Math.min(post.image_urls.length - 1, value + 1))} />
            <div aria-live='polite' aria-atomic='true' className='bg-foreground/60 text-background absolute bottom-3 left-1/2 flex -translate-x-1/2 items-center rounded-full px-2.5 py-2 backdrop-blur'>
              <span className='sr-only'>Slide {safeSlide + 1} of {post.image_urls.length}</span>
              <SlideDots count={post.image_urls.length} index={safeSlide} onSelect={setActiveSlide} className='px-0.5' />
            </div>
          </>
        ) : null}
      </div>

      <div className='text-muted-foreground flex items-center justify-between gap-2 px-4 py-2.5'>
        <div className='flex min-w-0 items-center gap-2'>
          <SourcePlatformIcon platform={post.platform} className='text-foreground size-4' />
          <p className='truncate text-xs font-medium'>{post.handle ?? t('Unknown account')}</p>
        </div>
        <span className='flex items-center gap-1.5 text-xs'>
          Flip for details
          <FlipHorizontalIcon aria-hidden='true' className='size-3.5' />
        </span>
      </div>
    </div>
  )

  const back = (
    <div className='@container flex h-full w-full flex-col'>
      <div className='flex items-center gap-3 border-b py-3 pr-14 pl-4'>
        <div className='flex min-w-0 flex-1 flex-col gap-1'>
          <div className='flex min-w-0 items-center gap-2'>
            <SourcePlatformIcon platform={post.platform} className='text-foreground size-4' />
            <p className='truncate text-sm font-semibold'>{post.handle ?? t('Unknown account')}</p>
          </div>
          <div className='text-muted-foreground flex flex-wrap items-center gap-2 text-xs'>
            <span>{post.published_at === null ? t('Publication date unknown') : relativeTime(post.published_at)}</span>
            <span aria-hidden='true'>·</span>
            <span>{post.type}</span>
            <span aria-hidden='true'>·</span>
            <span className='inline-flex items-center gap-1'><HeartIcon aria-hidden='true' className='size-3' />{formatCount(post.likes)}</span>
            <span className='inline-flex items-center gap-1'><ChatCircleIcon aria-hidden='true' className='size-3' />{formatCount(post.comments)}</span>
          </div>
        </div>
        {post.url !== null ? (
          <a href={post.url} target='_blank' rel='noreferrer noopener' aria-label={t('Open original post')} className='text-muted-foreground hover:text-foreground flex size-8 shrink-0 items-center justify-center rounded-md'>
            <ArrowSquareOutIcon aria-hidden='true' className='size-4' />
          </a>
        ) : null}
      </div>

      <ScrollArea className='min-h-0 flex-1'>
        <div className='flex flex-col gap-4 px-4 py-4 @md:px-5 @md:py-5'>
          <PostCaption text={post.caption} />
          {post.hashtags.length > 0 ? (
            <p className='text-muted-foreground text-xs leading-relaxed'>{post.hashtags.join(' ')}</p>
          ) : null}

          <section aria-labelledby='sentiment-generation-title' className='border-border flex flex-col gap-3 border-t pt-4'>
            <h2 id='sentiment-generation-title' className='text-sm font-medium'>{t('Text generation')}</h2>

            <div className='grid grid-cols-[minmax(0,1fr)_4.5rem] gap-3 @md:grid-cols-[minmax(0,1fr)_5rem]'>
              <div className='flex flex-col gap-1.5'>
                <span className='text-muted-foreground text-xs font-medium'>{t('Create with')}</span>
                {accounts.length > 0 ? (
                  <Select value={accountId === null ? '' : String(accountId)} onValueChange={(value) => setAccountId(Number(value))}>
                    <SelectTrigger className='w-full' aria-label={t('Account for the generated draft')}>
                      <SelectValue placeholder={t('Choose an account')}>{selectedAccount === null ? t('Choose an account') : `@${selectedAccount.handle}`}</SelectValue>
                    </SelectTrigger>
                    <SelectContent>
                      {accounts.map((account) => (
                        <SelectItem key={account.id} value={String(account.id)}>
                          @{account.handle}{account.location === null ? '' : ` · ${account.location}`}
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                ) : (
                  <p className='text-muted-foreground text-sm'>{t('Connect an Instagram account before generating a draft.')}</p>
                )}
              </div>

              <div className='flex flex-col gap-1.5'>
                <label htmlFor='sentiment-slides' className='text-muted-foreground text-xs font-medium'>{t('Slides')}</label>
                <Input id='sentiment-slides' type='number' min={1} max={5} value={slides} onChange={(event) => setSlides(Number(clampSlideCount(event.target.value)) || 1)} className='w-full tabular-nums' />
              </div>
            </div>

            {error !== null ? <p role='alert' className='text-destructive text-sm'>{error}</p> : null}

            <Button type='button' size='sm' variant='outline' className='self-start' onClick={() => { setPromptError(null); setCustomPromptOpen(true) }}>
              <SparkleIcon aria-hidden='true' />
              Custom prompt
            </Button>

            <div className='grid grid-cols-1 gap-4 @md:grid-cols-2 @md:gap-5'>
              {(['contra', 'pro'] as const).map((stance) => {
                const content = contents[stance]
                const blocked = accountId === null
                const isSuggested = suggested !== null && stance === suggested
                const version = content?.versions?.find((entry) => entry.id === content.selected_version_id)
                const contentAccount = content === null ? null : accounts.find((entry) => String(entry.id) === String(content.targets?.[0]?.account_id)) ?? null

                return (
                  <section key={stance} aria-label={tText(STANCE_LABEL[stance])} className='border-border flex min-w-0 flex-col gap-2.5 border-t pt-4'>
                    <div className='flex items-center justify-between gap-2'>
                      <h3 className='text-sm font-medium'>{tText(STANCE_LABEL[stance])}</h3>
                      {isSuggested ? <span className='text-muted-foreground text-[11px]'>{t('Suggested')}</span> : null}
                    </div>

                    {content === null ? (
                      <>
                        <p className='text-muted-foreground text-xs'>{t(STANCE_HINT[stance] as never)}</p>
                        <Button type='button' size='sm' variant={isSuggested ? 'default' : 'outline'} disabled={blocked} onClick={() => startGeneration(stance)} className='w-full @md:w-auto @md:self-start'>
                          <SparkleIcon aria-hidden='true' />
                          {t('Generate {stance} content', { stance: tText(STANCE_LABEL[stance]).toLowerCase() })}
                        </Button>
                      </>
                    ) : (
                      <div className='flex flex-col gap-3'>
                        <div className='flex items-start gap-3'>
                          <div className='bg-muted h-20 w-16 shrink-0 overflow-hidden rounded-md'>
                            {content.media_url === null ? (
                              <span className='text-muted-foreground flex size-full flex-col items-center justify-center gap-1 text-[10px]'><ImageSquareIcon aria-hidden='true' className='size-4' />{t('No image')}</span>
                            ) : (
                              <img src={content.media_url} alt='' loading='lazy' className='size-full object-cover' />
                            )}
                          </div>
                          <div className='flex min-w-0 flex-1 flex-col gap-0.5'>
                            <p className='line-clamp-2 text-sm font-medium'>{version?.headline ?? content.title}</p>
                            <p className='text-muted-foreground text-xs'>{content.content_type} · {t('Draft')} · {t('needs review')}</p>
                            <p className='text-muted-foreground text-xs'>{t('With {account}', { account: contentAccount === null ? t('an unavailable account') : `@${contentAccount.handle}` })}</p>
                          </div>
                        </div>
                        <div className='flex flex-wrap gap-2'>
                          <Button type='button' size='sm' onClick={() => openDraft(content)}>{t('Open in Create')}</Button>
                          <Button type='button' size='sm' variant='ghost' disabled={blocked} onClick={() => startGeneration(stance)}><SparkleIcon aria-hidden='true' />{t('Generate again')}</Button>
                        </div>
                      </div>
                    )}
                  </section>
                )
              })}
            </div>
          </section>
        </div>
      </ScrollArea>
    </div>
  )

  return (
    <>
      <Dialog open onOpenChange={(open) => !open && onClose()}>
        <DialogContent showCloseButton={false} className='gap-0 bg-transparent p-0 ring-0 sm:max-w-none' style={{ width: size.width, maxWidth: 'calc(100vw - 2rem)' }}>
          <DialogTitle className='sr-only'>{post.handle ?? t('Sentiment post')}</DialogTitle>
          <DialogDescription className='sr-only'>{t('Post by {handle}.', { handle: post.handle ?? t('an account') })}</DialogDescription>
          <DialogClose render={<Button type='button' size='icon-sm' variant='secondary' className='bg-background/90 hover:bg-background absolute top-3 right-3 z-30 shadow-sm backdrop-blur' />}>
            <XIcon aria-hidden='true' />
            <span className='sr-only'>{t('Close')}</span>
          </DialogClose>
          <CardFlip front={front} back={back} axis='y' flipped={flipped} onFlippedChange={setFlipped} label={t('{handle}, sentiment details', { handle: post.handle ?? t('Post') })} className='aspect-auto! w-full rounded-xl' style={{ height: size.height }} />
        </DialogContent>
      </Dialog>

      <Dialog open={customPromptOpen} onOpenChange={setCustomPromptOpen}>
        <DialogContent className='sm:max-w-lg'>
          <DialogTitle>{t('Custom prompt')}</DialogTitle>
          <DialogDescription>{t('Write custom instructions for the AI, then generate a Pro or Contra draft directly.')}</DialogDescription>
          <Textarea id='sentiment-custom-prompt' value={customPrompt} maxLength={800} rows={4} onChange={(event) => { setCustomPrompt(event.target.value); setPromptError(null) }} placeholder={t('Describe the angle, tone, key points, or call-to-action you want the AI to write…')} aria-invalid={promptError !== null} />
          <p className='text-muted-foreground text-right text-[11px] tabular-nums'>{customPrompt.length} / 800</p>
          {promptError !== null ? <p role='alert' className='text-destructive text-sm'>{promptError}</p> : null}
          <div className='flex flex-wrap justify-end gap-2'>
            <Button type='button' variant='outline' onClick={() => setCustomPromptOpen(false)}>{t('Cancel')}</Button>
            <Button type='button' variant='outline' onClick={() => generateCustom('contra')}>{t('Generate Contra')}</Button>
            <Button type='button' onClick={() => generateCustom('pro')}>{t('Generate Pro')}</Button>
          </div>
        </DialogContent>
      </Dialog>
    </>
  )
}

export default SentimentDetailDialog
