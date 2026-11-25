import { useEffect, useRef, useState } from 'react'

import { contentRequest } from '@/lib/content-generation'

export type ScrapedMediaItem = {
  id: string
  kind: 'image' | 'video'
  url: string
  preview_url: string | null
  width: number | null
  height: number | null
  duration: number | null
  size_bytes: number | null
  import_mode: 'http' | 'yt-dlp'
  too_large: boolean
  reason: string | null
}

export type ImportedMedia = {
  path: string
  url: string
  public_url: string
  kind: 'image' | 'video'
  mime: string
  size: number
  source_label?: string | null
  source_url?: string | null
}

type ScrapeResponse = {
  data: {
    source_url: string
    source_label?: string | null
    driver: 'direct' | 'yt-dlp' | 'html'
    items: ScrapedMediaItem[]
  }
}

type ImportResponse = {
  data: ImportedMedia
}

type MediaScrapeStatus = 'idle' | 'loading' | 'error' | 'populated'

/**
 * Two explicit stages: inspect a URL, then import the one candidate the operator chose.
 *
 * A new scrape aborts the old one, so a slow page cannot replace the results of a newer paste.
 */
export const useMediaScrape = () => {
  const [status, setStatus] = useState<MediaScrapeStatus>('idle')
  const [items, setItems] = useState<ScrapedMediaItem[]>([])
  const [error, setError] = useState<string | null>(null)
  const [importingId, setImportingId] = useState<string | null>(null)
  const controller = useRef<AbortController | null>(null)
  const sourceUrl = useRef<string | null>(null)
  const sourceLabel = useRef<string | null>(null)

  useEffect(
    () => () => {
      controller.current?.abort()
    },
    []
  )

  const scrape = async (url: string): Promise<void> => {
    const next = new AbortController()
    controller.current?.abort()
    controller.current = next
    setStatus('loading')
    setError(null)
    setItems([])
    sourceUrl.current = null
    sourceLabel.current = null

    try {
      const response = await contentRequest<ScrapeResponse>(
        'POST',
        '/api/v1/media/scrape',
        { url },
        next.signal
      )

      if (next.signal.aborted) {
        return
      }

      sourceUrl.current = response.data.source_url
      sourceLabel.current = response.data.source_label ?? null
      setItems(response.data.items)
      setStatus(response.data.items.length > 0 ? 'populated' : 'idle')
    } catch (caught) {
      if (next.signal.aborted || (caught instanceof DOMException && caught.name === 'AbortError')) {
        return
      }

      setError(caught instanceof Error ? caught.message : 'The URL could not be inspected.')
      setStatus('error')
    }
  }

  const importItem = async (item: ScrapedMediaItem): Promise<ImportedMedia> => {
    setImportingId(item.id)
    setError(null)

    try {
      const response = await contentRequest<ImportResponse>('POST', '/api/v1/media/import', {
        url: item.url,
        source_url: sourceUrl.current ?? item.url,
        kind: item.kind,
        import_mode: item.import_mode
      })

      return {
        ...response.data,
        source_label: sourceLabel.current,
        source_url: sourceUrl.current
      }
    } catch (caught) {
      const message = caught instanceof Error ? caught.message : 'The media could not be imported.'
      setError(message)
      throw caught
    } finally {
      setImportingId(null)
    }
  }

  const reset = (): void => {
    controller.current?.abort()
    sourceUrl.current = null
    sourceLabel.current = null
    setStatus('idle')
    setItems([])
    setError(null)
    setImportingId(null)
  }

  return { status, items, error, importingId, scrape, importItem, reset }
}
