import { VideoCameraIcon, XIcon } from '@phosphor-icons/react'

import MediaCropScreen from '@/components/simedia/wizard/MediaCropScreen'
import MediaUpload from '@/components/simedia/wizard/MediaUpload'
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
  onFramingChange,
  onAspectChange
}: {
  draft: WizardDraft
  activeIndex: number
  mediaStage: 'upload' | 'crop'
  onActiveIndexChange: (index: number) => void
  onFiles: (files: File[]) => void
  onRemoveMedia: (id: string) => void
  onFramingChange: (index: number, framing: MediaFraming) => void
  onAspectChange: (aspect: WizardAspect) => void
}) => {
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
          className='max-h-full min-h-0 max-w-full rounded-lg object-contain'
        />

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
