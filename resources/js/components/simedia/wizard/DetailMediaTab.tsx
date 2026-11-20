import { useState } from 'react'

import {
  GlobeIcon,
  ImageSquareIcon,
  SpinnerGapIcon,
  VideoCameraIcon,
  WarningCircleIcon
} from '@phosphor-icons/react'
import { toast } from 'sonner'

import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { ScrollArea } from '@/components/ui/scroll-area'
import { Skeleton } from '@/components/ui/skeleton'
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
 * Paste a media URL, inspect it, then import exactly one candidate.
 *
 * The two-stage flow is deliberate: inspection is cheap and safe, while import writes a file to this
 * origin. Nothing is imported before the operator picks a card.
 */
export const DetailMediaTab = ({ onImported }: { onImported: (media: ImportedMedia) => void }) => {
  const [url, setUrl] = useState('')
  const [failedPreviews, setFailedPreviews] = useState<string[]>([])
  const media = useMediaScrape()

  const submit = (event: React.FormEvent<HTMLFormElement>) => {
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
      toast.success('Slide media updated.')
    } catch {
      // The hook exposes the server's message above the grid; the picker stays open for another try.
    }
  }

  return (
    <div className='flex flex-col gap-3'>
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
            placeholder='Paste an image, page, or post URL'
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
        <div className='grid grid-cols-2 gap-2' aria-label='Inspecting media'>
          {[0, 1, 2, 3].map((index) => (
            <Skeleton key={index} className='aspect-[4/5] w-full rounded-md' />
          ))}
        </div>
      ) : media.status === 'idle' && media.items.length === 0 ? (
        <div className='border-border bg-muted/40 flex flex-col items-center gap-2 rounded-md border border-dashed px-4 py-8 text-center'>
          <GlobeIcon aria-hidden='true' className='text-muted-foreground size-6' />
          <p className='text-sm font-medium'>Paste a link to find media</p>
          <p className='text-muted-foreground text-xs leading-4'>
            The URL is inspected first. You choose the image or video before anything is saved.
          </p>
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
