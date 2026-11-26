import { useRef, useState, type ChangeEvent, type DragEvent, type FormEvent } from 'react'

import {
  GlobeIcon,
  ImageSquareIcon,
  SparkleIcon,
  SpinnerGapIcon,
  UploadSimpleIcon,
  VideoCameraIcon,
  WarningCircleIcon
} from '@phosphor-icons/react'

import { useLocale } from '@/components/LocaleProvider'
import { ImageStylePopover } from '@/components/simedia/create/ImageStylePicker'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { ScrollArea } from '@/components/ui/scroll-area'
import { Skeleton } from '@/components/ui/skeleton'
import { Textarea } from '@/components/ui/textarea'
import { generateSlideImage } from '@/lib/content-generation'
import { uploadMediaBlob } from '@/lib/http'
import { useMediaScrape, type ImportedMedia, type ScrapedMediaItem } from '@/hooks/use-media-scrape'
import { cn } from '@/lib/utils'

const formatDuration = (seconds: number): string => {
  const minutes = Math.floor(seconds / 60)
  const remainder = Math.round(seconds % 60)

  return `${minutes}:${String(remainder).padStart(2, '0')}`
}

const formatDimensions = (item: ScrapedMediaItem): string => {
  if (item.width === null || item.height === null) {
    return 'Media'
  }

  return `${item.width}×${item.height}`
}

/**
 * The media tab: draw a new picture for this slide, or replace it with one from a URL.
 *
 * Drawing is one slide at a time on purpose — an operator who wants a different look for slide 3
 * should not pay for slides 1 and 2 again.
 */
