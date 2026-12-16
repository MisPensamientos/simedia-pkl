import { useRef, useState } from 'react'

import {
  CaretLeftIcon,
  CaretRightIcon,
  ClockIcon,
  EyeIcon,
  FilmStripIcon,
  ImageSquareIcon,
  PaperPlaneTiltIcon,
  PlayIcon,
  SpinnerGapIcon,
  StackIcon,
  TrashIcon,
  UploadSimpleIcon
} from '@phosphor-icons/react'

import { useLocale } from '@/components/LocaleProvider'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { ScrollArea } from '@/components/ui/scroll-area'
import { Switch } from '@/components/ui/switch'
import { Textarea } from '@/components/ui/textarea'
import { apiHeaders, uploadMediaBlob } from '@/lib/http'
import { displayMediaUrl } from '@/lib/media-preview'
import { cn } from '@/lib/utils'
import { captureVideoCover } from '@/lib/video'

export type UploadedBatchMedia = {
  id: string
  url: string
  previewUrl: string
  kind: 'image' | 'video'
  name: string
  coverUrl: string | null
}

export type AutoPublishMode = 'review' | 'publish' | 'stagger'

const MAX_UPLOAD_ITEMS = 5
const STAGGER_CHOICES = [5, 10, 15, 30] as const

const STANCES = [
  { value: 'neutral', label: 'Neutral' },
  { value: 'pro', label: 'Pro' },
  { value: 'contra', label: 'Contra' }
] as const

const uploadRawFile = async (file: File): Promise<{ url: string; kind: 'image' | 'video' }> => {
  const body = new FormData()
  body.append('file', file, file.name)

  const response = await fetch('/api/v1/media', {
    method: 'POST',
    headers: apiHeaders(false),
    body
  })

  const payload = (await response.json().catch(() => null)) as {
    data?: { url?: string; kind?: 'image' | 'video' }
    message?: string
    errors?: Record<string, string[]>
  } | null

  if (!response.ok || typeof payload?.data?.url !== 'string') {
    const reason = Object.values(payload?.errors ?? {})[0]?.[0] ?? payload?.message
    throw new Error(reason ?? `Media upload failed (HTTP ${response.status}).`)
  }

  return {
    url: payload.data.url,
    kind: payload.data.kind === 'video' ? 'video' : 'image'
  }
}

const uploadCapturedVideoCover = async (file: File): Promise<string | null> => {
  const localUrl = URL.createObjectURL(file)

  try {
    const coverDataUrl = await captureVideoCover(localUrl, '9/16')
    const blob = await (await fetch(coverDataUrl)).blob()

    return await uploadMediaBlob(blob, 'reel-cover.jpg', 'The video cover could not be uploaded.')
  } catch {
    return null
  } finally {
    URL.revokeObjectURL(localUrl)
  }
}

export const formatLabelForUploads = (media: UploadedBatchMedia[]): 'Single Image' | 'Carousel' | 'Reels' => {
  if (media.length === 1 && media[0]?.kind === 'video') {
    return 'Reels'
  }

  return media.length > 1 ? 'Carousel' : 'Single Image'
}

/**
 * Upload media step for multi-account (or single-account) posting:
 * operator drops photo, carousel (2-5), or video (Reels), enters the shared context, and picks
 * whether to review drafts first or auto-publish / staggered-schedule to all selected accounts
 * with varied AI copy per account.
 */
