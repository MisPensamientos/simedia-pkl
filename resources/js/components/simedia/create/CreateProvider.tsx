import { useLocale } from '@/components/LocaleProvider'
import { createContext, lazy, Suspense, useCallback, useContext, useEffect, useRef, useState, type ReactNode } from 'react'

import { router } from '@inertiajs/react'
import { ArrowsOutSimpleIcon, CheckCircleIcon, SpinnerGapIcon, WarningCircleIcon, XIcon } from '@phosphor-icons/react'
import { toast } from 'sonner'

import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog'
import type { BackgroundGenerationStatus } from '@/components/simedia/create/CreateFlow'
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
  const [minimized, setMinimized] = useState(false)
  const [bgStatus, setBgStatus] = useState<BackgroundGenerationStatus | null>(null)
  const prevBgState = useRef<BackgroundGenerationStatus['state'] | null>(null)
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

  const restoreCreate = useCallback(() => {
    setMinimized(false)
  }, [])

  const minimizeCreate = useCallback(() => {
    setMinimized(true)
    window.history.replaceState(window.history.state, '', urlWithoutCreate())
  }, [])

  useEffect(() => {
    const current = bgStatus?.state ?? null
    const previous = prevBgState.current
    prevBgState.current = current

    if (!minimized || !bgStatus || previous !== 'running' || current === 'running') {
      return
    }

    if (current === 'completed') {
      toast.success(bgStatus.label, {
        duration: 8000,
        action: { label: t('Open editor'), onClick: restoreCreate }
      })
    } else if (current === 'partial') {
      toast.warning(bgStatus.label, {
        duration: 8000,
        action: { label: t('View'), onClick: restoreCreate }
      })
    } else if (current === 'failed') {
      toast.error(bgStatus.label, {
        duration: 8000,
        action: { label: t('View'), onClick: restoreCreate }
      })
    }
  }, [bgStatus, minimized, restoreCreate, t])

  const openCreate = useCallback(
    (id?: number) => {
      if (open && minimized) {
        setMinimized(false)

        return
      }

      const params = new URLSearchParams(window.location.search)
      params.set('create', '1')

      if (id === undefined) {
        params.delete('draft')
      } else {
        params.set('draft', String(id))
      }

      const url = `${window.location.pathname}?${params.toString()}`
      window.history.replaceState(window.history.state, '', url)

      setDraftId(id ?? null)
      setInitialReference(null)
      setMinimized(false)
      setOpen(true)
    },
    [minimized, open]
  )

  const openCreateWithReference = useCallback(
    (reference: ScrapedReference) => {
      if (open && minimized) {
        setMinimized(false)

        return
      }

      const params = new URLSearchParams(window.location.search)
      params.set('create', '1')
      params.delete('draft')

      const url = `${window.location.pathname}?${params.toString()}`
      window.history.replaceState(window.history.state, '', url)

      setDraftId(null)
      setInitialReference(reference)
      setMinimized(false)
      setOpen(true)
    },
    [minimized, open]
  )

  const closeCreate = useCallback(() => {
    setOpen(false)
    setMinimized(false)
    setBgStatus(null)
    setInitialReference(null)
    setData(null)
    setError(null)
    window.history.replaceState(window.history.state, '', urlWithoutCreate())
  }, [])

  const finishCreate = () => {
    window.history.replaceState({}, '', urlWithoutCreate())
    setOpen(false)
    setMinimized(false)
    setBgStatus(null)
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
            hidden={minimized}
            onClose={closeCreate}
            onMinimize={minimizeCreate}
            onBackgroundStatusChange={setBgStatus}
            onRefresh={() => void load(true)}
            onSaved={finishCreate}
          />
        </Suspense>
      ) : null}

      {open && minimized && bgStatus ? (
        <div
          role='status'
          aria-live='polite'
          className='border-border bg-card fixed right-4 bottom-20 z-50 flex w-80 max-w-[calc(100vw-2rem)] flex-col gap-2 rounded-xl border p-3 shadow-lg md:bottom-4'
        >
          <div className='flex items-center gap-2.5'>
            {bgStatus.state === 'running' ? (
              <SpinnerGapIcon aria-hidden='true' className='text-primary size-4 shrink-0 animate-spin' />
            ) : bgStatus.state === 'completed' ? (
              <CheckCircleIcon aria-hidden='true' className='text-primary size-4 shrink-0' weight='bold' />
            ) : (
              <WarningCircleIcon aria-hidden='true' className='text-destructive size-4 shrink-0' weight='bold' />
            )}

            <span className='text-foreground min-w-0 flex-1 truncate text-xs font-medium'>
              {bgStatus.label}
            </span>

            {bgStatus.state === 'running' ? (
              <Button
                type='button'
                variant='ghost'
                size='icon-sm'
                className='text-muted-foreground size-7 shrink-0 rounded-full'
                aria-label={t('Expand')}
                onClick={restoreCreate}
              >
                <ArrowsOutSimpleIcon aria-hidden='true' className='size-3.5' />
              </Button>
            ) : (
              <div className='flex shrink-0 items-center gap-1'>
                <Button type='button' size='sm' className='h-7 px-2.5 text-xs' onClick={restoreCreate}>
                  {bgStatus.state === 'completed' ? t('Open editor') : t('View')}
                </Button>
                <Button
                  type='button'
                  variant='ghost'
                  size='icon-sm'
                  className='text-muted-foreground size-7 rounded-full'
                  aria-label={t('Dismiss')}
                  onClick={closeCreate}
                >
                  <XIcon aria-hidden='true' className='size-3.5' />
                </Button>
              </div>
            )}
          </div>

          {bgStatus.state === 'running' ? (
            <div className='bg-muted h-1.5 overflow-hidden rounded-full'>
              <div
                className='bg-primary h-full rounded-full transition-[width] duration-500'
                style={{ width: `${Math.max(6, bgStatus.progress)}%` }}
              />
            </div>
          ) : null}
        </div>
      ) : null}
    </CreateContext.Provider>
  )
}

export default CreateProvider
