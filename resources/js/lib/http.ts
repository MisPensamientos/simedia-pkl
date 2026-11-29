/**
 * Shared client-side HTTP helpers for Laravel's session + XSRF cookie boundary.
 *
 * The cookie regex is anchored with `(?:^|;\s*)` so a logout cookie like `XSRF-TOKEN-DELETED` is
 * never read in place of `XSRF-TOKEN`.
 */
export const xsrfToken = (): string =>
  decodeURIComponent(document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/)?.[1] ?? '')

export const apiHeaders = (json = true): Record<string, string> => ({
  Accept: 'application/json',
  ...(json ? { 'Content-Type': 'application/json' } : {}),
  'X-Requested-With': 'XMLHttpRequest',
  'X-XSRF-TOKEN': xsrfToken()
})

/**
 * Send one JSON request to a Laravel API route and return the full parsed JSON payload.
 *
 * Extracts the first validation error, then `message`, then `fallbackError` on non-2xx responses.
 */
export const apiRequest = async <T = unknown>(
  method: string,
  url: string,
  body?: unknown,
  fallbackError = 'The request could not be completed'
): Promise<T> => {
  const response = await fetch(url, {
    method,
    headers: apiHeaders(body !== undefined),
    ...(body !== undefined ? { body: JSON.stringify(body) } : {})
  })

  const payload = (await response.json().catch(() => null)) as {
    message?: string
    errors?: Record<string, string[]>
  } | null

  if (!response.ok) {
    throw new Error(
      Object.values(payload?.errors ?? {})[0]?.[0] ??
        payload?.message ??
        `${fallbackError} (HTTP ${response.status}).`
    )
  }

  return payload as T
}

/**
 * Send one JSON request to a Laravel API route and return its `data` payload.
 *
 * Extracts the first validation error, then `message`, then `fallbackError` on non-2xx responses.
 */
export const apiJson = async <T = unknown>(
  method: string,
  url: string,
  body?: unknown,
  fallbackError = 'Request failed.'
): Promise<T> => {
  const payload = await apiRequest<{ data?: T } | null>(method, url, body, fallbackError)

  return payload?.data as T
}

/** Upload one rendered image/video blob to `/api/v1/media` and return its stored public URL. */
export const uploadMediaBlob = async (
  blob: Blob,
  name: string,
  fallbackError = 'The media could not be uploaded.'
): Promise<string> => {
  const body = new FormData()

  body.append('file', blob, name)

  const response = await fetch('/api/v1/media', {
    method: 'POST',
    headers: apiHeaders(false),
    body
  })

  if (!response.ok) {
    throw new Error(fallbackError)
  }

  return ((await response.json()) as { data: { url: string } }).data.url
}
