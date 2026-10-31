'use client'

import { createContext, useCallback, useContext, useEffect, useLayoutEffect, useMemo, useState, type ReactNode } from 'react'

export type Theme = 'light' | 'dark' | 'system'
type ResolvedTheme = 'light' | 'dark'

type ThemeContextValue = {
  theme: Theme
  setTheme: (theme: Theme) => void
  resolvedTheme: ResolvedTheme
  systemTheme: ResolvedTheme
}

const ThemeContext = createContext<ThemeContextValue>({
  theme: 'system',
  setTheme: () => undefined,
  resolvedTheme: 'light',
  systemTheme: 'light'
})

const systemTheme = (): ResolvedTheme => (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light')

const storedTheme = (storageKey: string): Theme | null => {
  try {
    const value = window.localStorage.getItem(storageKey)

    return value === 'light' || value === 'dark' || value === 'system' ? value : null
  } catch {
    return null
  }
}

const applyTheme = (resolved: ResolvedTheme): void => {
  const root = document.documentElement

  root.classList.toggle('dark', resolved === 'dark')
  root.style.colorScheme = resolved
}

/**
 * Applies the stored theme after hydration. Task 5b adds the pre-paint script to the Blade root;
 * this provider is its post-hydration counterpart, using the same `theme` storage key.
 */
export const ThemeProvider = ({
  children,
  defaultTheme = 'system',
  storageKey = 'theme'
}: {
  children: ReactNode
  defaultTheme?: Theme
  storageKey?: string
}) => {
  const [theme, setThemeState] = useState<Theme>(() => storedTheme(storageKey) ?? defaultTheme)
  const [system, setSystem] = useState<ResolvedTheme>(systemTheme)

  useEffect(() => {
    const media = window.matchMedia('(prefers-color-scheme: dark)')
    const onChange = (): void => setSystem(media.matches ? 'dark' : 'light')

    media.addEventListener('change', onChange)

    return () => media.removeEventListener('change', onChange)
  }, [])

  const resolvedTheme: ResolvedTheme = theme === 'system' ? system : theme

  useLayoutEffect(() => {
    applyTheme(resolvedTheme)
  }, [resolvedTheme])

  const setTheme = useCallback(
    (next: Theme): void => {
      setThemeState(next)

      try {
        window.localStorage.setItem(storageKey, next)
      } catch {
        // The choice still applies for this session when localStorage is blocked.
      }
    },
    [storageKey]
  )

  const value = useMemo<ThemeContextValue>(
    () => ({ theme, setTheme, resolvedTheme, systemTheme: system }),
    [theme, setTheme, resolvedTheme, system]
  )

  return <ThemeContext.Provider value={value}>{children}</ThemeContext.Provider>
}

export const useTheme = (): ThemeContextValue => useContext(ThemeContext)
