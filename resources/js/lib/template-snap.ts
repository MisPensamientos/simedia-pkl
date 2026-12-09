import type { SlotOffset } from '@/lib/custom-template-render'
import { resolveTemplateFontCss } from '@/lib/template-fonts'
import type { ElementColorStyle, StyleTargetKey } from '@/types/template-config'

export const TEXT_LABEL_TARGETS = new Set<string>(['headline', 'opening', 'handle', 'source'])

export const isOrnamentTarget = (target: string): boolean => target === 'ornament' || /^ornament-\d+$/.test(target)

export const ALL_RESIZE_HANDLES = [
  ['nw', 0, 0, 'nwse-resize'],
  ['n', 50, 0, 'ns-resize'],
  ['ne', 100, 0, 'nesw-resize'],
  ['e', 100, 50, 'ew-resize'],
  ['se', 100, 100, 'nwse-resize'],
  ['s', 50, 100, 'ns-resize'],
  ['sw', 0, 100, 'nesw-resize'],
  ['w', 0, 50, 'ew-resize']
] as const

export type ResizeHandleSpec = (typeof ALL_RESIZE_HANDLES)[number]

export const SNAP_THRESHOLD_CQW = 1.2

export type SnapCandidate = {
  offset: number
  linePos: number
  spanStart: number
  spanLength: number
}

export type ActiveSnapGuides = {
  vertical: SnapCandidate | null
  horizontal: SnapCandidate | null
}

export type SlotDragState = {
  target: StyleTargetKey
  startX: number
  startY: number
  originX: number
  originY: number
  width: number
  snapX: SnapCandidate[]
  snapY: SnapCandidate[]
}

export type ResizeMode = 'ornament' | 'text' | 'box'

export type ResizeDragState = {
  target: StyleTargetKey
  handle: string
  mode: ResizeMode
  startX: number
  startY: number
  originW: number
  originH: number
  originX: number
  originY: number
  editorWidth: number
  originScale: number
  originFontSize: number
  minContentHeight: number
}

export const resizeHandlesForTarget = (selectedTarget: StyleTargetKey | null): readonly ResizeHandleSpec[] => {
  if (selectedTarget === null) {
    return []
  }

  if (isOrnamentTarget(selectedTarget)) {
    return ALL_RESIZE_HANDLES.filter(([h]) => h.length === 2)
  }

  if (TEXT_LABEL_TARGETS.has(selectedTarget)) {
    return ALL_RESIZE_HANDLES.filter(([h]) => h !== 'n' && h !== 's')
  }

  return ALL_RESIZE_HANDLES
}

export const buildSnapCandidates = (
  canvasRect: DOMRect,
  elementRect: DOMRect,
  parentCardRect: DOMRect | null,
  origin: SlotOffset
): { snapX: SnapCandidate[]; snapY: SnapCandidate[] } => {
  const canvasWidth = Math.max(1, canvasRect.width)
  const elCx = elementRect.left + elementRect.width / 2
  const elCy = elementRect.top + elementRect.height / 2

  const snapX: SnapCandidate[] = [
    {
      offset: origin.x + ((canvasRect.left + canvasWidth / 2 - elCx) / canvasWidth) * 100,
      linePos: canvasWidth / 2,
      spanStart: 0,
      spanLength: canvasRect.height
    }
  ]

  const snapY: SnapCandidate[] = [
    {
      offset: origin.y + ((canvasRect.top + canvasRect.height / 2 - elCy) / canvasWidth) * 100,
      linePos: canvasRect.height / 2,
      spanStart: 0,
      spanLength: canvasWidth
    }
  ]

  if (parentCardRect !== null) {
    const cardCx = parentCardRect.left + parentCardRect.width / 2
    const cardCy = parentCardRect.top + parentCardRect.height / 2

    snapX.push({
      offset: origin.x + ((cardCx - elCx) / canvasWidth) * 100,
      linePos: cardCx - canvasRect.left,
      spanStart: parentCardRect.top - canvasRect.top,
      spanLength: parentCardRect.height
    })

    snapY.push({
      offset: origin.y + ((cardCy - elCy) / canvasWidth) * 100,
      linePos: cardCy - canvasRect.top,
      spanStart: parentCardRect.left - canvasRect.left,
      spanLength: parentCardRect.width
    })
  }

  return { snapX, snapY }
}