export const DetailMediaTab = ({
  onImported,
  slideIndex = 0,
  manualMode = false,
  headline = '',
  body = '',
  caption = '',
  aspect = '4/5',
  role = 'single',
  style = 'photo',
  onStyleChange,
  onGenerated
}: {
  onImported: (media: ImportedMedia) => void
  slideIndex?: number
  contentId?: number | null
  versionId?: string | null
  manualMode?: boolean
  headline?: string
  body?: string
  caption?: string
  aspect?: string
  role?: 'single' | 'cover' | 'content' | 'cta'
  style?: string
  onStyleChange?: (value: string) => void
  onGenerated?: (url: string) => void
}) => {
  const { t, tText } = useLocale()
  const [url, setUrl] = useState('')
  const [visualPrompt, setVisualPrompt] = useState('')
  const [failedPreviews, setFailedPreviews] = useState<string[]>([])
  const [uploading, setUploading] = useState(false)
  const [uploadError, setUploadError] = useState<string | null>(null)
  const [dragging, setDragging] = useState(false)
  const fileInputRef = useRef<HTMLInputElement>(null)
  const [drawing, setDrawing] = useState(false)
  const [drawError, setDrawError] = useState<string | null>(null)
  const media = useMediaScrape()
  const hasContext =
    (manualMode && visualPrompt.trim() !== '') ||
    headline.trim() !== '' ||
    body.trim() !== '' ||
    caption.trim() !== ''
  const canDraw = onGenerated !== undefined && hasContext

  const draw = async () => {
    if (!canDraw || drawing) {
      return
    }

    setDrawing(true)
    setDrawError(null)

    try {
      const drawn = await generateSlideImage({
        prompt: manualMode ? visualPrompt : undefined,
        headline,
        body,
        caption,
        aspect,
        style,
        role,
        slideIndex
      })

      onGenerated?.(drawn)
    } catch (caught) {
      setDrawError(caught instanceof Error ? caught.message : 'The image could not be drawn.')
    } finally {
      setDrawing(false)
    }
  }

  const submit = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault()

    const value = url.trim()

    if (value === '' || media.status === 'loading') {
      return
    }

    setFailedPreviews([])
    void media.scrape(value)
  }

  const choose = async (item: ScrapedMediaItem) => {
    if (item.too_large || media.importingId !== null) {
      return
    }

    try {
      const imported = await media.importItem(item)
      onImported(imported)
    } catch {
      // The hook exposes the server's message above the grid; the picker stays open for another try.
    }
  }

  const uploadFile = async (file: File) => {
    const isImage = file.type.startsWith('image/')
    const isVideo = file.type.startsWith('video/')

    if (!isImage && !isVideo) {
      setUploadError(tText('Choose an image or video file.'))
      return
    }

    setUploading(true)
    setUploadError(null)

    try {
      const uploadedUrl = await uploadMediaBlob(file, file.name, tText('The media could not be uploaded.'))
      onImported({
        path: file.name,
        url: uploadedUrl,
        public_url: uploadedUrl,
        kind: isVideo ? 'video' : 'image',
        mime: file.type || (isVideo ? 'video/mp4' : 'image/jpeg'),
        size: file.size
      })
    } catch (caught) {
      setUploadError(caught instanceof Error ? caught.message : tText('The media could not be uploaded.'))
    } finally {
      setUploading(false)
      if (fileInputRef.current) {
        fileInputRef.current.value = ''
      }
    }
  }

  const handleFileChange = (event: ChangeEvent<HTMLInputElement>) => {
    const file = event.target.files?.[0]
    if (file) {
      void uploadFile(file)
    }
  }

  const handleDrop = (event: DragEvent<HTMLDivElement>) => {
    event.preventDefault()
    setDragging(false)
    const file = event.dataTransfer.files?.[0]
    if (file && !uploading) {
      void uploadFile(file)
    }
  }

  return (
    <div className='flex flex-col gap-3'>
      <div className='border-border flex flex-col gap-2 rounded-md border p-2.5'>
        <div className='flex items-start justify-between gap-2'>
          <div className='flex min-w-0 flex-col gap-0.5'>
            <span className='text-sm font-medium'>{t('Draw this slide')}</span>
            <span className='text-muted-foreground text-[11px] leading-4'>
              One image, in the chosen style. It replaces the picture on this slide.
            </span>
          </div>

          {onStyleChange && <ImageStylePopover value={style} onChange={onStyleChange} align='end' disabled={drawing} />}
        </div>

        {manualMode && (
          <div className='flex flex-col gap-1'>
            <label htmlFor='detail-media-visual-prompt' className='text-xs font-medium'>
              Visual prompt
            </label>
            <Textarea
              id='detail-media-visual-prompt'
              rows={2}
              value={visualPrompt}
              onChange={(event) => setVisualPrompt(event.target.value)}
              disabled={drawing}
              placeholder={t('Describe the image you want to generate for this slide...')}
              className='min-h-14 resize-none text-xs leading-5'
            />
          </div>
        )}

        <Button
          type='button'
          size='sm'
          className='h-9 gap-1.5'
          disabled={!canDraw || drawing}
          onClick={() => void draw()}
        >
          {drawing ? (
            <SpinnerGapIcon aria-hidden='true' className='size-4 animate-spin motion-reduce:animate-none' />
          ) : (
            <SparkleIcon aria-hidden='true' className='size-4' />
          )}
          {drawing ? 'Drawing…' : 'Generate'}
        </Button>

        {!canDraw && (
          <p className='text-muted-foreground text-[11px] leading-4'>
            {manualMode
              ? 'Describe the visual above or add a headline first, then this slide can be drawn.'
              : 'Add a headline or slide text first, then this slide can be drawn.'}
          </p>
        )}

        {drawError && (
          <div
            role='alert'
            className='border-destructive/40 bg-destructive/10 text-destructive flex gap-2 rounded-md border p-2 text-xs leading-5'
          >
            <WarningCircleIcon aria-hidden='true' className='mt-0.5 size-4 shrink-0' />
            <span>{drawError}</span>
          </div>
        )}
      </div>

      <form onSubmit={submit} className='flex flex-col gap-2'>
        <label htmlFor='detail-media-url' className='text-sm font-medium'>
          Replace with a URL
        </label>
        <div className='flex gap-2'>
          <Input
            id='detail-media-url'
            type='url'
            inputMode='url'
            value={url}
            onChange={(event) => setUrl(event.target.value)}
            placeholder={t('Paste an image, page, or post URL')}
            disabled={media.status === 'loading'}
            className='h-10 min-w-0'
          />
          <Button
            type='submit'
            size='sm'
            className='h-10 shrink-0'
            disabled={url.trim() === '' || media.status === 'loading'}
          >
            {media.status === 'loading' ? <SpinnerGapIcon aria-hidden='true' className='animate-spin' /> : 'Fetch'}
          </Button>
        </div>
        <p className='text-muted-foreground text-[11px] leading-4'>
          Direct files, news pages, and social links are supported.
        </p>
      </form>

      <input
        ref={fileInputRef}
        type='file'
        accept='image/*,video/*'
        className='hidden'
        onChange={handleFileChange}
      />

      {uploadError && (
        <div
          role='alert'
          className='border-destructive/40 bg-destructive/10 text-destructive flex gap-2 rounded-md border p-2.5 text-xs leading-5'
        >
          <WarningCircleIcon aria-hidden='true' className='mt-0.5 size-4 shrink-0' />
          <span>{uploadError}</span>
        </div>
      )}

      {media.error && (
        <div
          role='alert'
          className='border-destructive/40 bg-destructive/10 text-destructive flex gap-2 rounded-md border p-2.5 text-xs leading-5'
        >
          <WarningCircleIcon aria-hidden='true' className='mt-0.5 size-4 shrink-0' />
          <span>{media.error}</span>
        </div>
      )}

      {media.status === 'loading' ? (
        <div className='grid grid-cols-2 gap-2' aria-label={t('Inspecting media')}>
          {[0, 1, 2, 3].map((index) => (
            <Skeleton key={index} className='aspect-[4/5] w-full rounded-md' />
          ))}
        </div>
      ) : media.status === 'idle' && media.items.length === 0 ? (
        <div
          onDragOver={(event) => {
            event.preventDefault()
            setDragging(true)
          }}
          onDragLeave={() => setDragging(false)}
          onDrop={handleDrop}
          className={cn(
            'border-border bg-muted/40 flex flex-col items-center gap-2 rounded-md border border-dashed px-4 py-6 text-center transition-colors',
            dragging && 'border-primary bg-primary/5'
          )}
        >
          <GlobeIcon aria-hidden='true' className='text-muted-foreground size-6' />
          <p className='text-sm font-medium'>{t('Paste a link to find media')}</p>
          <p className='text-muted-foreground text-xs leading-4'>
            {tText('Or upload an image or video directly from your device.')}
          </p>
          <Button
            type='button'
            size='sm'
            variant='outline'
            className='mt-1 h-8 gap-1.5 text-xs'
            disabled={uploading}
            onClick={() => fileInputRef.current?.click()}
          >
            {uploading ? (
              <SpinnerGapIcon aria-hidden='true' className='size-3.5 animate-spin' />
            ) : (
              <UploadSimpleIcon aria-hidden='true' className='size-3.5' />
            )}
            {uploading ? tText('Uploading…') : tText('Upload media')}
          </Button>
        </div>
      ) : media.items.length > 0 ? (
        <ScrollArea className='max-h-[420px]'>
          <div className='grid grid-cols-2 gap-2 pr-1'>
            {media.items.map((item) => {
              const failed = failedPreviews.includes(item.id)
              const importing = media.importingId === item.id
              const disabled = item.too_large || media.importingId !== null
              const preview = item.preview_url ?? item.url

              return (
                <button
                  key={item.id}
                  type='button'
                  disabled={disabled}
                  title={item.reason ?? undefined}
                  onClick={() => void choose(item)}
                  className={cn(
                    'group bg-muted relative overflow-hidden rounded-md border text-left transition-colors',
                    disabled ? 'cursor-not-allowed opacity-60' : 'hover:border-primary focus-visible:ring-ring/50 focus-visible:ring-2 focus-visible:outline-none',
                    item.too_large ? 'border-destructive/40' : 'border-border'
                  )}
                >
                  <div className='relative aspect-[4/5] overflow-hidden'>
                    {failed ? (
                      <div className='text-muted-foreground flex size-full items-center justify-center'>
                        {item.kind === 'video' ? (
                          <VideoCameraIcon aria-hidden='true' className='size-7' />
                        ) : (
                          <ImageSquareIcon aria-hidden='true' className='size-7' />
                        )}
                      </div>
                    ) : (
                      <img
                        src={preview}
                        alt=''
                        loading='lazy'
                        decoding='async'
                        className='size-full object-cover'
                        onError={() => setFailedPreviews((current) => [...current, item.id])}
                      />
                    )}

                    {importing && (
                      <span className='bg-foreground/50 absolute inset-0 flex items-center justify-center'>
                        <SpinnerGapIcon aria-hidden='true' className='text-background size-6 animate-spin' />
                      </span>
                    )}
                  </div>

                  <div className='flex flex-col gap-1 p-1.5'>
                    <Badge variant={item.too_large ? 'destructive' : 'secondary'} className='max-w-full truncate'>
                      {item.kind === 'video' ? (
                        <VideoCameraIcon aria-hidden='true' className='size-3' />
                      ) : (
                        <ImageSquareIcon aria-hidden='true' className='size-3' />
                      )}
                      {item.kind === 'video'
                        ? `Video${item.duration === null ? '' : ` · ${formatDuration(item.duration)}`}`
                        : formatDimensions(item)}
                    </Badge>
                    {item.too_large && item.reason && (
                      <span className='text-destructive text-[10px] leading-3'>{item.reason}</span>
                    )}
                  </div>
                </button>
              )
            })}
          </div>
        </ScrollArea>
      ) : null}
    </div>
  )
}

export default DetailMediaTab
