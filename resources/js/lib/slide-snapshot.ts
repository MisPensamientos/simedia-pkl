import { createElement } from 'react'

import { createRoot } from 'react-dom/client'
import { toBlob, toCanvas } from 'html-to-image'

import TemplateSlide, { type TemplateRole } from '@/components/simedia/wizard/TemplateSlide'
import { TEMPLATES } from '@/configs/templates'
import type { MediaFraming, TextStyle, WizardAspect } from '@/types/wizard'
import type { CustomTemplateConfig, SlotKey } from '@/types/template-config'

/** The design canvas: every template is drawn at this width, so the export is the same size. */
export const CANVAS_WIDTH = 1080

export type SlideOverlaySnapshot = Omit<SlideSnapshot, 'imageUrl' | 'framing'>

export type SlideSnapshot = {
  aspect: WizardAspect
  templateId: string | null
  customConfig?: CustomTemplateConfig | null
  imageUrl: string | null
  framing: MediaFraming
  headline: string
  body?: string
  category: string
  handle: string
  textStyle: TextStyle
  role: TemplateRole
  templateEnabled?: boolean
  slideIndex?: number
  slideCount?: number
  showCategory?: boolean
  hiddenSlots?: SlotKey[]
  showSource?: boolean
  newsSource?: string | null
}

/** The design canvas' height, derived from the ratio the draft chose. */
const slideHeight = (aspect: WizardAspect): number =>
  Math.round(CANVAS_WIDTH * (aspect === '9/16' ? 16 / 9 : aspect === '1/1' ? 1 : 5 / 4))

/**
 * Draw one slide off-screen and answer it as a PNG.
 *
 * Instagram can only fetch a file, so the canvas the operator sees has to become one before
 * publishing. The node is mounted outside the viewport at the design width, given a frame after the
 * fonts settle (the canvas measures its own copy and shrinks it to fit), then rasterised by
 * `html-to-image`, which inlines the stylesheet so the Tailwind classes survive the export.
 *
 * Every picture inside must be same-origin or CORS-enabled: a tainted canvas cannot be exported,
 * which is why the caller hands proxied URLs rather than the editor's own host.
 */
const isReadableByCanvas = (source: string): boolean => {
  if (source.startsWith('blob:') || source.startsWith('data:')) {
    return true
  }

  try {
    return new URL(source, window.location.href).origin === window.location.origin
  } catch {
    return false
  }
}

/** Copy any image that escaped the caller's proxy onto this origin before the canvas is read. */
const makeImagesReadable = async (root: HTMLElement): Promise<void> => {
  const images = Array.from(root.querySelectorAll('img'))

  await Promise.all(
    images.map(async (image) => {
      const source = image.currentSrc || image.src

      if (source === '' || isReadableByCanvas(source)) {
        return
      }

      const token = decodeURIComponent(
        document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/)?.[1] ?? ''
      )
      const response = await fetch('/api/v1/media/proxy', {
        method: 'POST',
        headers: {
          Accept: 'application/json',
          'Content-Type': 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          'X-XSRF-TOKEN': token
        },
        body: JSON.stringify({ url: source })
      })

      if (!response.ok) {
        throw new Error('A picture on the slide could not be made readable.')
      }

      const payload = (await response.json()) as { data?: { url?: string } }
      const readable = payload.data?.url

      if (!readable || !isReadableByCanvas(readable)) {
        throw new Error('A picture on the slide could not be made readable.')
      }

      await new Promise<void>((resolve, reject) => {
        image.addEventListener('load', () => resolve(), { once: true })
        image.addEventListener('error', () => reject(new Error('A slide picture could not be loaded.')), { once: true })
        image.src = readable
      })
    })
  )
}

const waitForImages = async (root: HTMLElement): Promise<void> => {
  const images = Array.from(root.querySelectorAll('img'))

  await Promise.all(
    images.map(
      (image) =>
        new Promise<void>((resolve) => {
          if (image.complete) {
            void image.decode?.().catch(() => undefined).finally(resolve)
            return
          }

          const done = () => resolve()
          image.addEventListener('load', done, { once: true })
          image.addEventListener('error', done, { once: true })
        })
    )
  )
}