export const CreateUploadStep = ({
  media,
  title,
  context,
  stance,
  customInstructions,
  applyTemplate,
  autoPublishMode,
  staggerMinutes,
  accountCount,
  contentBank,
  uploading,
  onMediaChange,
  onTitleChange,
  onContextChange,
  onStanceChange,
  onCustomInstructionsChange,
  onApplyTemplateChange,
  onAutoPublishModeChange,
  onStaggerMinutesChange,
  onUploadingChange
}: {
  media: UploadedBatchMedia[]
  title: string
  context: string
  stance: 'neutral' | 'pro' | 'contra'
  customInstructions: string
  applyTemplate: boolean
  autoPublishMode: AutoPublishMode
  staggerMinutes: number
  accountCount: number
  contentBank: boolean
  uploading: boolean
  onMediaChange: (next: UploadedBatchMedia[]) => void
  onTitleChange: (value: string) => void
  onContextChange: (value: string) => void
  onStanceChange: (value: 'neutral' | 'pro' | 'contra') => void
  onCustomInstructionsChange: (value: string) => void
  onApplyTemplateChange: (value: boolean) => void
  onAutoPublishModeChange: (value: AutoPublishMode) => void
  onStaggerMinutesChange: (value: number) => void
  onUploadingChange: (busy: boolean) => void
}) => {
  const { t, tText } = useLocale()
  const inputRef = useRef<HTMLInputElement>(null)
  const [dragging, setDragging] = useState(false)
  const [uploadError, setUploadError] = useState<string | null>(null)

  const detectedFormat = formatLabelForUploads(media)
  const remainingSlots = Math.max(0, MAX_UPLOAD_ITEMS - media.length)

  const handleFiles = async (fileList: FileList | File[]) => {
    const incoming = Array.from(fileList)
    if (incoming.length === 0) {
      return
    }

    const slice = incoming.slice(0, remainingSlots)
    if (slice.length === 0) {
      setUploadError(t('Maximum {max} media items per post.', { max: MAX_UPLOAD_ITEMS }))

      return
    }

    setUploadError(null)
    onUploadingChange(true)

    try {
      const added: UploadedBatchMedia[] = []

      for (const file of slice) {
        const uploaded = await uploadRawFile(file)
        const coverUrl = uploaded.kind === 'video' ? await uploadCapturedVideoCover(file) : null
        const previewUrl =
          displayMediaUrl(coverUrl ?? uploaded.url) ?? uploaded.url

        added.push({
          id: `up-${Date.now()}-${Math.random().toString(36).slice(2, 8)}`,
          url: uploaded.url,
          previewUrl,
          kind: uploaded.kind,
          name: file.name,
          coverUrl
        })
      }

      onMediaChange([...media, ...added])
    } catch (caught) {
      setUploadError(caught instanceof Error ? caught.message : t('The media could not be uploaded.'))
    } finally {
      onUploadingChange(false)
      if (inputRef.current !== null) {
        inputRef.current.value = ''
      }
    }
  }

  const moveItem = (from: number, to: number) => {
    if (to < 0 || to >= media.length) {
      return
    }

    const next = [...media]
    const [moved] = next.splice(from, 1)
    next.splice(to, 0, moved)
    onMediaChange(next)
  }

  const removeItem = (id: string) => {
    onMediaChange(media.filter((item) => item.id !== id))
  }

  const deliveryOptions: {
    value: AutoPublishMode
    label: string
    description: string
    icon: typeof EyeIcon
  }[] = [
    {
      value: 'review',
      label: 'Review before posting',
      description: 'Inspect each account’s varied copy in the editor first',
      icon: EyeIcon
    },
    {
      value: 'publish',
      label: 'Auto-publish to all',
      description: 'Queue publication immediately after AI finishes writing',
      icon: PaperPlaneTiltIcon
    },
    {
      value: 'stagger',
      label: 'Auto-schedule staggered',
      description: 'Spread posts automatically with a gap between accounts',
      icon: ClockIcon
    }
  ]

  return (
    <ScrollArea className='min-h-0 flex-1 overflow-hidden'>
      <div className='flex flex-col gap-5 p-5'>
        <input
          ref={inputRef}
          type='file'
          accept='image/jpeg,image/png,image/webp,video/mp4,video/quicktime'
          multiple
          hidden
          onChange={(event) => {
            if (event.target.files) {
              void handleFiles(event.target.files)
            }
          }}
        />

        {/* Media upload & preview */}
        <section className='flex flex-col gap-2.5'>
          <div className='flex flex-wrap items-center justify-between gap-2'>
            <div>
              <p className='text-foreground text-sm font-medium'>{t('Photo, carousel, or video')}</p>
              <p className='text-muted-foreground text-xs'>
                {t('Upload 1 photo (Single Image), 2–5 photos/videos (Carousel), or 1 video (Reels).')}
              </p>
            </div>

            {media.length > 0 ? (
              <Badge variant='secondary' className='gap-1.5 text-xs font-normal'>
                {detectedFormat === 'Reels' ? (
                  <FilmStripIcon aria-hidden='true' className='size-3.5' />
                ) : detectedFormat === 'Carousel' ? (
                  <StackIcon aria-hidden='true' className='size-3.5' />
                ) : (
                  <ImageSquareIcon aria-hidden='true' className='size-3.5' />
                )}
                {detectedFormat === 'Carousel'
                  ? t('Carousel · {count} slides', { count: media.length })
                  : detectedFormat}
              </Badge>
            ) : null}
          </div>

          {uploadError !== null ? (
            <p
              role='alert'
              className='border-destructive/40 bg-destructive/10 text-destructive rounded-lg border px-3 py-2 text-xs'
            >
              {uploadError}
            </p>
          ) : null}

          {media.length === 0 ? (
            <button
              type='button'
              disabled={uploading}
              onClick={() => inputRef.current?.click()}
              onDragOver={(event) => {
                event.preventDefault()
                setDragging(true)
              }}
              onDragLeave={() => setDragging(false)}
              onDrop={(event) => {
                event.preventDefault()
                setDragging(false)
                if (event.dataTransfer.files?.length) {
                  void handleFiles(event.dataTransfer.files)
                }
              }}
              className={cn(
                'border-border hover:border-foreground/30 hover:bg-muted/40 focus-visible:ring-ring flex min-h-36 w-full cursor-pointer flex-col items-center justify-center gap-2 rounded-xl border border-dashed px-5 py-6 text-center transition-colors focus-visible:ring-2 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-60',
                dragging && 'border-primary bg-primary/5'
              )}
            >
              {uploading ? (
                <>
                  <SpinnerGapIcon aria-hidden='true' className='text-primary size-6 animate-spin' />
                  <span className='text-foreground text-sm font-medium'>{t('Uploading media…')}</span>
                </>
              ) : (
                <>
                  <UploadSimpleIcon aria-hidden='true' className='text-muted-foreground size-6' />
                  <span className='text-foreground text-sm font-medium'>
                    {t('Drop photo, carousel, or video here — or click to browse')}
                  </span>
                  <span className='text-muted-foreground text-xs'>
                    {t('JPG, PNG, WebP (max 10 MB) or MP4, MOV (max 300 MB) · up to 5 items')}
                  </span>
                </>
              )}
            </button>
          ) : (
            <div
              onDragOver={(event) => {
                event.preventDefault()
                setDragging(true)
              }}
              onDragLeave={() => setDragging(false)}
              onDrop={(event) => {
                event.preventDefault()
                setDragging(false)
                if (event.dataTransfer.files?.length) {
                  void handleFiles(event.dataTransfer.files)
                }
              }}
              className={cn(
                'grid grid-cols-2 gap-2.5 sm:grid-cols-3 md:grid-cols-5',
                dragging && 'ring-primary rounded-xl ring-2 ring-offset-2'
              )}
            >
              {media.map((item, idx) => (
                <div
                  key={item.id}
                  className='border-border bg-muted/40 relative flex flex-col overflow-hidden rounded-lg border'
                >
                  <div className='bg-muted relative aspect-[4/5] w-full overflow-hidden'>
                    {item.kind === 'video' && !item.coverUrl ? (
                      <video
                        src={displayMediaUrl(item.url) ?? item.url}
                        muted
                        playsInline
                        preload='metadata'
                        className='size-full object-cover'
                      />
                    ) : (
                      <img
                        src={item.previewUrl}
                        alt={item.name}
                        className='size-full object-cover'
                      />
                    )}

                    <span className='bg-background/90 text-foreground absolute top-1.5 left-1.5 inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[10px] font-semibold tabular-nums backdrop-blur'>
                      {idx + 1}
                      {item.kind === 'video' ? <PlayIcon aria-hidden='true' className='size-2.5' weight='fill' /> : null}
                    </span>

                    <Button
                      type='button'
                      size='icon-xs'
                      variant='secondary'
                      aria-label={t('Remove')}
                      onClick={() => removeItem(item.id)}
                      className='bg-background/90 hover:bg-background text-muted-foreground hover:text-destructive absolute top-1.5 right-1.5 size-6 rounded-full'
                    >
                      <TrashIcon aria-hidden='true' className='size-3.5' />
                    </Button>
                  </div>

                  {media.length > 1 ? (
                    <div className='border-border bg-card flex items-center justify-between border-t px-1 py-1'>
                      <Button
                        type='button'
                        size='icon-xs'
                        variant='ghost'
                        aria-label={t('Move left')}
                        disabled={idx === 0}
                        onClick={() => moveItem(idx, idx - 1)}
                        className='size-6'
                      >
                        <CaretLeftIcon aria-hidden='true' className='size-3.5' />
                      </Button>
                      <span className='text-muted-foreground truncate px-1 text-[10px]'>{item.name}</span>
                      <Button
                        type='button'
                        size='icon-xs'
                        variant='ghost'
                        aria-label={t('Move right')}
                        disabled={idx === media.length - 1}
                        onClick={() => moveItem(idx, idx + 1)}
                        className='size-6'
                      >
                        <CaretRightIcon aria-hidden='true' className='size-3.5' />
                      </Button>
                    </div>
                  ) : null}
                </div>
              ))}

              {remainingSlots > 0 ? (
                <button
                  type='button'
                  disabled={uploading}
                  onClick={() => inputRef.current?.click()}
                  className='border-border hover:border-foreground/30 hover:bg-muted/50 focus-visible:ring-ring flex aspect-[4/5] cursor-pointer flex-col items-center justify-center gap-1.5 rounded-lg border border-dashed p-3 text-center transition-colors focus-visible:ring-2 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-50'
                >
                  {uploading ? (
                    <SpinnerGapIcon aria-hidden='true' className='text-primary size-5 animate-spin' />
                  ) : (
                    <UploadSimpleIcon aria-hidden='true' className='text-muted-foreground size-5' />
                  )}
                  <span className='text-muted-foreground text-xs font-medium'>
                    {uploading ? t('Uploading…') : t('Add slide')}
                  </span>
                </button>
              ) : null}
            </div>
          )}
        </section>

        {/* Shared context */}
        <section className='border-border grid gap-3 border-t pt-4 md:grid-cols-2'>
          <div className='flex flex-col gap-1.5 md:col-span-2'>
            <Label htmlFor='upload-context' className='text-xs font-medium'>
              {t('Post context / key points')}
            </Label>
            <Textarea
              id='upload-context'
              value={context}
              onChange={(event) => onContextChange(event.target.value)}
              rows={3}
              maxLength={6000}
              placeholder={t(
                'Describe the story, facts, event, or key message. AI will keep this exact context while writing varied captions and angles for every selected account…'
              )}
              className='text-sm'
            />
          </div>

          <div className='flex flex-col gap-1.5'>
            <Label htmlFor='upload-title' className='text-xs font-medium'>
              {t('Topic title (optional)')}
            </Label>
            <Input
              id='upload-title'
              value={title}
              onChange={(event) => onTitleChange(event.target.value)}
              maxLength={180}
              placeholder={t('e.g. Grand opening cabang baru di Banjarmasin')}
              className='h-9 text-sm'
            />
          </div>

          <div className='flex flex-col gap-1.5'>
            <span className='text-xs font-medium'>{t('Angle / Stance')}</span>
            <div role='group' aria-label={t('Angle / Stance')} className='grid grid-cols-3 gap-1.5'>
              {STANCES.map((option) => {
                const active = stance === option.value

                return (
                  <button
                    key={option.value}
                    type='button'
                    aria-pressed={active}
                    onClick={() => onStanceChange(option.value)}
                    className={cn(
                      'h-9 cursor-pointer rounded-lg border text-xs font-medium transition-colors',
                      active
                        ? 'border-primary bg-primary text-primary-foreground'
                        : 'border-border bg-background text-muted-foreground hover:text-foreground'
                    )}
                  >
                    {tText(option.label)}
                  </button>
                )
              })}
            </div>
          </div>

          <div className='flex flex-col gap-1.5 md:col-span-2'>
            <Label htmlFor='upload-instructions' className='text-xs font-medium'>
              {t('AI instructions (optional)')}
            </Label>
            <Input
              id='upload-instructions'
              value={customInstructions}
              onChange={(event) => onCustomInstructionsChange(event.target.value)}
              maxLength={1000}
              placeholder={t('Optional tone, call-to-action, or wording notes for all accounts…')}
              className='h-9 text-xs'
            />
          </div>
        </section>

        {/* Template toggle & posting mode */}
        <section className='border-border flex flex-col gap-4 border-t pt-4'>
          <label className='border-border bg-muted/30 flex cursor-pointer items-center justify-between gap-3 rounded-lg border px-3.5 py-2.5'>
            <span className='flex flex-col gap-0.5'>
              <span className='text-foreground text-xs font-medium'>{t('Apply account template overlay')}</span>
              <span className='text-muted-foreground text-[11px]'>
                {t('Turn off to post your uploaded photo/video cleanly without text frames on top.')}
              </span>
            </span>
            <Switch checked={applyTemplate} onCheckedChange={onApplyTemplateChange} />
          </label>

          {!contentBank ? (
            <div className='flex flex-col gap-2'>
              <p className='text-foreground text-xs font-medium'>{t('After AI generates varied copy')}</p>
              <div className='grid gap-2 sm:grid-cols-3'>
                {deliveryOptions.map((option) => {
                  const active = autoPublishMode === option.value

                  return (
                    <button
                      key={option.value}
                      type='button'
                      aria-pressed={active}
                      onClick={() => onAutoPublishModeChange(option.value)}
                      className={cn(
                        'focus-visible:ring-ring flex cursor-pointer flex-col gap-1 rounded-lg border p-3 text-left transition-colors focus-visible:ring-2 focus-visible:outline-none',
                        active
                          ? 'border-primary bg-primary/5'
                          : 'border-border bg-background hover:bg-muted/40'
                      )}
                    >
                      <span className='flex items-center gap-1.5 text-xs font-semibold'>
                        <option.icon aria-hidden='true' className='size-3.5 shrink-0' />
                        {tText(option.label)}
                      </span>
                      <span className='text-muted-foreground text-[11px] leading-4'>
                        {tText(option.description)}
                      </span>
                    </button>
                  )
                })}
              </div>

              {autoPublishMode === 'stagger' ? (
                <div className='bg-muted/40 flex flex-wrap items-center justify-between gap-2 rounded-lg px-3 py-2 text-xs'>
                  <span className='text-muted-foreground'>{t('Gap between accounts')}</span>
                  <div className='flex items-center gap-1'>
                    {STAGGER_CHOICES.map((minutes) => (
                      <button
                        key={minutes}
                        type='button'
                        aria-pressed={staggerMinutes === minutes}
                        onClick={() => onStaggerMinutesChange(minutes)}
                        className={cn(
                          'cursor-pointer rounded-full px-2.5 py-1 text-xs font-medium tabular-nums transition-colors',
                          staggerMinutes === minutes
                            ? 'bg-primary text-primary-foreground'
                            : 'bg-background text-muted-foreground hover:text-foreground border-border border'
                        )}
                      >
                        {t('{minutes} min', { minutes })}
                      </button>
                    ))}
                  </div>
                </div>
              ) : null}
            </div>
          ) : null}

          <div className='bg-muted/40 text-muted-foreground flex flex-wrap items-center gap-x-2 gap-y-1 rounded-lg px-3 py-2 text-xs'>
            <span className='text-foreground font-medium'>
              {contentBank
                ? t('Content Bank (1 draft)')
                : accountCount === 1
                  ? t('1 account')
                  : t('{count} accounts', { count: accountCount })}
            </span>
            <span>·</span>
            <span>{detectedFormat}</span>
            <span>·</span>
            <span>{t('Varied AI copy per account, same context')}</span>
          </div>
        </section>
      </div>
    </ScrollArea>
  )
}

export default CreateUploadStep
