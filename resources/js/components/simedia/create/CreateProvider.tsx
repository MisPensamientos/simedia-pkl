import { createContext, useCallback, useContext, useEffect, useRef, useState, type ReactNode } from 'react'

import { router } from '@inertiajs/react'
import { WarningCircleIcon } from '@phosphor-icons/react'

import CreateFlow from '@/components/simedia/create/CreateFlow'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog'
import type { InstagramAccount, InstagramPost, NewsItem } from '@/types/narvia-types'

type CreateData = {
  accounts: InstagramAccount[]
  news: NewsItem[]
  instagramPosts: InstagramPost[]
}

type CreateContextValue = {
  openCreate: (draftId?: number) => void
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
  const initial = useRef(readCreate())
  const [open, setOpen] = useState(initial.current.open)
  const [draftId, setDraftId] = useState<number | null>(initial.current.draftId)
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
      setError(caught instanceof Error ? caught.message : 'The create data could not be loaded.')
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
      setOpen(true)
    },
    [open]
  )

  const closeCreate = useCallback(() => {
    setOpen(false)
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
    router.visit('/simedia/content')
  }

  const value = { openCreate, closeCreate, isOpen: open }

  return (
    <CreateContext.Provider value={value}>
      {children}

      {open && loading ? (
        <Dialog open onOpenChange={(next) => !next && closeCreate()}>
          <DialogContent className='w-[510px] max-w-[calc(100vw-2rem)]'>
            <DialogTitle className='font-heading text-2xl leading-8 font-semibold'>Create</DialogTitle>
            <DialogDescription className='sr-only'>Loading the accounts and references.</DialogDescription>
            <p className='text-muted-foreground text-sm'>Loading accounts and references…</p>
          </DialogContent>
        </Dialog>
      ) : null}

      {open && error ? (
        <Dialog open onOpenChange={(next) => !next && closeCreate()}>
          <DialogContent className='w-[510px] max-w-[calc(100vw-2rem)]'>
            <DialogTitle className='font-heading text-2xl leading-8 font-semibold'>Create</DialogTitle>
            <DialogDescription className='sr-only'>The create data could not be loaded.</DialogDescription>
            <p role='alert' className='text-destructive flex items-start gap-2 text-sm'>
              <WarningCircleIcon aria-hidden='true' className='mt-0.5 size-4 shrink-0' />
              {error}
            </p>
            <div className='flex justify-end gap-2'>
              <Button type='button' variant='outline' onClick={closeCreate}>
                Cancel
              </Button>
              <Button type='button' onClick={() => void load()}>
                Retry
              </Button>
            </div>
          </DialogContent>
        </Dialog>
      ) : null}

      {open && data ? (
        <CreateFlow
          key={draftId ?? 'new'}
          accounts={data.accounts}
          news={data.news}
          instagramPosts={data.instagramPosts}
          initialDraftId={draftId}
          onClose={closeCreate}
          onRefresh={() => void load(true)}
          onSaved={finishCreate}
        />
      ) : null}
    </CreateContext.Provider>
  )
}

export default CreateProvider
