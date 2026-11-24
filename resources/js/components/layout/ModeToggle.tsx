'use client'

import { useLocale } from '@/components/LocaleProvider'
import { Button } from '@/components/ui/button'
import { useTheme } from '@/components/ThemeProvider'
import { MoonIcon, SunIcon } from '@phosphor-icons/react'

/** Theme switch in the header: one control that toggles light and dark, remembered in localStorage. */
const ModeToggle = () => {
  const { resolvedTheme, setTheme } = useTheme()
  const { t } = useLocale()
  const isDark = resolvedTheme === 'dark'

  return (
    <Button
      variant='ghost'
      size='icon'
      className='size-11 rounded-md sm:size-9'
      onClick={() => setTheme(isDark ? 'light' : 'dark')}
      aria-label={isDark ? t('Switch to light theme') : t('Switch to dark theme')}
      aria-pressed={isDark}
    >
      {isDark ? <SunIcon className='size-5' /> : <MoonIcon className='size-5' />}
    </Button>
  )
}

export default ModeToggle
