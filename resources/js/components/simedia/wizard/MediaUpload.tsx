import { useRef, useState } from 'react'

import { ImageSquareIcon, UploadSimpleIcon } from '@phosphor-icons/react'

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
  const inputRef = useRef<HTMLInputElement>(null)
  const [dragging, setDragging] = useState(false)
  const [message, setMessage] = useState<string | null>(null)

  const accept = (files: FileList | null) => {
    if (!files) {
      return
    }

    const images = Array.from(files).filter((file) => file.type.startsWith('image/'))

    if (images.length === 0) {
      setMessage('Choose an image file.')

      return
    }

    setMessage(null)
    onFiles(images)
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
        <span className='bg-background text-muted-foreground flex size-16 items-center justify-center rounded-full border'>
          <ImageSquareIcon aria-hidden='true' className='size-8' />
        </span>

        <div className='flex flex-col gap-1'>
          <p className='text-foreground text-base leading-6 font-medium'>Drop a photo here</p>
          <p className='text-muted-foreground text-sm'>or choose one from your computer</p>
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
          Choose photo
        </Button>
      </div>

      <input
        ref={inputRef}
        type='file'
        accept='image/*'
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