export const resolveSnappedOffset = (
  drag: SlotDragState,
  clientX: number,
  clientY: number,
  altKey: boolean
): { x: number; y: number; vertical: SnapCandidate | null; horizontal: SnapCandidate | null } => {
  let nextX = drag.originX + ((clientX - drag.startX) / drag.width) * 100
  let nextY = drag.originY + ((clientY - drag.startY) / drag.width) * 100
  let vertical: SnapCandidate | null = null
  let horizontal: SnapCandidate | null = null

  if (!altKey) {
    for (const candidate of drag.snapX) {
      if (
        Math.abs(nextX - candidate.offset) <= SNAP_THRESHOLD_CQW &&
        (vertical === null || Math.abs(nextX - candidate.offset) < Math.abs(nextX - vertical.offset))
      ) {
        vertical = candidate
      }
    }

    for (const candidate of drag.snapY) {
      if (
        Math.abs(nextY - candidate.offset) <= SNAP_THRESHOLD_CQW &&
        (horizontal === null || Math.abs(nextY - candidate.offset) < Math.abs(nextY - horizontal.offset))
      ) {
        horizontal = candidate
      }
    }

    if (vertical !== null) nextX = vertical.offset
    if (horizontal !== null) nextY = horizontal.offset
  }

  return {
    x: Math.max(-150, Math.min(150, Math.round(nextX * 10) / 10)),
    y: Math.max(-200, Math.min(200, Math.round(nextY * 10) / 10)),
    vertical,
    horizontal
  }
}

export const computeResizeUpdate = (
  drag: ResizeDragState,
  clientX: number,
  clientY: number
): { stylePatch: Partial<ElementColorStyle>; offsetPatch: SlotOffset | null } => {
  const dx = ((clientX - drag.startX) / drag.editorWidth) * 100
  const dy = ((clientY - drag.startY) / drag.editorWidth) * 100

  if (drag.mode === 'ornament') {
    const sx = drag.handle.includes('e') ? 1 : drag.handle.includes('w') ? -1 : 0
    const sy = drag.handle.includes('s') ? 1 : drag.handle.includes('n') ? -1 : 0
    const factor = 1 + (dx * sx + dy * sy) / Math.max(1, (drag.originW + drag.originH) / 2)
    const scale = Math.round(Math.max(0.25, Math.min(4, drag.originScale * factor)) * 100) / 100

    return { stylePatch: { scale }, offsetPatch: null }
  }

  if (drag.mode === 'text') {
    if (drag.handle === 'e' || drag.handle === 'w') {
      const rawWidth = drag.handle === 'e' ? drag.originW + dx : drag.originW - dx
      const width = Math.round(Math.max(12, Math.min(96, rawWidth)) * 10) / 10
      const x =
        drag.handle === 'w'
          ? Math.round(Math.max(-150, Math.min(150, drag.originX + (drag.originW - width))) * 10) / 10
          : drag.originX

      return {
        stylePatch: { width, height: null },
        offsetPatch: x !== drag.originX ? { x, y: drag.originY } : null
      }
    }

    const sx = drag.handle.includes('e') ? 1 : -1
    const sy = drag.handle.includes('s') ? 1 : -1
    const base = Math.max(8, (drag.originW + drag.originH) / 2)
    const factor = 1 + (dx * sx + dy * sy) / base
    const fontSize = Math.round(Math.max(1, Math.min(500, drag.originFontSize * factor)))

    return { stylePatch: { fontSize, height: null }, offsetPatch: null }
  }

  let width = drag.originW
  let height = drag.originH
  let x = drag.originX
  let y = drag.originY

  if (drag.handle.includes('e')) width = drag.originW + dx
  if (drag.handle.includes('w')) width = drag.originW - dx
  if (drag.handle.includes('s')) height = drag.originH + dy
  if (drag.handle.includes('n')) height = drag.originH - dy

  width = Math.round(Math.max(10, Math.min(100, width)) * 10) / 10
  height = Math.round(Math.max(drag.minContentHeight, Math.min(180, height)) * 10) / 10

  if (drag.handle.includes('w')) x = drag.originX + (drag.originW - width)
  if (drag.handle.includes('n')) y = drag.originY + (drag.originH - height)

  x = Math.round(Math.max(-150, Math.min(150, x)) * 10) / 10
  y = Math.round(Math.max(-200, Math.min(200, y)) * 10) / 10

  return {
    stylePatch: { width, height },
    offsetPatch: x !== drag.originX || y !== drag.originY ? { x, y } : null
  }
}

