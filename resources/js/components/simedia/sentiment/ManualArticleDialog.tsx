import { useEffect, useState, type FormEvent } from 'react'

import { SpinnerGapIcon, UploadSimpleIcon } from '@phosphor-icons/react'

import { useLocale } from '@/components/LocaleProvider'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Textarea } from '@/components/ui/textarea'
import { apiHeaders } from '@/lib/http'
import type { SentimentPost } from '@/types/sentiment'

export const ManualArticleDialog = ({
  open,
  initialUrl,
  onOpenChange,
  onCreated
}: {
  open: boolean
  initialUrl: string
  onOpenChange: (open: boolean) => void
  onCreated: (post: SentimentPost) => void
}) => {
  const { t } = useLocale()
  const [title, setTitle] = useState('')
  const [caption, setCaption] = useState('')
  const [url, setUrl] = useState(initialUrl)
  const [source, setSource] = useState('')
  const [imageUrl, setImageUrl] = useState('')
  const [imageFile, setImageFile] = useState<File | null>(null)
  const [saving, setSaving] = useState(false)
  const [error, setError] = useState<string | null>(null)

  useEffect(() => {
    if (open) {
      setUrl(initialUrl)
      setError(null)
    }
  }, [open, initialUrl])

  const reset = () => {
    setTitle('')
    setCaption('')
    setUrl('')
    setSource('')
    setImageUrl('')
    setImageFile(null)
    setError(null)
  }

  const submit = async (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault()

    if (title.trim() === '' || caption.trim() === '') {
      setError(t('Enter both a title and article text first.'))

      return
    }

    setSaving(true)
    setError(null)

    try {
      const form = new FormData()
      form.append('title', title.trim())
      form.append('caption', caption.trim())

      if (url.trim() !== '') {
        form.append('url', url.trim())
      }

      if (source.trim() !== '') {
        form.append('source', source.trim())
      }

      if (imageFile !== null) {
        form.append('image', imageFile)
      } else if (imageUrl.trim() !== '') {
        form.append('image_url', imageUrl.trim())
      }

      const response = await fetch('/api/v1/sentiment-posts/manual', {
        method: 'POST',
        credentials: 'same-origin',
        headers: apiHeaders(false),
        body: form
      })

      if (!response.ok) {
        const payload = (await response.json().catch(() => null)) as { message?: string } | null
        throw new Error(payload?.message ?? t('The article could not be saved.'))
      }

      const payload = (await response.json()) as { data: SentimentPost }
      reset()
      onOpenChange(false)
      onCreated(payload.data)
    } catch (caught) {
      setError(caught instanceof Error ? caught.message : t('The article could not be saved.'))
    } finally {
      setSaving(false)
    }
  }

  return (
    <Dialog open={open} onOpenChange={(next) => !saving && onOpenChange(next)}>
      <DialogContent className='sm:max-w-lg'>
        <DialogTitle>{t('Manual article entry')}</DialogTitle>
        <DialogDescription>
          {t('Paste the article text and image directly when a website blocks automated scraping.')}
        </DialogDescription>

        <form onSubmit={(event) => void submit(event)} className='flex flex-col gap-3'>
          <div className='flex flex-col gap-1.5'>
            <label htmlFor='manual-title' className='text-muted-foreground text-xs font-medium'>
              {t('Title')}
            </label>
            <Input
              id='manual-title'
              value={title}
              onChange={(event) => setTitle(event.target.value)}
              placeholder={t('Article headline')}
              maxLength={255}
              disabled={saving}
              required
            />
          </div>

          <div className='flex flex-col gap-1.5'>
            <label htmlFor='manual-caption' className='text-muted-foreground text-xs font-medium'>
              {t('Article text')}
            </label>
            <Textarea
              id='manual-caption'
              value={caption}
              onChange={(event) => setCaption(event.target.value)}
              placeholder={t('Paste the article summary or key paragraphs…')}
              rows={5}
              maxLength={8000}
              disabled={saving}
              required
            />
          </div>

          <div className='grid grid-cols-1 gap-3 sm:grid-cols-2'>
            <div className='flex flex-col gap-1.5'>
              <label htmlFor='manual-url' className='text-muted-foreground text-xs font-medium'>
                {t('Article URL (optional)')}
              </label>
              <Input
                id='manual-url'
                type='url'
                value={url}
                onChange={(event) => setUrl(event.target.value)}
                placeholder='https://…'
                disabled={saving}
              />
            </div>

            <div className='flex flex-col gap-1.5'>
              <label htmlFor='manual-source' className='text-muted-foreground text-xs font-medium'>
                {t('Source name (optional)')}
              </label>
              <Input
                id='manual-source'
                value={source}
                onChange={(event) => setSource(event.target.value)}
                placeholder='eksposkaltim.com'
                maxLength={120}
                disabled={saving}
              />
            </div>
          </div>

          <div className='grid grid-cols-1 gap-3 sm:grid-cols-2'>
            <div className='flex flex-col gap-1.5'>
              <label htmlFor='manual-image-file' className='text-muted-foreground text-xs font-medium'>
                {t('Upload image (optional)')}
              </label>
              <label
                htmlFor='manual-image-file'
                className='border-input bg-background hover:bg-muted/50 flex h-9 cursor-pointer items-center gap-2 rounded-md border px-3 text-xs'
              >
                <UploadSimpleIcon aria-hidden='true' className='size-4 shrink-0' />
                <span className='truncate'>
                  {imageFile !== null ? imageFile.name : t('Choose JPG, PNG, or WebP')}
                </span>
                <input
                  id='manual-image-file'
                  type='file'
                  accept='image/jpeg,image/png,image/webp'
                  className='sr-only'
                  disabled={saving}
                  onChange={(event) => setImageFile(event.target.files?.[0] ?? null)}
                />
              </label>
            </div>

            <div className='flex flex-col gap-1.5'>
              <label htmlFor='manual-image-url' className='text-muted-foreground text-xs font-medium'>
                {t('Or image URL (optional)')}
              </label>
              <Input
                id='manual-image-url'
                type='url'
                value={imageUrl}
                onChange={(event) => setImageUrl(event.target.value)}
                placeholder='https://…/photo.jpg'
                disabled={saving || imageFile !== null}
              />
            </div>
          </div>

          {error !== null ? (
            <p role='alert' className='text-destructive text-sm'>
              {error}
            </p>
          ) : null}

          <div className='flex justify-end gap-2 pt-1'>
            <Button type='button' variant='outline' disabled={saving} onClick={() => onOpenChange(false)}>
              {t('Cancel')}
            </Button>
            <Button type='submit' disabled={saving}>
              {saving ? <SpinnerGapIcon aria-hidden='true' className='animate-spin' /> : null}
              {saving ? t('Saving…') : t('Save article')}
            </Button>
          </div>
        </form>
      </DialogContent>
    </Dialog>
  )
}

export default ManualArticleDialog
