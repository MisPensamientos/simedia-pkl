import { useEffect, useRef, useState } from 'react'

import {
  CropIcon,
  ImageSquareIcon,
  MagnifyingGlassPlusIcon,
  PauseIcon,
  PlayIcon,
  WarningCircleIcon,
  PlusIcon,
  XIcon
} from '@phosphor-icons/react'

import { Button } from '@/components/ui/button'
import { toast } from 'sonner'
import { Slider } from '@/components/ui/slider'
import { DEFAULT_FRAMING, framingStyle, framingTravelPixels, normalizeFraming, ratiosFor } from '@/lib/wizard'
import { VIDEO_INPUT_MAX_SECONDS } from '@/lib/video-limits'
import { cn } from '@/lib/utils'
import type { MediaFraming, WizardAspect, WizardFormat, WizardMedia } from '@/types/wizard'

/** Rule-of-thirds guides: two 1px lines per axis, in the canvas ink token. */
const THIRDS: { key: string; className: string }[] = [
  { key: 'vertical-left', className: 'left-1/3 border-l inset-y-0' },
  { key: 'vertical-right', className: 'left-2/3 border-l inset-y-0' },
  { key: 'horizontal-top', className: 'top-1/3 border-t inset-x-0' },
  { key: 'horizontal-bottom', className: 'top-2/3 border-t inset-x-0' }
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
  format,
  onActiveIndexChange,
  onFramingChange,
  onAspectChange,
  onAddFiles,
  onRemove,
  onReorder,
  onReplaceMedia,
  onVideoMeta,
  onClipChange,
  maxClipSeconds
}: {
  media: WizardMedia[]
  activeIndex: number
  aspect: WizardAspect
  format: WizardFormat
  onActiveIndexChange: (index: number) => void
  onFramingChange: (index: number, framing: MediaFraming) => void
  onAspectChange: (aspect: WizardAspect) => void
  onAddFiles: (files: File[]) => void
  onRemove: (id: string) => void
  onReorder: (from: number, to: number) => void
  onReplaceMedia: (id: string, file: File) => void
  onVideoMeta?: (id: string, duration: number) => void
  onClipChange?: (id: string, range: { clipStart: number; clipEnd: number }) => void
  maxClipSeconds?: number
}) => {
  const inputRef = useRef<HTMLInputElement>(null)
  const frameRef = useRef<HTMLDivElement>(null)
  const [panel, setPanel] = useState<'crop' | 'zoom' | 'photos' | null>(null)
  const [blocked, setBlocked] = useState<{ id: string; name: string } | null>(null)
  const [dragging, setDragging] = useState(false)
  const [naturalAspect, setNaturalAspect] = useState<number | null>(null)
  const [videoPlaying, setVideoPlaying] = useState(false)
  const dragMoved = useRef(false)
  const [dragIndex, setDragIndex] = useState<number | null>(null)
  const [overIndex, setOverIndex] = useState<number | null>(null)
  const videoRef = useRef<HTMLVideoElement>(null)
  const canvasRef = useRef<HTMLDivElement>(null)
  const lastAspect = useRef(aspect)
  const transitionTimer = useRef<number | null>(null)
  const [canvasSize, setCanvasSize] = useState<{ width: number; height: number } | null>(null)
  const [frameSize, setFrameSize] = useState<{ width: number; height: number } | null>(null)
  const [frameAnimating, setFrameAnimating] = useState(false)

  useEffect(() => {
    const element = canvasRef.current

    if (!element) {
      return
    }

    const measure = () => {
      const box = element.getBoundingClientRect()
      setCanvasSize({ width: box.width, height: box.height })
    }

    measure()
    const observer = new ResizeObserver(measure)
    observer.observe(element)

    return () => observer.disconnect()
  }, [])

  useEffect(() => {
    if (!canvasSize || canvasSize.width === 0 || canvasSize.height === 0) {
      return
    }

    const ratio = aspect === '1/1' ? 1 : aspect === '9/16' ? 9 / 16 : aspect === '16/9' ? 16 / 9 : 4 / 5
    const width = Math.min(canvasSize.width, canvasSize.height * ratio)
    const height = width / ratio
    const animate = lastAspect.current !== aspect && !window.matchMedia('(prefers-reduced-motion: reduce)').matches

    lastAspect.current = aspect
    setFrameSize({ width, height })
    setFrameAnimating(animate)

    if (transitionTimer.current !== null) {
      window.clearTimeout(transitionTimer.current)
    }

    if (animate) {
      transitionTimer.current = window.setTimeout(() => setFrameAnimating(false), 320)
    }

    return () => {
      if (transitionTimer.current !== null) {
        window.clearTimeout(transitionTimer.current)
      }
    }
  }, [aspect, canvasSize])

  const total = media.length
  const safeIndex = Math.min(activeIndex, Math.max(0, total - 1))
  const isVideo = media[safeIndex]?.kind === 'video'
  const aspects = ratiosFor(format)
  const active = media[safeIndex] ?? null
  const frame = active?.framing ?? DEFAULT_FRAMING
  const frameAspect = aspect === '1/1' ? 1 : aspect === '9/16' ? 9 / 16 : aspect === '16/9' ? 16 / 9 : 4 / 5

  const photo = framingStyle(frame, frameAspect, naturalAspect ?? frameAspect)

  // Any press outside an open menu closes it; a press on the canvas closes it and starts a pan in
  // the same gesture.
  useEffect(() => {
    if (!panel) {
      return
    }

    const onPointerDown = (event: PointerEvent) => {
      const target = event.target as HTMLElement

      if (!target.closest('[data-crop-panel]') && !target.closest('[data-crop-trigger]')) {
        setPanel(null)
      }
    }

    document.addEventListener('pointerdown', onPointerDown, true)

    return () => document.removeEventListener('pointerdown', onPointerDown, true)
  }, [panel])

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

  /**
   * Dragged pixels map onto the overflow the photo actually has at this zoom. Without the slack a
   * drag moved the photo by the cropped distance only, so a zoomed photo stopped well short of its
   * own edge.
   */
  const dragPercent = (pixels: number, framePixels: number, slackPixels: number) =>
    framePixels === 0 ? 0 : (pixels / framePixels) * 100 * (framePixels / Math.max(slackPixels, 1))

  const handlePointerDown = (event: React.PointerEvent<HTMLDivElement>) => {
    if (event.button !== 0 || !frameRef.current || !active) {
      return
    }

    // A press on the media closes an open menu and starts the pan in the same gesture.
    setPanel(null)

    dragMoved.current = false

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

    setDragging(true)
    event.currentTarget.setPointerCapture(event.pointerId)
  }

  const handlePointerMove = (event: React.PointerEvent<HTMLDivElement>) => {
    const start = drag.current

    if (!start || start.pointerId !== event.pointerId || start.width === 0 || start.height === 0) {
      return
    }

    if (!dragMoved.current && Math.hypot(event.clientX - start.startX, event.clientY - start.startY) > 6) {
      dragMoved.current = true

      if (active?.kind === 'video') {
        videoRef.current?.pause()
        setVideoPlaying(false)
      }
    }

    const travel = framingTravelPixels(
      frameAspect,
      naturalAspect ?? frameAspect,
      frame.zoom,
      start.width,
      start.height
    )

    // Pan only: x/y move the media inside the fixed frame. Zoom is owned by the slider, so a
    // drag never rescales or re-crops the source.
    patchFrame({
      x: start.startFrameX - dragPercent(event.clientX - start.startX, start.width, travel.x),
      y: start.startFrameY - dragPercent(event.clientY - start.startY, start.height, travel.y)
    })
  }

  const handlePointerUp = (event: React.PointerEvent<HTMLDivElement>) => {
    if (drag.current?.pointerId === event.pointerId) {
      const toggled = !dragMoved.current && active?.kind === 'video'

      drag.current = null
      setDragging(false)

      if (toggled) {
        if (videoRef.current?.paused) {
          void videoRef.current.play()
        } else {
          videoRef.current?.pause()
        }
      }
    }
  }

  const acceptFiles = (files: FileList | null) => {
    if (!files) {
      return
    }

    const images = Array.from(files).filter((file) => file.type.startsWith('image/') || file.type.startsWith('video/'))

    if (images.length === 0) {
      toast.error('Choose an image or video file.')

      return
    }

    onAddFiles(images)
  }

  /**
   * A 32px circle over the photo, close to Instagram's compact media controls. With no panel open
   * the three controls share one neutral treatment; once one opens, that control turns white and
   * the others fade, so the active surface is unambiguous.
   */
  const controlClass = (active: boolean) =>
    cn(
      'flex size-8 items-center justify-center rounded-full transition-[background-color,color,opacity] duration-200',
      'focus-visible:ring-background/60 focus-visible:ring-2 focus-visible:outline-none',
      panel === null
        ? 'bg-foreground/85 text-background hover:bg-foreground'
        : active
          ? 'bg-background text-foreground shadow-sm'
          : 'bg-foreground/40 text-background/70 hover:bg-foreground/60'
    )

  return (
    <div className='relative flex h-full min-h-0 flex-col overflow-hidden rounded-lg'>
      <div ref={canvasRef} className='bg-background relative flex min-h-0 flex-1 items-center justify-center overflow-hidden [container-type:size]'>
        {blocked ? (
          <div role='alert' aria-live='assertive' className='bg-muted absolute inset-0 z-30 flex flex-col items-center justify-center gap-3 rounded-lg px-6 text-center'>
            <p className='text-foreground absolute top-4 inset-x-0 text-sm font-medium'>File can't be uploaded</p>
            <span className='text-muted-foreground flex size-16 items-center justify-center'>
              <WarningCircleIcon aria-hidden='true' className='size-12' />
            </span>
            <div className='flex flex-col gap-1'>
              <p className='text-foreground text-base leading-6 font-medium'>Video must be 20 minutes or shorter</p>
              <p className='text-muted-foreground max-w-sm text-sm'>
                {blocked.name} is too long. Choose a shorter video to continue.
              </p>
            </div>
            <Button type='button' size='sm' className='h-9 rounded-lg px-3' onClick={() => inputRef.current?.click()}>
              Choose another file
            </Button>
          </div>
        ) : null}

        {active && (
          <div
            ref={frameRef}
            role='img'
            aria-label={`Media ${safeIndex + 1} of ${total}`}
            className={cn(
              'group relative touch-none cursor-grab overflow-hidden ring-0 border-0 outline-none active:cursor-grabbing',
              'aspect-[var(--crop-aspect)] w-[min(100cqw,calc(100cqh*var(--crop-aspect)))] shrink-0'
            )}
            style={{
              '--crop-aspect': aspect.replace('/', ' / '),
              ...(frameSize ? { width: frameSize.width, height: frameSize.height } : {}),
              transition: frameAnimating
                ? 'width 320ms cubic-bezier(0.22, 1, 0.36, 1), height 320ms cubic-bezier(0.22, 1, 0.36, 1)'
                : 'none'
            } as React.CSSProperties}
            onPointerDown={handlePointerDown}
            onPointerMove={handlePointerMove}
            onPointerUp={handlePointerUp}
            onPointerCancel={handlePointerUp}
          >
            {/* The wrapper is the frame's size, so its translate is a share of the frame; the
                photo inside keeps its own ratio and is scaled by zoom. */}
            <div
              className='absolute inset-0 transition-transform duration-75'
              style={{ transform: photo.wrapper }}
            >
              {isVideo ? (
                <video
                  ref={videoRef}
                  src={active.url}
                  poster={active.coverUrl ?? undefined}
                  muted={active.keepAudio === false}
                  playsInline
                  preload='metadata'
                  aria-hidden='true'
                  className={cn('absolute top-1/2 left-1/2 select-none border-0 outline-none', photo.imageClass)}
                  style={{ transform: `translate(-50%, -50%) ${photo.image}` }}
                  onLoadedMetadata={(event) => {
                    const video = event.currentTarget
                    setNaturalAspect(video.videoWidth / video.videoHeight)

                    if (video.duration > VIDEO_INPUT_MAX_SECONDS) {
                      setBlocked({ id: active.id, name: active.name })

                      return
                    }

                    setBlocked(null)
                    onVideoMeta?.(active.id, video.duration)

                    if (active.clipEnd === undefined) {
                      onClipChange?.(active.id, {
                        clipStart: 0,
                        clipEnd: Math.min(video.duration, maxClipSeconds ?? video.duration)
                      })
                    }
                  }}
                  onPlay={() => setVideoPlaying(true)}
                  onPause={() => setVideoPlaying(false)}
                />
              ) : (
                <img
                  src={active.url}
                  alt=''
                  aria-hidden='true'
                  draggable={false}
                  onLoad={(event) => {
                    const image = event.currentTarget

                    setNaturalAspect(image.naturalWidth / image.naturalHeight)
                  }}
                  className={cn('absolute top-1/2 left-1/2 select-none border-0 outline-none', photo.imageClass)}
                  style={{ transform: `translate(-50%, -50%) ${photo.image}` }}
                />
              )}
            </div>

            {/* Rule-of-thirds guides: only while dragging, so they never sit between the operator
                and the photo they are judging. They are drawn, not exported. */}
            {isVideo ? (
              <span
                aria-hidden='true'
                className={cn(
                  'pointer-events-none absolute inset-0 z-10 flex items-center justify-center transition-opacity duration-150',
                  videoPlaying ? 'opacity-100' : 'opacity-0 group-hover:opacity-100 pointer-coarse:opacity-100'
                )}
              >
                <span className='text-[var(--template-ink)] flex size-16 items-center justify-center drop-shadow-lg'>
                  {videoPlaying ? (
                    <PauseIcon aria-hidden='true' className='size-16' weight='fill' />
                  ) : (
                    <PlayIcon aria-hidden='true' className='size-16' weight='fill' />
                  )}
                </span>
              </span>
            ) : null}



            {dragging && (
              <div data-crop-grid aria-hidden='true' className='pointer-events-none absolute inset-0'>
                {THIRDS.map((line) => (
                  <span
                    key={line.key}
                    className={cn('absolute', line.className)}
                    style={{ borderColor: 'var(--template-ink-muted)' }}
                  />
                ))}
              </div>
            )}
          </div>
        )}

        <div className='absolute bottom-3 left-3 flex items-center gap-2'>
          <button
            type='button'
            aria-label='Crop'
            aria-expanded={panel === 'crop'}
            data-crop-trigger
            onClick={() => setPanel((current) => (current === 'crop' ? null : 'crop'))}
            className={controlClass(panel === 'crop')}
          >
            <CropIcon aria-hidden='true' className='size-4' />
          </button>

          <button
            type='button'
            aria-label='Zoom'
            aria-pressed={panel === 'zoom'}
            data-crop-trigger
            onClick={() => setPanel((current) => (current === 'zoom' ? null : 'zoom'))}
            className={controlClass(panel === 'zoom')}
          >
            <MagnifyingGlassPlusIcon aria-hidden='true' className='size-4' />
          </button>
        </div>

        <button
          type='button'
          aria-label='Gallery'
          aria-expanded={panel === 'photos'}
          data-crop-trigger
          onClick={() => setPanel((current) => (current === 'photos' ? null : 'photos'))}
          className={cn(controlClass(panel === 'photos'), 'absolute right-3 bottom-3')}
        >
          <ImageSquareIcon aria-hidden='true' className='size-4' />
        </button>

        {panel === 'crop' && (
          <div
            role='menu'
            aria-label='Aspect ratio'
            data-crop-panel
            className='bg-popover text-popover-foreground ring-foreground/10 absolute bottom-16 left-3 w-[84px] overflow-hidden rounded-lg p-1 shadow-md ring-1'
          >
            {aspects.map((item) => (
              <button
                key={item.value}
                type='button'
                role='menuitemradio'
                aria-checked={aspect === item.value}
                onClick={() => {
                  onAspectChange(item.value)

                  if (format === 'Reels' && item.value !== '9/16') {
                    toast.warning('Reels are native 9:16. Other ratios may be cropped in the Reels tab.')
                  }

                  if (item.value === '1/1') {
                    onFramingChange(safeIndex, { ...DEFAULT_FRAMING })
                  }

                  setPanel(null)
                }}
                className={cn(
                  'hover:bg-muted relative z-10 flex h-9 w-full items-center justify-between gap-2 rounded-md px-2 text-xs transition-colors',
                  aspect === item.value ? 'bg-muted text-foreground font-medium' : 'text-muted-foreground'
                )}
              >
                <span>{item.label}</span>
                {/* The outline is the ratio itself, so the two rows no longer share one square. */}
                <span aria-hidden='true' className='flex size-5 shrink-0 items-center justify-center'>
                  <span
                    className={cn(
                      'block rounded-[2px] border',
                      item.value === '4/5'
                        ? 'h-4 w-3'
                        : item.value === '16/9'
                          ? 'h-2.5 w-4'
                          : item.value === '9/16'
                            ? 'h-4 w-2.5'
                            : 'size-4'
                    )}
                    style={{ borderColor: 'currentColor' }}
                  />
                </span>
              </button>
            ))}
          </div>
        )}

        {panel === 'zoom' && (
          <div
            data-crop-panel
            className='bg-popover text-popover-foreground ring-foreground/10 absolute bottom-16 left-16 w-44 rounded-lg p-3 shadow-md ring-1'
          >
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
                aria-label='Zoom media'
                className='min-w-0 flex-1'
              />
              <span className='text-muted-foreground w-9 shrink-0 text-right font-mono text-xs tabular-nums'>
                {Math.round(frame.zoom * 100)}%
              </span>
            </div>
          </div>
        )}

        {panel === 'photos' && (
          <div
            data-crop-panel
            className='absolute bottom-16 right-3 flex w-fit max-w-[calc(100%_-_1.5rem)] items-end gap-2 overflow-x-auto rounded-lg bg-foreground/70 p-2 backdrop-blur-sm'
          >
            {media.map((item, index) => (
              <div
                key={item.id}
                draggable
                onDragStart={(event) => {
                  setDragIndex(index)
                  event.dataTransfer.effectAllowed = 'move'
                  event.dataTransfer.setData('text/plain', String(index))
                }}
                onDragOver={(event) => {
                  event.preventDefault()
                  event.dataTransfer.dropEffect = 'move'
                  setOverIndex(index)
                }}
                onDragLeave={() => setOverIndex((current) => (current === index ? null : current))}
                onDrop={(event) => {
                  event.preventDefault()

                  if (dragIndex !== null) {
                    onReorder(dragIndex, index)
                  }

                  setDragIndex(null)
                  setOverIndex(null)
                }}
                onDragEnd={() => {
                  setDragIndex(null)
                  setOverIndex(null)
                }}
                className={cn(
                  'relative shrink-0 cursor-grab active:cursor-grabbing',
                  dragIndex === index && 'opacity-40',
                  overIndex === index && dragIndex !== index && 'ring-primary rounded-md ring-2'
                )}
              >
                <button
                  type='button'
                  onClick={() => onActiveIndexChange(index)}
                  aria-current={index === safeIndex ? 'true' : undefined}
                  aria-label={`Choose media ${index + 1}`}
                  className={cn(
                    'block size-16 overflow-hidden rounded-md border-2 transition-colors',
                    index === safeIndex ? 'border-background' : 'border-transparent'
                  )}
                >
                  <img src={item.kind === 'video' ? (item.coverUrl ?? item.url) : item.url} alt='' className='size-full object-cover' />
                </button>
                <Button
                  type='button'
                  variant='ghost'
                  size='icon-xs'
                  aria-label={`Remove media ${index + 1}`}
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
                aria-label='Add media'
                onClick={() => inputRef.current?.click()}
                className='border-background/50 text-background hover:bg-background/10 flex size-16 shrink-0 items-center justify-center rounded-md border border-dashed transition-colors'
              >
                <PlusIcon aria-hidden='true' className='size-5' />
              </button>
            )}
          </div>
        )}

      </div>

      <input
        ref={inputRef}
        type='file'
        accept='image/*,video/*'
        multiple
        hidden
        onChange={(event) => {
          const file = event.target.files?.[0]

          if (blocked && file) {
            onReplaceMedia(blocked.id, file)
            setBlocked(null)
          } else {
            acceptFiles(event.target.files)
          }

          event.target.value = ''
        }}
      />
    </div>
  )
}

export default MediaCropScreen