export const buildCustomElementCss = (slotStyles?: Record<string, ElementColorStyle | undefined>): string =>
  Object.entries(slotStyles ?? {})
    .flatMap(([key, style]) => {
      const rules: string[] = []
      const textDeclarations: string[] = []
      const boxDeclarations: string[] = []

      if (typeof style?.fontSize === 'number' && style.fontSize >= 1 && style.fontSize <= 500) {
        const cqw = Number((((style.fontSize * 4) / 3) / 10.8).toFixed(3))
        const scaled =
          key === 'headline'
            ? `calc(${cqw}cqw * var(--simedia-headline-scale, 1))`
            : key === 'opening'
              ? `calc(${cqw}cqw * var(--simedia-body-scale, 1))`
              : `${cqw}cqw`
        textDeclarations.push(`font-size: ${scaled} !important;`)
      }

      const fontCss = resolveTemplateFontCss(style?.fontFamily)
      if (fontCss !== undefined) {
        textDeclarations.push(`font-family: ${fontCss} !important;`)
      }

      if (typeof style?.color === 'string' && style.color !== '') {
        textDeclarations.push(`color: ${style.color} !important;`)
        if (key === 'ornament' || key.startsWith('ornament-')) {
          textDeclarations.push(`fill: ${style.color} !important;`)
        }
      }

      if (typeof style?.background === 'string' && style.background !== '') {
        boxDeclarations.push(`background-color: ${style.background} !important;`)
      }

      const isTextLabel = TEXT_LABEL_TARGETS.has(key)

      if (typeof style?.width === 'number' && style.width >= 5 && style.width <= 100) {
        boxDeclarations.push(`width: ${style.width}cqw !important; max-width: none !important; box-sizing: border-box !important;`)
        if (isTextLabel) {
          boxDeclarations.push('height: auto !important;')
        }
      }

      if (!isTextLabel && typeof style?.height === 'number' && style.height >= 3 && style.height <= 180) {
        boxDeclarations.push(`min-height: ${style.height}cqw !important; height: auto !important; box-sizing: border-box !important;`)
      }

      if (typeof style?.scale === 'number' && style.scale >= 0.25 && style.scale <= 4) {
        boxDeclarations.push(`scale: ${style.scale} !important; transform-origin: center !important;`)
      }

      if (key === 'category' && (typeof style?.width === 'number' || typeof style?.height === 'number')) {
        boxDeclarations.push('display: flex !important; align-items: center !important; justify-content: center !important;')
      }

      if (textDeclarations.length > 0) {
        rules.push(
          `.simedia-tpl-overlay [data-slot="${key}"], .simedia-tpl-overlay [data-slot="${key}"] *, .simedia-tpl-overlay [data-part="${key}"]${key === 'ornament' || key.startsWith('ornament-') ? `, .simedia-tpl-overlay [data-part="${key}"] *` : ''} { ${textDeclarations.join(' ')} }`
        )
      }

      if (boxDeclarations.length > 0) {
        rules.push(`.simedia-tpl-overlay [data-slot="${key}"], .simedia-tpl-overlay [data-part="${key}"] { ${boxDeclarations.join(' ')} }`)
      }

      return rules
    })
    .join('\n')

export const buildCustomOffsetCss = (slotOffsets?: Record<string, SlotOffset | undefined>): string =>
  Object.entries(slotOffsets ?? {})
    .flatMap(([key, offset]) => {
      if (offset === undefined) return []

      return `.simedia-tpl-overlay [data-slot="${key}"], .simedia-tpl-overlay [data-part="${key}"] { translate: ${offset.x}cqw ${offset.y}cqw !important; }`
    })
    .join('\n')
