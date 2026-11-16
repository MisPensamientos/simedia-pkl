import { useEffect, useState, type ReactNode } from 'react'

import { router } from '@inertiajs/react'

import PageSkeleton, { type ModuleSkeleton } from './PageSkeleton'

const moduleFor = (pathname: string): ModuleSkeleton => {
  if (pathname.includes('/content')) {
    return 'content'
  }

  if (pathname.includes('/schedule')) {
    return 'schedule'
  }

  if (pathname.includes('/analytics')) {
    return 'analytics'
  }

  if (pathname.includes('/sentiment')) {
    return 'sentiment'
  }

  if (pathname.includes('/batch')) {
    return 'batch'
  }

  if (pathname.includes('/accounts')) {
    return 'accounts'
  }

  return 'dashboard'
}

/**
 * Shows a page-shaped skeleton while Inertia replaces a module.
 *
 * The previous page stays mounted beneath the opaque placeholder, so the shell does not jump while
 * the next props are in flight.
 */
export const PageLoadingBoundary = ({ children }: { children: ReactNode }) => {
  const [module, setModule] = useState<ModuleSkeleton | null>(null)

  useEffect(() => {
    const stop = () => setModule(null)

    const offStart = router.on('start', (event) => {
      const visit = event.detail.visit

      // Polling and partial reloads keep the current module; a skeleton there only flickers.
      if (visit.only.length > 0 || typeof window === 'undefined') {
        return
      }

      const target = new URL(String(visit.url), window.location.href)

      if (target.pathname === window.location.pathname) {
        return
      }

      setModule(moduleFor(target.pathname))
    })
    const offFinish = router.on('finish', stop)
    const offError = router.on('error', stop)

    return () => {
      offStart()
      offFinish()
      offError()
    }
  }, [])

  return (
    <div aria-busy={module !== null}>
      {children}
      {module !== null ? (
        <div className='bg-background fixed inset-0 z-40 overflow-auto'>
          <PageSkeleton module={module} />
        </div>
      ) : null}
    </div>
  )
}

export default PageLoadingBoundary
