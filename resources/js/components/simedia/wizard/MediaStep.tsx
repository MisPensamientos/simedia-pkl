import MediaCropScreen from '@/components/simedia/wizard/MediaCropScreen'
import MediaUpload from '@/components/simedia/wizard/MediaUpload'
import { VIDEO_INPUT_MAX_SECONDS, videoMaxSeconds } from '@/lib/video-limits'
import { useState } from 'react'

import { VideoCameraIcon, XIcon } from '@phosphor-icons/react'

import { Button } from '@/components/ui/button'
import type { MediaFraming, WizardAspect, WizardDraft } from '@/types/wizard'

/**
 * The Media step.
 *
 * Upload and crop share one screen size; only the content swaps. There is no slide-count control:
 * the format follows the media count, and extra slides come from the photo list.
 */
export const MediaStep = ({
  draft,
  activeIndex,
  mediaStage,
  onActiveIndexChange,
  onFiles,
  onRemoveMedia,
  onClipChange,
  onDurationChange,
  onFramingChange,
  onAspectChange
}: {
  draft: WizardDraft
  activeIndex: number
  mediaStage: 'upload' | 'crop'
  onActiveIndexChange: (index: number) => void
  onFiles: (files: File[]) => void
  onRemoveMedia: (id: string) => void
  onClipChange: (id: string, range: { clipStart: number; clipEnd: number }) => void
  onDurationChange: (id: string, duration: number) => void
  onFramingChange: (index: number, framing: MediaFraming) => void
  onAspectChange: (aspect: WizardAspect) => void
}) => {
  const [error, setError] = useState<string | null>(null)

  if (mediaStage === 'upload' || draft.media.length === 0) {
    return <MediaUpload onFiles={onFiles} />
  }

  const video = draft.media[0]?.kind === 'video' ? draft.media[0] : null

  if (video) {
    return (
      <div className='bg-muted flex h-full min-h-0 flex-col items-center justify-center gap-4 rounded-lg p-4'>
        <video
          src={video.url}
          controls
          playsInline
          preload='metadata'
          className='min-h-0 max-h-full max-w-full rounded-lg bg-background object-contain'
          onLoadedMetadata={(event) => {
            const duration = event.currentTarget.duration
            onDurationChange(video.id, duration)

            if (duration > VIDEO_INPUT_MAX_SECONDS) {
              setError('Video must be 20 minutes or shorter.')
            } else {
              setError(null)

              if (video.clipEnd === undefined) {
                onClipChange(video.id, { clipStart: 0, clipEnd: Math.min(duration, videoMaxSeconds(draft.format)) })
              }
            }
          }}
        />

        {error ? (
          <p role='alert' className='text-destructive text-xs'>
            {error}
          </p>
        ) : null}

        <div className='flex items-center gap-3'>
          <span className='text-muted-foreground flex items-center gap-1.5 text-sm'>
            <VideoCameraIcon aria-hidden='true' className='size-4' />
            Reel video
          </span>

          <Button type='button' variant='outline' size='sm' onClick={() => onRemoveMedia(video.id)}>
            <XIcon aria-hidden='true' />
            Remove video
          </Button>
        </div>
      </div>
    )
  }

  return (
    <MediaCropScreen
      media={draft.media}
      activeIndex={activeIndex}
      aspect={draft.aspect}
      onActiveIndexChange={onActiveIndexChange}
      onFramingChange={onFramingChange}
      onAspectChange={onAspectChange}
      onAddFiles={onFiles}
      onRemove={onRemoveMedia}
    />
  )
}

export default MediaStep
