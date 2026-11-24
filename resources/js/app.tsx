import '@fontsource-variable/newsreader'
import '@fontsource-variable/inter'
import '@fontsource-variable/jetbrains-mono'
import '@fontsource-variable/archivo'
import '../css/app.css'

import { createInertiaApp } from '@inertiajs/react'

import LocaleProvider from './components/LocaleProvider'
import CreateProvider from './components/simedia/create/CreateProvider'
import PageLoadingBoundary from './components/simedia/loading/PageLoadingBoundary'

createInertiaApp({
  // The provider is above the page component so every page can call `useCreate`; `AppLayout`
  // then keeps the shell, and the modal's overlay covers the whole viewport.
  withApp: (app) => (
    <LocaleProvider>
      <CreateProvider>
        <PageLoadingBoundary>{app}</PageLoadingBoundary>
      </CreateProvider>
    </LocaleProvider>
  )
})
