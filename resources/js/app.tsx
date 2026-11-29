import '@fontsource-variable/newsreader'
import '@fontsource-variable/inter'
import '@fontsource-variable/jetbrains-mono'
import '@fontsource-variable/archivo'
import '../css/app.css'

import { createInertiaApp } from '@inertiajs/react'

import LocaleProvider from './components/LocaleProvider'
import { ThemeProvider } from './components/ThemeProvider'
import CreateProvider from './components/simedia/create/CreateProvider'
import PageLoadingBoundary from './components/simedia/loading/PageLoadingBoundary'

createInertiaApp({
  // The providers live above the page component so every page — including `/login` — shares the
  // same theme, locale, and Create modal overlay across Inertia visits.
  withApp: (app) => (
    <ThemeProvider>
      <LocaleProvider>
        <CreateProvider>
          <PageLoadingBoundary>{app}</PageLoadingBoundary>
        </CreateProvider>
      </LocaleProvider>
    </ThemeProvider>
  )
})
