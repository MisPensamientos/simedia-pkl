import { idDictionary } from '@/lib/i18n/id'

export type Locale = 'en' | 'id'

export type TranslationKey = keyof typeof idDictionary

export type TranslationParams = Record<string, string | number>

export const LOCALE_STORAGE_KEY = 'simedia.locale'

const interpolate = (template: string, params?: TranslationParams): string => {
  if (!params) {
    return template
  }

  return template.replace(/\{(\w+)\}/g, (match, key: string) =>
    key in params ? String(params[key]) : match
  )
}

export const translate = (
  locale: Locale,
  key: TranslationKey,
  params?: TranslationParams
): string => {
  const raw = locale === 'id' ? idDictionary[key] : key

  return interpolate(raw, params)
}

export const translateText = (locale: Locale, text: string): string => {
  if (locale === 'id' && text in idDictionary) {
    return idDictionary[text as TranslationKey]
  }

  return text
}
