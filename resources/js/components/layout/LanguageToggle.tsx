'use client'

import { TranslateIcon } from '@phosphor-icons/react'

import { useLocale } from '@/components/LocaleProvider'
import { Button } from '@/components/ui/button'
import { cn } from '@/lib/utils'

/** Header language toggle (`ID / EN`): switches UI copy between English (default) and Bahasa Indonesia. */
const LanguageToggle = () => {
  const { locale, toggleLocale, t } = useLocale()
  const isId = locale === 'id'
  const label = isId ? t('Switch to English') : t('Switch to Bahasa Indonesia')

  return (
    <Button
      type='button'
      variant='outline'
      onClick={toggleLocale}
      aria-label={label}
      aria-pressed={isId}
      title={label}
      className='h-11 gap-1.5 px-2.5 font-mono text-xs sm:h-9'
    >
      <TranslateIcon aria-hidden='true' className='text-muted-foreground size-4 shrink-0' />
      <span className='inline-flex items-center gap-1 leading-none'>
        <span className={cn(isId ? 'text-foreground font-semibold' : 'text-muted-foreground')}>ID</span>
        <span aria-hidden='true' className='text-muted-foreground/60'>/</span>
        <span className={cn(!isId ? 'text-foreground font-semibold' : 'text-muted-foreground')}>EN</span>
      </span>
    </Button>
  )
}

export default LanguageToggle
