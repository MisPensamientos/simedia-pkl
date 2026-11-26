import { LinkSimpleIcon, NotePencilIcon, SpinnerGapIcon } from '@phosphor-icons/react'
import type { FormEvent } from 'react'

import { useLocale } from '@/components/LocaleProvider'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'

export const SentimentUrlBar = ({
  value,
  scraping,
  error,
  onValueChange,
  onSubmit,
  onManualOpen
}: {
  value: string
  scraping: boolean
  error: string | null
  onValueChange: (value: string) => void
  onSubmit: () => void
  onManualOpen?: () => void
}) => {
  const { t } = useLocale()
  const submit = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault()

    if (!scraping) {
      onSubmit()
    }
  }

  return (
    <section className='border-border bg-card flex flex-col gap-4 rounded-xl border p-4 sm:p-5'>
      <form onSubmit={submit} noValidate className='flex flex-col gap-2 sm:flex-row sm:items-end'>
        <div className='flex min-w-0 grow flex-col gap-1.5'>
          <label htmlFor='sentiment-url' className='text-muted-foreground text-xs font-medium'>
            {t('Post or article URL')}
          </label>
          <div className='relative'>
            <LinkSimpleIcon
              aria-hidden='true'
              className='text-muted-foreground pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2'
            />
            <Input
              id='sentiment-url'
              type='url'
              value={value}
              onChange={(event) => onValueChange(event.target.value)}
              placeholder={t('Paste a post link from Instagram, TikTok, YouTube, X, Facebook, or a web article')}
              className='h-11 pl-9'
              disabled={scraping}
              aria-invalid={error !== null}
            />
          </div>
        </div>
        <div className='flex shrink-0 gap-2'>
          <Button type='submit' className='h-11 flex-1 sm:flex-initial' disabled={scraping}>
            {scraping ? <SpinnerGapIcon aria-hidden='true' className='animate-spin' /> : null}
            {scraping ? t('Scraping…') : t('Scrape post')}
          </Button>
          {onManualOpen !== undefined ? (
            <Button type='button' variant='outline' className='h-11 shrink-0' disabled={scraping} onClick={onManualOpen}>
              <NotePencilIcon aria-hidden='true' />
              {t('Manual entry')}
            </Button>
          ) : null}
        </div>
      </form>

      {error !== null ? (
        <p role='alert' className='text-destructive text-sm'>
          {error}
        </p>
      ) : null}
    </section>
  )
}

export default SentimentUrlBar
