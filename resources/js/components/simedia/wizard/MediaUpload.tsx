import { useLocale } from '@/components/LocaleProvider'
import { useRef, useState } from 'react'

import { ImageSquareIcon, PlayIcon, UploadSimpleIcon } from '@phosphor-icons/react'

import { Button } from '@/components/ui/button'
import { cn } from '@/lib/utils'

/**
 * Empty state of the Media step: one drop area and one action.
 *
 * At the media step's width there is room for an illustration, one instruction and one button. The
 * whole area is the drop target, and the button inside it opens the same file dialog, so a mouse
 * user never has to discover drag-and-drop.
 */
export const MediaUpload = ({ onFiles }: { onFiles: (files: File[]) => void }) => {
  const { t } = useLocale()
  const inputRef = useRef<HTMLInputElement>(null)
  const [dragging, setDragging] = useState(false)
  const [message, setMessage] = useState<string | null>(null)

  const accept = (files: FileList | null) => {
    if (!files) {
      return
    }

    const media = Array.from(files).filter(
      (file) => file.type.startsWith('image/') || file.type.startsWith('video/')
    )

    if (media.length === 0) {
      setMessage(t('Choose an image or video file.'))

      return
    }

    setMessage(null)
    onFiles(media)
  }

  return (
    <div className='relative flex h-full min-h-0 flex-col'>
      <div
        id='media-upload'
        tabIndex={-1}
        onClick={() => inputRef.current?.click()}
        onDragOver={(event) => {
          event.preventDefault()
          setDragging(true)
        }}
        onDragLeave={() => setDragging(false)}
        onDrop={(event) => {
          event.preventDefault()
          setDragging(false)
          accept(event.dataTransfer.files)
        }}
        className={cn(
          'bg-muted flex min-h-0 w-full flex-1 cursor-pointer flex-col items-center justify-center gap-3 rounded-lg px-6 text-center transition-colors',
          dragging && 'ring-primary ring-2 ring-inset'
        )}
      >
        <span aria-hidden='true' className='flex size-24 items-center justify-center'>
          <span className='relative'>
            <ImageSquareIcon className='text-muted-foreground size-16' weight='light' />

            <span className='bg-muted absolute -right-4 -bottom-4 flex size-12 items-center justify-center rounded-xl border-[3px] border-current text-muted-foreground'>
              <PlayIcon className='size-7' weight='bold' />
            </span>
          </span>
        </span>

        <div className='flex flex-col gap-1'>
          <p className='text-foreground text-base leading-6 font-medium'>{t('Drop a photo or video here')}</p>
          <p className='text-muted-foreground text-sm'>{t('One Reel video, or photos for a post')}</p>
        </div>

        <Button
          type='button'
          size='sm'
          className='h-9 rounded-lg px-3'
          onClick={(event) => {
            event.stopPropagation()
            inputRef.current?.click()
          }}
        >
          <UploadSimpleIcon aria-hidden='true' />
          Choose media
        </Button>
      </div>

      <input
        ref={inputRef}
        type='file'
        accept='image/*,video/mp4,video/quicktime'
        multiple
        hidden
        onChange={(event) => {
          accept(event.target.files)
          event.target.value = ''
        }}
      />

      {message && (
        <p role='alert' className='text-destructive mt-2 text-sm'>
          {message}
        </p>
      )}
    </div>
  )
}

export default MediaUpload