export const snapshotSlide = async (slide: SlideSnapshot): Promise<Blob> => {
  const template =
    slide.templateId === null || slide.customConfig
      ? null
      : (TEMPLATES.find((entry) => entry.id === slide.templateId) ?? null)

  const width = CANVAS_WIDTH
  const height = slideHeight(slide.aspect)

  // The canvas sizes itself from `height: 100%`, so the host has to carry the box; without it the
  // frame collapses and the export is a pile of text in one corner.
  const host = document.createElement('div')
  host.setAttribute('aria-hidden', 'true')
  host.style.cssText = `position:fixed;left:-10000px;top:0;width:${width}px;height:${height}px;pointer-events:none`
  document.body.appendChild(host)

  const root = createRoot(host)

  try {
    root.render(
      createElement(TemplateSlide, {
        aspect: slide.aspect,
        layout: slide.customConfig ? 'custom-overlay' : template?.layout,
        customConfig: slide.customConfig ?? null,
        slideIndex: slide.slideIndex,
        slideCount: slide.slideCount,
        showCategory: slide.showCategory,
        hiddenSlots: slide.hiddenSlots,
        showSource: slide.showSource,
        newsSource: slide.newsSource,
        accent: template?.accent,
        tagBackground: template?.tagBackground,
        footerBackground: template?.footerBackground,
        imageUrl: slide.imageUrl,
        imageLoading: 'eager',
        framing: slide.framing,
        category: slide.category,
        headline: slide.headline,
        opening: slide.body,
        handle: slide.handle,
        textStyle: slide.textStyle,
        role: slide.role,
        templateEnabled: slide.templateEnabled !== false,
        // The host already has the exact canvas box for this aspect; filling it keeps the export
        // dimensions independent of the ratio fallback.
        className: 'h-full! w-full!'
      })
    )

    const node = await waitForElement(host, '[data-template-slide]')

    await fontsReady()
    // Two frames: the canvas re-measures its copy in an effect, and that measurement decides the
    // final type size.
    await nextFrame()
    await nextFrame()
    await makeImagesReadable(node as HTMLElement)
    await waitForImages(node as HTMLElement)

    const canvas = await toCanvas(node as HTMLElement, {
      width,
      height,
      pixelRatio: 1
    })

    const blob = await new Promise<Blob | null>((resolve) => {
      canvas.toBlob((result) => resolve(result), 'image/jpeg', 0.92)
    })

    if (blob === null) {
      throw new Error('The slide could not be exported.')
    }

    return blob
  } finally {
    root.unmount()
    host.remove()
  }
}

/**
 * Rasterise only the template layers as a transparent PNG. The publish-time renderer overlays this
 * file on the clipped video; no photo or canvas background is included.
 */
export const snapshotTemplateOverlay = async (slide: SlideOverlaySnapshot): Promise<Blob> => {
  const template =
    slide.templateId === null || slide.customConfig
      ? null
      : (TEMPLATES.find((entry) => entry.id === slide.templateId) ?? null)

  const width = CANVAS_WIDTH
  const height = slideHeight(slide.aspect)

  const host = document.createElement('div')
  host.setAttribute('aria-hidden', 'true')
  host.style.cssText = `position:fixed;left:-10000px;top:0;width:${width}px;height:${height}px;pointer-events:none;background:transparent`
  document.body.appendChild(host)
  const root = createRoot(host)

  try {
    root.render(
      createElement(TemplateSlide, {
        aspect: slide.aspect,
        layout: slide.customConfig ? 'custom-overlay' : template?.layout,
        customConfig: slide.customConfig ?? null,
        slideIndex: slide.slideIndex,
        slideCount: slide.slideCount,
        showCategory: slide.showCategory,
        hiddenSlots: slide.hiddenSlots,
        showSource: slide.showSource,
        newsSource: slide.newsSource,
        accent: template?.accent,
        tagBackground: template?.tagBackground,
        footerBackground: template?.footerBackground,
        imageUrl: null,
        imageLoading: 'eager',
        transparent: true,
        framing: { fit: 'cover', x: 50, y: 50, zoom: 1 },
        category: slide.category,
        headline: slide.headline,
        opening: slide.body,
        handle: slide.handle,
        textStyle: slide.textStyle,
        role: slide.role,
        templateEnabled: slide.templateEnabled !== false,
        className: 'h-full! w-full!'
      })
    )

    const node = await waitForElement(host, '[data-template-slide]')
    await fontsReady()
    await nextFrame()
    await nextFrame()
    await makeImagesReadable(node as HTMLElement)
    await waitForImages(node as HTMLElement)

    const blob = await toBlob(node as HTMLElement, {
      width,
      height,
      pixelRatio: 1,
      backgroundColor: 'transparent'
    })

    if (blob === null) {
      throw new Error('The template overlay could not be exported.')
    }

    return blob
  } finally {
    root.unmount()
    host.remove()
  }
}

const waitForElement = (host: HTMLElement, selector: string): Promise<Element> =>
  new Promise((resolve, reject) => {
    const started = Date.now()

    const poll = () => {
      const found = host.querySelector(selector)

      if (found) {
        resolve(found)

        return
      }

      if (Date.now() - started > 2000) {
        reject(new Error('The slide could not be drawn.'))

        return
      }

      window.setTimeout(poll, 16)
    }

    poll()
  })

const nextFrame = (): Promise<void> => new Promise((resolve) => requestAnimationFrame(() => resolve()))

const fontsReady = async (): Promise<void> => {
  try {
    await document.fonts?.ready
  } catch {
    // A font that never loads is not worth failing the save over; the canvas has a fallback stack.
  }
}
