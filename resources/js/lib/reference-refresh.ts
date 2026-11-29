import { apiHeaders } from '@/lib/http'
import type { TranslationKey, TranslationParams } from '@/lib/i18n'

export const SIMEDIA_REFERENCES_REFRESHED_EVENT = 'simedia:references-refreshed'

const REFRESH_TIMEOUT_MS = 120_000
const REFRESH_POLL_INTERVAL_MS = 1_500

export type RefreshOrigin = 'create' | 'batch'

export const notifyReferencesRefreshed = (kind: 'news' | 'instagram', origin: RefreshOrigin = 'create'): void => {
  if (typeof window === 'undefined') {
    return
  }

  window.dispatchEvent(new CustomEvent(SIMEDIA_REFERENCES_REFRESHED_EVENT, { detail: { kind, origin } }))
}

export type RefreshReferenceOptions = {
  kind: 'news' | 'instagram'
  endpoint: string
  origin?: RefreshOrigin
  scope?: 'all' | 'national' | 'local'
  location?: string | null
  t: (key: TranslationKey, params?: TranslationParams) => string
}

export type RefreshReferenceResult = {
  warning: string | null
}

/**
 * Shared refresh routine for both Create and Batch so refreshing news articles or Instagram posts
 * from either view follows the exact same API contract and keeps both views in sync.
 */
export const refreshReferenceFeed = async ({
  kind,
  endpoint,
  origin = 'create',
  scope = 'all',
  location = null,
  t
}: RefreshReferenceOptions): Promise<RefreshReferenceResult> => {
  const isPost = kind === 'instagram'
  const body = isPost
    ? JSON.stringify({ force: true, ...(location ? { location, async: true } : {}) })
    : scope === 'local' && location
      ? JSON.stringify({ location })
      : scope === 'national'
        ? JSON.stringify({ scope: 'national' })
        : undefined

  const response = await fetch(endpoint, {
    method: 'POST',
    headers: apiHeaders(),
    body
  })

  if (!response.ok) {
    const payload = (await response.json().catch(() => null)) as {
      message?: string
      errors?: Record<string, string[]>
    } | null

    throw new Error(
      response.status === 429
        ? t('Refreshed too often. Wait a minute and try again.')
        : (Object.values(payload?.errors ?? {})[0]?.[0] ??
          payload?.message ??
          `The list could not be refreshed (HTTP ${response.status}).`)
    )
  }

  let warning: string | null = null

  if (isPost && response.status === 202) {
    const queued = (await response.json()) as { data: { status_url: string } }
    const deadline = Date.now() + REFRESH_TIMEOUT_MS
    let finished = false

    while (Date.now() < deadline) {
      await new Promise((resolve) => window.setTimeout(resolve, REFRESH_POLL_INTERVAL_MS))
      const statusResponse = await fetch(queued.data.status_url, {
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
      })

      if (!statusResponse.ok) {
        throw new Error(`The refresh status could not be read (HTTP ${statusResponse.status}).`)
      }

      const { data: status } = (await statusResponse.json()) as {
        data: { status: string; warning: string | null }
      }

      if (status.status === 'done') {
        warning = status.warning
        finished = true
        break
      }

      if (status.status === 'failed') {
        throw new Error(status.warning ?? t('The refresh failed.'))
      }
    }

    if (!finished) {
      throw new Error(t('The refresh is still running. Start the queue worker and try again.'))
    }
  } else {
    const payload = (await response.json().catch(() => null)) as { data?: { warnings?: string[] } } | null
    warning = payload?.data?.warnings?.[0] ?? null
  }

  notifyReferencesRefreshed(kind, origin)

  return { warning }
}
