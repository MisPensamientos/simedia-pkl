import { useCallback, useEffect, useState } from 'react'

import { contentRequest } from '@/lib/content-generation'

export type ImageStyleOption = {
  value: string
  label: string
  group: string
  description: string
}

/**
 * The catalogue as a fallback, used only when the endpoint cannot be reached.
 *
 * The endpoint stays the source of truth: a style added on the server reaches the picker without a
 * release. This list exists so a network failure degrades to a shorter picker instead of an empty
 * screen.
 */
export const FALLBACK_IMAGE_STYLES: ImageStyleOption[] = [
  { value: 'photo', label: 'Photo', group: 'Photographic', description: 'Documentary photograph, natural light.' },
  { value: 'reportage', label: 'Reportage', group: 'Photographic', description: 'Press photograph, wide angle, unposed.' },
  { value: 'editorial', label: 'Editorial', group: 'Photographic', description: 'Magazine photograph, clean and composed.' },
  { value: 'realistic', label: 'Realistic', group: 'Photographic', description: 'Neutral photograph, true to life.' },
  { value: 'cinematic', label: 'Cinematic', group: 'Cinematic', description: 'Film still, deep contrast, practical light.' },
  { value: 'film-noir', label: 'Film noir', group: 'Cinematic', description: 'Black and white, hard light, deep shadow.' },
  { value: 'teal-orange', label: 'Teal and orange', group: 'Cinematic', description: 'Blockbuster look, cool shadows, warm skin.' },
  { value: 'golden-hour', label: 'Golden hour', group: 'Cinematic', description: 'Low sun, long shadows, warm haze.' },
  { value: 'anime', label: 'Anime', group: 'Illustrated', description: 'Cel shading, clean linework.' },
  { value: 'comic-ink', label: 'Comic ink', group: 'Illustrated', description: 'Inked lines, halftone shading, panels.' },
  { value: 'watercolor', label: 'Watercolour', group: 'Illustrated', description: 'Soft washes, paper texture, loose edges.' },
  { value: 'digital', label: 'Digital paint', group: 'Illustrated', description: 'Painterly brushwork, rich colour.' },
  { value: '3d', label: '3D render', group: 'Stylised', description: 'Studio render, matte materials.' },
  { value: 'cyberpunk', label: 'Cyberpunk', group: 'Stylised', description: 'Neon city, wet reflections, haze.' },
  { value: 'fantasy', label: 'Fantasy', group: 'Stylised', description: 'Painterly haze, god rays, earth tones.' },
  { value: 'ministry-poster', label: 'Poster', group: 'Stylised', description: 'Government poster, flat shapes, room for type.' }
]

type ImageStylesStatus = 'loading' | 'ready' | 'fallback'

/** One catalogue fetch per page load; every picker on screen shares the answer. */
let cached: ImageStyleOption[] | null = null

export const useImageStyles = () => {
  const [options, setOptions] = useState<ImageStyleOption[]>(cached ?? FALLBACK_IMAGE_STYLES)
  const [status, setStatus] = useState<ImageStylesStatus>(cached === null ? 'loading' : 'ready')

  const load = useCallback(async () => {
    try {
      const response = await contentRequest<{ data: ImageStyleOption[] }>('GET', '/api/v1/image-styles')

      cached = response.data
      setOptions(response.data)
      setStatus('ready')
    } catch {
      setOptions(FALLBACK_IMAGE_STYLES)
      setStatus('fallback')
    }
  }, [])

  useEffect(() => {
    if (cached === null) {
      void load()
    }
  }, [load])

  return { options, status, reload: load }
}

/** The label of one style, for a button that only shows the current choice. */
export const imageStyleLabel = (options: ImageStyleOption[], value: string | null): string =>
  options.find((option) => option.value === value)?.label ?? options[0]?.label ?? 'Photo'
