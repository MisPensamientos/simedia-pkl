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
 * Crop screen, following the shape of Instagram's create flow.
 *
 * The photo fills the step and the controls float in its corners: crop and zoom bottom-left, the
 * photo list bottom-right. Those are 40px circles instead of a bar because a bar would cover the
 * photo — the same reason Instagram moved its controls to the corners.
 *
 * Crop opens a small vertical ratio menu beside the button; zoom opens a slider; the photo list
 * expands as a strip above its button. The canvas stays in place while each opens, so the operator
 * never loses sight of what they are adjusting.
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
  const [panel, setPanel] = useState<'crop' | 'zoom' | 'photos' | null>(null)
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

  /** A 40px circle over the photo, the same affordance as the reference flow. */
  const circleClass = cn(
    'text-background flex size-10 items-center justify-center rounded-full',
    'bg-foreground/85 transition-colors hover:bg-foreground',
    'focus-visible:ring-background/60 focus-visible:ring-2 focus-visible:outline-none'
  )

  return (
    <div className='relative flex h-full min-h-0 flex-col overflow-hidden rounded-lg'>
      <div className='bg-foreground/95 relative flex min-h-0 flex-1 items-center justify-center overflow-hidden'>
        {active && (
          <div
            ref={frameRef}
            role='img'
            aria-label={`Photo ${safeIndex + 1} of ${total}`}
            className={cn(
              'relative touch-none overflow-hidden shadow-lg',
              // 1:1 fills the crop area; 4:5 keeps its frame and shows the panel ground beside it, so the
              // preview is honest about what the post will cover.
              square ? 'size-full' : 'aspect-[4/5] h-full max-h-full'
            )}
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

        <div className='absolute bottom-3 left-3 flex items-center gap-2'>
          <button
            type='button'
            aria-label='Crop'
            aria-expanded={panel === 'crop'}
            onClick={() => setPanel((current) => (current === 'crop' ? null : 'crop'))}
            className={circleClass}
          >
            <CropIcon aria-hidden='true' className='size-5' />
          </button>

          <button
            type='button'
            aria-label='Zoom'
            aria-pressed={panel === 'zoom'}
            onClick={() => setPanel((current) => (current === 'zoom' ? null : 'zoom'))}
            className={circleClass}
          >
            <MagnifyingGlassPlusIcon aria-hidden='true' className='size-5' />
          </button>
        </div>

        <button
          type='button'
          aria-label='Photos'
          aria-expanded={panel === 'photos'}
          onClick={() => setPanel((current) => (current === 'photos' ? null : 'photos'))}
          className={cn(circleClass, 'absolute right-3 bottom-3')}
        >
          <ImageSquareIcon aria-hidden='true' className='size-5' />
        </button>

        {panel === 'crop' && (
          <div
            role='menu'
            aria-label='Aspect ratio'
            className='bg-popover text-popover-foreground ring-foreground/10 absolute bottom-16 left-3 w-[72px] rounded-lg p-1 shadow-md ring-1'
          >
            {ASPECTS.map((item) => (
              <button
                key={item.value}
                type='button'
                role='menuitemradio'
                aria-checked={aspect === item.value}
                onClick={() => {
                  onAspectChange(item.value)

                  if (item.value === '1/1') {
                    onFramingChange(safeIndex, { ...DEFAULT_FRAMING })
                  }

                  setPanel(null)
                }}
                className={cn(
                  'hover:bg-muted flex h-9 w-full items-center justify-between gap-2 rounded-md px-2 text-xs transition-colors',
                  aspect === item.value ? 'bg-muted text-foreground font-medium' : 'text-muted-foreground'
                )}
              >
                <span>{item.label}</span>
                <SquareIcon aria-hidden='true' className='size-5' />
              </button>
            ))}
          </div>
        )}

        {panel === 'zoom' && (
          <div className='bg-popover text-popover-foreground ring-foreground/10 absolute bottom-16 left-16 w-44 rounded-lg p-3 shadow-md ring-1'>
            <div className='flex items-center gap-2'>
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
              <span className='text-muted-foreground w-9 shrink-0 text-right font-mono text-xs tabular-nums'>
                {Math.round(frame.zoom * 100)}%
              </span>
            </div>
          </div>
        )}

        {panel === 'photos' && (
          <div className='absolute inset-x-3 bottom-16 flex items-end gap-2 overflow-x-auto rounded-lg bg-foreground/70 p-2 backdrop-blur-sm'>
            {media.map((item, index) => (
              <div key={item.id} className='relative shrink-0'>
                <button
                  type='button'
                  onClick={() => onActiveIndexChange(index)}
                  aria-current={index === safeIndex ? 'true' : undefined}
                  aria-label={`Choose photo ${index + 1}`}
                  className={cn(
                    'block size-16 overflow-hidden rounded-md border-2 transition-colors',
                    index === safeIndex ? 'border-background' : 'border-transparent'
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
                  className='bg-foreground text-background absolute -top-1.5 -right-1.5 size-5 rounded-full p-0'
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
                className='border-background/50 text-background hover:bg-background/10 flex size-16 shrink-0 items-center justify-center rounded-md border border-dashed transition-colors'
              >
                <PlusIcon aria-hidden='true' className='size-5' />
              </button>
            )}
          </div>
        )}

      </div>

      {message && (
        <p role='alert' className='text-destructive shrink-0 px-1 pt-2 text-xs'>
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
