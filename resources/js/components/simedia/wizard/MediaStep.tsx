import MediaCropScreen from '@/components/simedia/wizard/MediaCropScreen'
import MediaUpload from '@/components/simedia/wizard/MediaUpload'
import VideoTrim from '@/components/simedia/wizard/VideoTrim'
import { videoMaxSeconds } from '@/lib/video-limits'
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
  if (mediaStage === 'upload' || draft.media.length === 0) {
    return <MediaUpload onFiles={onFiles} />
  }

  const video = draft.media[0]?.kind === 'video' ? draft.media[0] : null

  if (video) {
    return (
      <VideoTrim
        media={video}
        maxSeconds={videoMaxSeconds(draft.format)}
        onRangeChange={(range) => onClipChange(video.id, range)}
        onDurationChange={(duration) => onDurationChange(video.id, duration)}
        onRemove={() => onRemoveMedia(video.id)}
      />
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
