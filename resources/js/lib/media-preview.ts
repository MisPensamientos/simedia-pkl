/**
 * Use the app's own media route for stored files.
 *
 * Content rows can carry an absolute `MEDIA_PUBLIC_URL` from an old tunnel. The browser may not be
 * able to reach that host even though the file exists on this origin. Only `/storage/` paths are
 * rewritten; remote source pictures keep their public host.
 */
export function displayMediaUrl(url: string | null | undefined): string | null {
  const value = url?.trim()

  if (!value) {
    return null
  }

  try {
    const parsed = new URL(value, typeof window === 'undefined' ? 'http://localhost/' : window.location.href)

    return parsed.pathname.startsWith('/storage/')
      ? `${parsed.pathname}${parsed.search}${parsed.hash}`
      : value
  } catch {
    return value
  }
}

export function displayMediaUrls(urls: (string | null | undefined)[]): (string | null)[] {
  return urls.map(displayMediaUrl)
}
