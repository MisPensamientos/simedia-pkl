import { useLocale } from '@/components/LocaleProvider'
import { createContext, lazy, Suspense, useCallback, useContext, useEffect, useRef, useState, type ReactNode } from 'react'

import { router } from '@inertiajs/react'
import { toast } from 'sonner'

import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog'
import type { InstagramAccount, InstagramPost, NarviaTemplate, NewsItem } from '@/types/narvia-types'
import type { ScrapedReference } from '@/types/wizard'

const CreateFlow = lazy(() => import('@/components/simedia/create/CreateFlow'))

type CreateData = {
  accounts: InstagramAccount[]
  news: NewsItem[]
  instagramPosts: InstagramPost[]
  customTemplates: NarviaTemplate[]
}

type CreateContextValue = {
  openCreate: (draftId?: number) => void
  openCreateWithReference: (reference: ScrapedReference) => void
  closeCreate: () => void
  isOpen: boolean
}

const CreateContext = createContext<CreateContextValue | null>(null)

export const useCreate = (): CreateContextValue => {
  const value = useContext(CreateContext)

  if (value === null) {
    throw new Error('useCreate must be used inside CreateProvider.')
  }

  return value
}

const readCreate = (): { open: boolean; draftId: number | null } => {
  const params = new URLSearchParams(window.location.search)
  const id = Number(params.get('draft'))

  return {
    open: params.get('create') === '1',
    draftId: Number.isInteger(id) && id > 0 ? id : null
  }
}

const urlWithoutCreate = (): string => {
  const params = new URLSearchParams(window.location.search)
  params.delete('create')
  params.delete('draft')
  const query = params.toString()

  return `${window.location.pathname}${query ? `?${query}` : ''}`
}

/**
 * Opens the Create flow over whichever page the operator is on.
 *
 * The modal is not a page: `?create=1` lives on the current URL, the page stays mounted behind the
 * dialog, and the create data is fetched only when the flow opens.
 */
export const CreateProvider = ({ children }: { children: ReactNode }) => {
  const { t } = useLocale()
  const initial = useRef(readCreate())
  const [open, setOpen] = useState(initial.current.open)
  const [draftId, setDraftId] = useState<number | null>(initial.current.draftId)
  const [initialReference, setInitialReference] = useState<ScrapedReference | null>(null)
  const [data, setData] = useState<CreateData | null>(null)
  const [loading, setLoading] = useState(false)
  const [error, setError] = useState<string | null>(null)

  const load = useCallback(async (silent = false): Promise<void> => {
    if (!silent) {
      setLoading(true)
    }

    setError(null)

    try {
      const response = await fetch('/api/v1/create-data', {
        headers: {
          Accept: 'application/json',
          'X-Requested-With': 'XMLHttpRequest'
        }
      })

      if (!response.ok) {
        throw new Error(`The create data could not be loaded (HTTP ${response.status}).`)
      }

      const payload = (await response.json()) as { data: CreateData }
      setData(payload.data)
    } catch (caught) {
      const message = caught instanceof Error ? caught.message : t('The create data could not be loaded.')
      setError(message)
      toast.error(message, {
        duration: 6000,
        action: { label: t('Retry'), onClick: () => void load() }
      })
    } finally {
      if (!silent) {
        setLoading(false)
      }
    }
  }, [])

  useEffect(() => {
    if (open && data === null && error === null && !loading) {
      void load()
    }
  }, [open, data, error, loading, load])

  useEffect(() => {
    const onPopState = () => {
      const next = readCreate()

      setOpen(next.open)
      setDraftId(next.draftId)

      if (!next.open) {
        setData(null)
        setError(null)
      }
    }

    window.addEventListener('popstate', onPopState)

    return () => window.removeEventListener('popstate', onPopState)
  }, [])

  const openCreate = useCallback(
    (id?: number) => {
      const params = new URLSearchParams(window.location.search)
      params.set('create', '1')

      if (id === undefined) {
        params.delete('draft')
      } else {
        params.set('draft', String(id))
      }

      const url = `${window.location.pathname}?${params.toString()}`

      if (open) {
        window.history.replaceState({ ...window.history.state, create: true }, '', url)
      } else {
        window.history.pushState({ create: true }, '', url)
      }

      setDraftId(id ?? null)
      setInitialReference(null)
      setOpen(true)
    },
    [open]
  )

  const openCreateWithReference = useCallback(
    (reference: ScrapedReference) => {
      const params = new URLSearchParams(window.location.search)
      params.set('create', '1')
      params.delete('draft')

      const url = `${window.location.pathname}?${params.toString()}`

      if (open) {
        window.history.replaceState({ ...window.history.state, create: true }, '', url)
      } else {
        window.history.pushState({ create: true }, '', url)
      }

      setDraftId(null)
      setInitialReference(reference)
      setOpen(true)
    },
    [open]
  )

  const closeCreate = useCallback(() => {
    setOpen(false)
    setInitialReference(null)
    setData(null)
    setError(null)

    if (window.history.state?.create === true) {
      window.history.back()
    } else {
      window.history.replaceState({}, '', urlWithoutCreate())
    }
  }, [])

  const finishCreate = () => {
    window.history.replaceState({}, '', urlWithoutCreate())
    setOpen(false)
    setData(null)
    setError(null)

    if (window.location.pathname === '/simedia/content') {
      const params = new URLSearchParams(window.location.search)
      params.set('tab', 'all')
      window.history.replaceState({}, '', `${window.location.pathname}?${params.toString()}`)
      // Refresh only the rows; the page itself stays mounted and the draft becomes visible.
      router.reload({
        only: ['contents', 'publications'],
        onSuccess: () => window.dispatchEvent(new Event('simedia:open-all'))
      })

      return
    }

    router.visit('/simedia/content?tab=all', { preserveScroll: true })
  }

  const value = { openCreate, openCreateWithReference, closeCreate, isOpen: open }

  return (
    <CreateContext.Provider value={value}>
      {children}

      {open && loading ? (
        <Dialog open onOpenChange={(next) => !next && closeCreate()}>
          <DialogContent className='w-[510px] max-w-[calc(100vw-2rem)]'>
            <DialogTitle className='font-heading text-2xl leading-8 font-semibold'>{t('Create')}</DialogTitle>
            <DialogDescription className='sr-only'>{t('Loading the accounts and references.')}</DialogDescription>
            <p className='text-muted-foreground text-sm'>Loading accounts and references…</p>
          </DialogContent>
        </Dialog>
      ) : null}



      {open && data ? (
        <Suspense fallback={null}>
          <CreateFlow
            key={draftId ?? initialReference?.id ?? 'new'}
            accounts={data.accounts}
            news={data.news}
            instagramPosts={data.instagramPosts}
            customTemplates={data.customTemplates ?? []}
            initialDraftId={draftId}
            initialReference={initialReference}
            onClose={closeCreate}
            onRefresh={() => void load(true)}
            onSaved={finishCreate}
          />
        </Suspense>
      ) : null}
    </CreateContext.Provider>
  )
}

export default CreateProvider
