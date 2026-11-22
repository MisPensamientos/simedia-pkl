import { useEffect, useRef } from 'react'

import { router } from '@inertiajs/react'

import type { Publication, PublicationState } from '@/types/narvia-types'

/** States that can still change on their own; everything else is terminal. */
export const OPEN_STATES: PublicationState[] = ['PENDING', 'SUBMITTING', 'UNKNOWN']

export const needsPolling = (publications: Publication[]): boolean =>
  publications.some((publication) => OPEN_STATES.includes(publication.state))

/**
 * Keep the publication rows fresh while any of them can still move.
 *
 * A tiny version endpoint is polled instead of the full page: when the worker changes a schedule,
 * the server bumps a per-user version and only then does the page ask Inertia for its own props.
 * The interval pauses while the tab is hidden, and a failed check is silent — the next tick retries.
 */
export const usePublicationWatch = (publications: Publication[], only: string[]): void => {
  const open = needsPolling(publications)
  const lastVersion = useRef<number | null>(null)
  const onlyKey = only.join('|')

  useEffect(() => {
    if (!open) {
      lastVersion.current = null

      return
    }

    let cancelled = false
    let timer: number | undefined
    let controller: AbortController | null = null

    const schedule = () => {
      if (cancelled) return

      timer = window.setTimeout(() => void check(), 3000)
    }

    const check = async () => {
      if (cancelled) return

      if (document.hidden) {
        schedule()

        return
      }

      controller = new AbortController()

      try {
        const response = await fetch('/api/v1/sync-version', {
          headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
          signal: controller.signal
        })

        if (!response.ok) {
          throw new Error(`Sync version failed (HTTP ${response.status}).`)
        }

        const payload = (await response.json()) as { data?: { version?: number } }
        const nextVersion = Number(payload.data?.version ?? 0)

        if (lastVersion.current === null) {
          lastVersion.current = nextVersion
        } else if (nextVersion !== lastVersion.current) {
          lastVersion.current = nextVersion
          router.reload({ only })
        }
      } catch {
        // A transient check failure is not worth a toast; the next tick retries.
      } finally {
        schedule()
      }
    }

    void check()

    return () => {
      cancelled = true
      controller?.abort()

      if (timer !== undefined) {
        window.clearTimeout(timer)
      }
    }
  }, [open, onlyKey])
}
