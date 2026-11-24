'use client'

import { createContext, useCallback, useContext, useEffect, useMemo, useState, type ReactNode } from 'react'

import {
  LOCALE_STORAGE_KEY,
  translate,
  translateText,
  type Locale,
  type TranslationKey,
  type TranslationParams
} from '@/lib/i18n'

type LocaleContextValue = {
  locale: Locale
  setLocale: (next: Locale) => void
  toggleLocale: () => void
  t: (key: TranslationKey, params?: TranslationParams) => string
  tText: (text: string) => string
}

const readStoredLocale = (): Locale => {
  if (typeof window === 'undefined') {
    return 'en'
  }

  try {
    return window.localStorage.getItem(LOCALE_STORAGE_KEY) === 'id' ? 'id' : 'en'
  } catch {
    return 'en'
  }
}

const LocaleContext = createContext<LocaleContextValue>({
  locale: 'en',
  setLocale: () => undefined,
  toggleLocale: () => undefined,
  t: (key, params) => translate('en', key, params),
  tText: (text) => text
})

/**
 * Global language provider (`en` default, `id` Bahasa Indonesia) persisted in localStorage.
 * Mounted above `CreateProvider` in `app.tsx` so modals, toasts, shell, and pages stay in sync.
 */
export const LocaleProvider = ({ children }: { children: ReactNode }) => {
  const [locale, setLocaleState] = useState<Locale>(readStoredLocale)

  useEffect(() => {
    document.documentElement.lang = locale

    try {
      window.localStorage.setItem(LOCALE_STORAGE_KEY, locale)
    } catch {
      // Ignore storage quota / private-mode restrictions.
    }
  }, [locale])

  const setLocale = useCallback((next: Locale) => {
    setLocaleState(next)
  }, [])

  const toggleLocale = useCallback(() => {
    setLocaleState((current) => (current === 'en' ? 'id' : 'en'))
  }, [])

  const t = useCallback(
    (key: TranslationKey, params?: TranslationParams) => translate(locale, key, params),
    [locale]
  )

  const tText = useCallback((text: string) => translateText(locale, text), [locale])

  const value = useMemo(
    () => ({ locale, setLocale, toggleLocale, t, tText }),
    [locale, setLocale, toggleLocale, t, tText]
  )

  return <LocaleContext.Provider value={value}>{children}</LocaleContext.Provider>
}

export const useLocale = (): LocaleContextValue => useContext(LocaleContext)

export default LocaleProvider
