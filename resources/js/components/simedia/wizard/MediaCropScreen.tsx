import { useRef, useState } from 'react'

import {
  CropIcon,
  ImageSquareIcon,
  MagnifyingGlassPlusIcon,
  PlusIcon,
  SquareIcon,
  XIcon
} from '@phosphor-icons/react'

import { Button } from '@/components/ui/button'
import { Slider } from '@/components/ui/slider'
import { DEFAULT_FRAMING, normalizeFraming } from '@/lib/wizard'
import { cn } from '@/lib/utils'
import type { MediaFraming, WizardAspect, WizardMedia } from '@/types/wizard'

const ASPECTS: { value: WizardAspect; label: string }[] = [
  { value: '4/5', label: '4:5' },
  { value: '1/1', label: '1:1' }
]

/**
 * Crop screen after media is chosen.
 *
 * One canvas fills the step; the controls sit in a single bar beneath it, never overlapping the
 * photo. That is the opposite of the source screen, whose floating gradient toolbar covered the
 * bottom third of the image — at 396×439 that toolbar would have hidden the crop itself.
 *
 * The frame is a fixed 4:5 or 1:1 box; the photo moves and scales behind it. Drag to reposition,
 * the zoom slider to scale.
 */
export const MediaCropScreen = ({
  media,
  activeIndex,
  aspect,
  onActiveIndexChange,
  onFramingChange,
  onAspectChange,
  onAddFiles,
  onRemove
}: {
  media: WizardMedia[]
  activeIndex: number
  aspect: WizardAspect
  onActiveIndexChange: (index: number) => void
  onFramingChange: (index: number, framing: MediaFraming) => void
  onAspectChange: (aspect: WizardAspect) => void
  onAddFiles: (files: File[]) => void
  onRemove: (id: string) => void
}) => {
  const inputRef = useRef<HTMLInputElement>(null)
  const frameRef = useRef<HTMLDivElement>(null)
  const [panel, setPanel] = useState<'crop' | 'zoom' | null>(null)
  const [galleryOpen, setGalleryOpen] = useState(false)
  const [message, setMessage] = useState<string | null>(null)

  const total = media.length
  const safeIndex = Math.min(activeIndex, Math.max(0, total - 1))
  const active = media[safeIndex] ?? null
  const frame = active?.framing ?? DEFAULT_FRAMING
  const square = aspect === '1/1'

  const drag = useRef<{
    pointerId: number
    startX: number
    startY: number
    startFrameX: number
    startFrameY: number
    width: number
    height: number
  } | null>(null)

  const patchFrame = (changes: Partial<MediaFraming>) => {
    if (!active) {
      return
    }

    onFramingChange(safeIndex, normalizeFraming({ ...frame, ...changes }))
  }

  const handlePointerDown = (event: React.PointerEvent<HTMLDivElement>) => {
    if (event.button !== 0 || !frameRef.current || !active) {
      return
    }

    const box = frameRef.current.getBoundingClientRect()

    drag.current = {
      pointerId: event.pointerId,
      startX: event.clientX,
      startY: event.clientY,
      startFrameX: frame.x,
      startFrameY: frame.y,
      width: box.width,
      height: box.height
    }

    event.currentTarget.setPointerCapture(event.pointerId)
  }

  const handlePointerMove = (event: React.PointerEvent<HTMLDivElement>) => {
    const start = drag.current

    if (!start || start.pointerId !== event.pointerId || start.width === 0 || start.height === 0) {
      return
    }

    patchFrame({
      x: start.startFrameX - ((event.clientX - start.startX) / start.width) * 100,
      y: start.startFrameY - ((event.clientY - start.startY) / start.height) * 100
    })
  }

  const handlePointerUp = (event: React.PointerEvent<HTMLDivElement>) => {
    if (drag.current?.pointerId === event.pointerId) {
      drag.current = null
    }
  }

  const acceptFiles = (files: FileList | null) => {
    if (!files) {
      return
    }

    const images = Array.from(files).filter((file) => file.type.startsWith('image/'))

    if (images.length === 0) {
      setMessage('Choose an image file.')

      return
    }

    setMessage(null)
    onAddFiles(images)
  }

  return (
    <div className='flex h-full min-h-0 flex-col gap-2'>
      <div className='bg-muted relative flex min-h-0 flex-1 items-center justify-center overflow-hidden rounded-lg'>
        {active && (
          <div
            ref={frameRef}
            role='img'
            aria-label={`Photo ${safeIndex + 1} of ${total}`}
            className={cn('relative touch-none overflow-hidden bg-foreground/90', square ? 'aspect-square h-full' : 'aspect-[4/5] h-full')}
            onPointerDown={handlePointerDown}
            onPointerMove={handlePointerMove}
            onPointerUp={handlePointerUp}
            onPointerCancel={handlePointerUp}
          >
            <img
              src={active.url}
              alt=''
              aria-hidden='true'
              draggable={false}
              className='absolute inset-0 size-full select-none object-cover'
              style={{
                objectPosition: `${frame.x}% ${frame.y}%`,
                transform: `scale(${frame.zoom})`,
                transformOrigin: 'center'
              }}
            />
          </div>
        )}

        {total > 1 && (
          <div className='absolute bottom-2 left-1/2 flex -translate-x-1/2 gap-1.5'>
            {media.map((item, index) => (
              <button
                key={item.id}
                type='button'
                onClick={() => onActiveIndexChange(index)}
                aria-current={index === safeIndex ? 'true' : undefined}
                aria-label={`Photo ${index + 1}`}
                className={cn(
                  'size-2 rounded-full transition-colors',
                  index === safeIndex ? 'bg-foreground' : 'bg-foreground/30'
                )}
              />
            ))}
          </div>
        )}
      </div>

      <div className='flex shrink-0 items-center justify-between gap-2'>
        <div className='flex items-center gap-1'>
          <Button
            type='button'
            variant={panel === 'crop' ? 'secondary' : 'ghost'}
            size='icon-sm'
            className='size-9'
            aria-label='Aspect ratio'
            aria-pressed={panel === 'crop'}
            onClick={() => setPanel((current) => (current === 'crop' ? null : 'crop'))}
          >
            <CropIcon aria-hidden='true' />
          </Button>

          <Button
            type='button'
            variant={panel === 'zoom' ? 'secondary' : 'ghost'}
            size='icon-sm'
            className='size-9'
            aria-label='Zoom'
            aria-pressed={panel === 'zoom'}
            onClick={() => setPanel((current) => (current === 'zoom' ? null : 'zoom'))}
          >
            <MagnifyingGlassPlusIcon aria-hidden='true' />
          </Button>

          <Button
            type='button'
            variant={galleryOpen ? 'secondary' : 'ghost'}
            size='icon-sm'
            className='size-9'
            aria-label={galleryOpen ? 'Close photo list' : 'Open photo list'}
            aria-expanded={galleryOpen}
            onClick={() => setGalleryOpen((current) => !current)}
          >
            <ImageSquareIcon aria-hidden='true' />
          </Button>
        </div>

        <span className='text-muted-foreground font-mono text-xs tabular-nums'>
          {safeIndex + 1} / {total}
        </span>
      </div>

      {panel === 'crop' && (
        <div className='flex shrink-0 items-center gap-1'>
          {ASPECTS.map((item) => (
            <Button
              key={item.value}
              type='button'
              variant={aspect === item.value ? 'secondary' : 'outline'}
              size='sm'
              className='h-8 flex-1 rounded-md text-xs'
              aria-pressed={aspect === item.value}
              onClick={() => {
                onAspectChange(item.value)

                if (item.value === '1/1') {
                  onFramingChange(safeIndex, { ...DEFAULT_FRAMING })
                }

                setPanel(null)
              }}
            >
              <SquareIcon aria-hidden='true' className='size-3.5' />
              {item.label}
            </Button>
          ))}
        </div>
      )}

      {panel === 'zoom' && (
        <div className='flex shrink-0 items-center gap-3'>
          <span className='text-muted-foreground shrink-0 text-xs'>Zoom</span>
          <Slider
            value={[Math.round(frame.zoom * 100)]}
            min={100}
            max={300}
            step={1}
            onValueChange={(next) => {
              const first = Array.isArray(next) ? next[0] : next

              if (typeof first === 'number') {
                patchFrame({ zoom: first / 100 })
              }
            }}
            aria-label='Zoom photo'
            className='min-w-0 flex-1'
          />
          <span className='text-muted-foreground w-10 shrink-0 text-right font-mono text-xs tabular-nums'>
            {Math.round(frame.zoom * 100)}%
          </span>
        </div>
      )}

      {galleryOpen && (
        <div className='flex shrink-0 flex-wrap items-center gap-2'>
          {media.map((item, index) => (
            <div key={item.id} className='relative'>
              <button
                type='button'
                onClick={() => onActiveIndexChange(index)}
                aria-current={index === safeIndex ? 'true' : undefined}
                aria-label={`Choose photo ${index + 1}`}
                className={cn(
                  'block size-12 overflow-hidden rounded-md border-2 transition-colors',
                  index === safeIndex ? 'border-primary' : 'border-transparent'
                )}
              >
                <img src={item.url} alt='' className='size-full object-cover' />
              </button>
              <Button
                type='button'
                variant='ghost'
                size='icon-xs'
                aria-label={`Remove photo ${index + 1}`}
                onClick={() => onRemove(item.id)}
                className='bg-background absolute -top-1.5 -right-1.5 size-5 rounded-full border p-0'
              >
                <XIcon aria-hidden='true' className='size-3' />
              </Button>
            </div>
          ))}

          {total < 5 && (
            <button
              type='button'
              aria-label='Add photo'
              onClick={() => inputRef.current?.click()}
              className='border-border text-muted-foreground hover:bg-muted flex size-12 items-center justify-center rounded-md border border-dashed transition-colors'
            >
              <PlusIcon aria-hidden='true' className='size-5' />
            </button>
          )}
        </div>
      )}

      {total === 2 && (
        <p role='status' className='text-muted-foreground shrink-0 text-xs'>
          A carousel needs at least 3 slides. Add one more photo.
        </p>
      )}

      {message && (
        <p role='alert' className='text-destructive shrink-0 text-xs'>
          {message}
        </p>
      )}

      <input
        ref={inputRef}
        type='file'
        accept='image/*'
        multiple
        hidden
        onChange={(event) => {
          acceptFiles(event.target.files)
          event.target.value = ''
        }}
      />
    </div>
  )
}

export default MediaCropScreen
