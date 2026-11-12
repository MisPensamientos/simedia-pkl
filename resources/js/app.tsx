import '@fontsource-variable/newsreader'
import '@fontsource-variable/inter'
import '@fontsource-variable/jetbrains-mono'
import '@fontsource-variable/archivo'
import '../css/app.css'

import { createInertiaApp } from '@inertiajs/react'

import CreateProvider from './components/simedia/create/CreateProvider'

createInertiaApp({
  // The provider is above the page component so every page can call `useCreate`; `AppLayout`
  // then keeps the shell, and the modal's overlay covers the whole viewport.
  withApp: (app) => <CreateProvider>{app}</CreateProvider>
})
