import { useEffect, useLayoutEffect, useMemo, useRef, useState } from 'react'
import type { CSSProperties, PointerEvent as ReactPointerEvent } from 'react'

import { TemplateSlideEditorOverlay, type TargetBoxRect } from '@/components/simedia/wizard/TemplateSlideEditorOverlay'
import { ALL_RESIZE_HANDLES, SNAP_THRESHOLD_CQW, type ActiveSnapGuides, type ResizeHandleSpec, type SnapCandidate } from '@/lib/template-snap'
import { canvasHeightCqw, ptToCqw, px1080ToCqw, scrimBackgroundCss } from '@/lib/template-layers'
import { resolveTemplateFontCss } from '@/lib/template-fonts'
import { cn } from '@/lib/utils'
import type { CustomTemplateValues, SlotKey } from '@/lib/custom-template-render'
import type { TemplateLayer } from '@/types/template-config'
import type { WizardAspect } from '@/types/wizard'

type LayerDragState = {
  primaryId: string
  startX: number
  startY: number
  canvasWidth: number
  origins: Record<string, { x: number; y: number }>
  snapX: SnapCandidate[]
  snapY: SnapCandidate[]
}

type LayerResizeState = {
  id: string
  handle: string
  mode: 'logo-locked' | 'text' | 'box'
  startX: number
  startY: number
  canvasWidth: number
  originX: number
  originY: number
  originW: number
  originH: number
  originFontSize: number
  aspectRatio: number
}

export type TemplateLayerCanvasProps = {
  layers: TemplateLayer[]
  aspect: WizardAspect
  values: CustomTemplateValues
  hiddenSlots?: SlotKey[]
  showCategory?: boolean
  showSource?: boolean
  headlineScale: number
  bodyScale: number
  imageLoading?: 'eager' | 'lazy'
  /** Stacking layer: z-20 in hybrid mode (over HTML), z-10 in manual-only mode. */
  zClassName?: string
  showSafeGuides?: boolean
  /** When present, layers become interactive (select, drag, resize, nudge). */
  selectedLayerId?: string | null
  selectedLayerIds?: string[]
  onSelectLayer?: (id: string | null) => void
  onSelectLayers?: (ids: string[]) => void
  onUpdateLayer?: (id: string, patch: Partial<TemplateLayer>, coalesce?: boolean) => void
  onUpdateLayers?: (updates: Record<string, Partial<TemplateLayer>>, coalesce?: boolean) => void
  onDeleteLayers?: (ids: string[]) => void
}

const clamp = (value: number, min: number, max: number): number =>
  Math.round(Math.max(min, Math.min(max, value)) * 10) / 10

const handlesForLayer = (layer: TemplateLayer | null): readonly ResizeHandleSpec[] => {
  if (layer === null || layer.locked || layer.type === 'scrim') {
    return []
  }

  if (layer.type === 'logo' && layer.lockAspectRatio !== false) {
    return ALL_RESIZE_HANDLES.filter(([h]) => h.length === 2)
  }

  if (layer.type === 'slot' || layer.type === 'text') {
    return ALL_RESIZE_HANDLES.filter(([h]) => h !== 'n' && h !== 's')
  }

  return ALL_RESIZE_HANDLES
}

export const TemplateLayerCanvas = ({
  layers,
  aspect,
  values,
  hiddenSlots = [],
  showCategory = true,
  showSource = false,
  headlineScale,
  bodyScale,
  imageLoading = 'lazy',
  zClassName = 'z-10',
  showSafeGuides = false,
  selectedLayerId = null,
  selectedLayerIds,
  onSelectLayer,
  onSelectLayers,
  onUpdateLayer,
  onUpdateLayers,
  onDeleteLayers
}: TemplateLayerCanvasProps) => {
  const editable = onUpdateLayer !== undefined
  const containerRef = useRef<HTMLDivElement>(null)
  const editorRef = useRef<HTMLDivElement>(null)
  const dragRef = useRef<LayerDragState | null>(null)
  const resizeRef = useRef<LayerResizeState | null>(null)
  const [guides, setGuides] = useState<ActiveSnapGuides>({ vertical: null, horizontal: null })
  const [targetRect, setTargetRect] = useState<TargetBoxRect | null>(null)

  const activeIds = useMemo<string[]>(
    () => (selectedLayerIds !== undefined ? selectedLayerIds : selectedLayerId !== null ? [selectedLayerId] : []),
    [selectedLayerIds, selectedLayerId]
  )

  const selectedLayer = useMemo(
    () => (selectedLayerId !== null ? (layers.find((item) => item.id === selectedLayerId) ?? null) : null),
    [layers, selectedLayerId]
  )

  // Keyboard nudge & delete for selected layers
  useEffect(() => {
    if (!editable || activeIds.length === 0) return

    const onKeyDown = (event: KeyboardEvent) => {
      const target = event.target as HTMLElement | null
      if (
        target !== null &&
        (target.tagName === 'INPUT' || target.tagName === 'TEXTAREA' || target.tagName === 'SELECT' || target.isContentEditable)
      ) {
        return
      }
      if (event.ctrlKey || event.metaKey) return

      if (event.key === 'Escape') {
        event.preventDefault()
        onSelectLayers?.([])
        onSelectLayer?.(null)

        return
      }

      if ((event.key === 'Delete' || event.key === 'Backspace') && onDeleteLayers !== undefined) {
        const removable = activeIds.filter((id) => {
          const item = layers.find((layer) => layer.id === id)

          return item !== undefined && !item.locked
        })

        if (removable.length > 0) {
          event.preventDefault()
          onDeleteLayers(removable)
        }

        return
      }

      const step = event.shiftKey ? 2 : event.altKey ? 0.1 : 0.5
      let dx = 0
      let dy = 0

      if (event.key === 'ArrowLeft') dx = -step
      else if (event.key === 'ArrowRight') dx = step
      else if (event.key === 'ArrowUp') dy = -step
      else if (event.key === 'ArrowDown') dy = step
      else return

      const movable = layers.filter((layer) => activeIds.includes(layer.id) && !layer.locked && layer.type !== 'scrim')
      if (movable.length === 0) return

      event.preventDefault()

      if (movable.length > 1 && onUpdateLayers !== undefined) {
        const updates: Record<string, Partial<TemplateLayer>> = {}
        for (const item of movable) {
          updates[item.id] = { x: clamp(item.x + dx, -50, 150), y: clamp(item.y + dy, -50, 220) }
        }
        onUpdateLayers(updates, true)
      } else {
        const item = movable[0]
        onUpdateLayer?.(item.id, { x: clamp(item.x + dx, -50, 150), y: clamp(item.y + dy, -50, 220) }, true)
      }
    }

    window.addEventListener('keydown', onKeyDown, true)

    return () => window.removeEventListener('keydown', onKeyDown, true)
  }, [editable, activeIds, layers, onUpdateLayer, onUpdateLayers, onDeleteLayers, onSelectLayer, onSelectLayers])

  // Measure selected layer rect for resize overlay
  useLayoutEffect(() => {
    if (!editable || selectedLayer === null || selectedLayer.locked || selectedLayer.type === 'scrim' || activeIds.length > 1) {
      setTargetRect(null)

      return
    }

    const container = containerRef.current
    const editor = editorRef.current
    if (container === null || editor === null) {
      setTargetRect(null)

      return
    }

    let cancelled = false

    const measure = () => {
      if (cancelled) return
      const el = container.querySelector<HTMLElement>(`[data-layer-id="${selectedLayer.id}"]`)
      if (el === null) {
        setTargetRect(null)

        return
      }

      const elRect = el.getBoundingClientRect()
      const editorRect = editor.getBoundingClientRect()
      const next: TargetBoxRect = {
        left: elRect.left - editorRect.left,
        top: elRect.top - editorRect.top,
        width: elRect.width,
        height: elRect.height
      }

      setTargetRect((prev) =>
        prev !== null && prev.left === next.left && prev.top === next.top && prev.width === next.width && prev.height === next.height
          ? prev
          : next
      )
    }

    measure()
    const observer = new ResizeObserver(measure)
    observer.observe(editor)
    const el = container.querySelector<HTMLElement>(`[data-layer-id="${selectedLayer.id}"]`)
    if (el !== null) observer.observe(el)
    window.addEventListener('resize', measure)

    return () => {
      cancelled = true
      observer.disconnect()
      window.removeEventListener('resize', measure)
    }
  }, [editable, selectedLayer, activeIds.length, aspect, layers])

  const startDrag = (layer: TemplateLayer, event: ReactPointerEvent<HTMLElement>) => {
    if (!editable || layer.locked || layer.type === 'scrim') return
    event.stopPropagation()

    if (document.activeElement instanceof HTMLElement) {
      document.activeElement.blur()
    }

    let nextIds: string[]
    if (event.shiftKey) {
      nextIds = activeIds.includes(layer.id)
        ? activeIds.filter((item) => item !== layer.id)
        : [...activeIds, layer.id]
      onSelectLayers?.(nextIds)
      onSelectLayer?.(nextIds[nextIds.length - 1] ?? null)
      if (!nextIds.includes(layer.id)) return
    } else if (activeIds.includes(layer.id) && activeIds.length > 1) {
      nextIds = activeIds
    } else {
      nextIds = [layer.id]
      onSelectLayers?.(nextIds)
      onSelectLayer?.(layer.id)
    }

    const container = containerRef.current
    if (container === null) return

    const canvasRect = container.getBoundingClientRect()
    const canvasWidth = Math.max(1, canvasRect.width)
    const elRect = event.currentTarget.getBoundingClientRect()
    const elWidthCqw = (elRect.width / canvasWidth) * 100
    const elHeightCqw = (elRect.height / canvasWidth) * 100
    const canvasH = canvasHeightCqw(aspect)

    const snapX: SnapCandidate[] = [
      // Canvas center X
      { offset: 50 - elWidthCqw / 2, linePos: canvasRect.width / 2, spanStart: 0, spanLength: canvasRect.height },
      // Left safe margin (6cqw)
      { offset: 6, linePos: (6 / 100) * canvasRect.width, spanStart: 0, spanLength: canvasRect.height },
      // Right safe margin (94cqw)
      { offset: 94 - elWidthCqw, linePos: (94 / 100) * canvasRect.width, spanStart: 0, spanLength: canvasRect.height }
    ]

    const snapY: SnapCandidate[] = [
      // Canvas center Y
      { offset: canvasH / 2 - elHeightCqw / 2, linePos: canvasRect.height / 2, spanStart: 0, spanLength: canvasRect.width },
      // Top safe margin (6cqw)
      { offset: 6, linePos: (6 / 100) * canvasRect.width, spanStart: 0, spanLength: canvasRect.width },
      // Bottom safe margin
      { offset: canvasH - 6 - elHeightCqw, linePos: ((canvasH - 6) / 100) * canvasRect.width, spanStart: 0, spanLength: canvasRect.width }
    ]

    // Sibling layer centers & left edges
    for (const sibling of layers) {
      if (sibling.id === layer.id || !sibling.visible || sibling.type === 'scrim' || nextIds.includes(sibling.id)) continue
      const sibEl = container.querySelector<HTMLElement>(`[data-layer-id="${sibling.id}"]`)
      if (sibEl === null) continue
      const sibRect = sibEl.getBoundingClientRect()
      const sibLeft = ((sibRect.left - canvasRect.left) / canvasWidth) * 100
      const sibCx = ((sibRect.left - canvasRect.left + sibRect.width / 2) / canvasWidth) * 100
      const sibTop = ((sibRect.top - canvasRect.top) / canvasWidth) * 100
      const sibCy = ((sibRect.top - canvasRect.top + sibRect.height / 2) / canvasWidth) * 100

      snapX.push(
        { offset: sibLeft, linePos: sibRect.left - canvasRect.left, spanStart: 0, spanLength: canvasRect.height },
        { offset: sibCx - elWidthCqw / 2, linePos: sibRect.left - canvasRect.left + sibRect.width / 2, spanStart: 0, spanLength: canvasRect.height }
      )
      snapY.push(
        { offset: sibTop, linePos: sibRect.top - canvasRect.top, spanStart: 0, spanLength: canvasRect.width },
        { offset: sibCy - elHeightCqw / 2, linePos: sibRect.top - canvasRect.top + sibRect.height / 2, spanStart: 0, spanLength: canvasRect.width }
      )
    }

    const origins: Record<string, { x: number; y: number }> = {}
    for (const id of nextIds) {
      const target = layers.find((item) => item.id === id)
      if (target !== undefined && !target.locked && target.type !== 'scrim') {
        origins[id] = { x: target.x, y: target.y }
      }
    }

    dragRef.current = {
      primaryId: layer.id,
      startX: event.clientX,
      startY: event.clientY,
      canvasWidth,
      origins,
      snapX,
      snapY
    }

    event.currentTarget.setPointerCapture(event.pointerId)
    event.preventDefault()
  }

  const moveDrag = (event: ReactPointerEvent<HTMLElement>) => {
    const drag = dragRef.current
    if (drag === null) return

    const primaryOrigin = drag.origins[drag.primaryId]
    if (primaryOrigin === undefined) return

    let nextX = primaryOrigin.x + ((event.clientX - drag.startX) / drag.canvasWidth) * 100
    let nextY = primaryOrigin.y + ((event.clientY - drag.startY) / drag.canvasWidth) * 100
    let vertical: SnapCandidate | null = null
    let horizontal: SnapCandidate | null = null

    if (!event.altKey) {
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

    setGuides((prev) => (prev.vertical === vertical && prev.horizontal === horizontal ? prev : { vertical, horizontal }))

    const dx = nextX - primaryOrigin.x
    const dy = nextY - primaryOrigin.y
    const ids = Object.keys(drag.origins)

    if (ids.length > 1 && onUpdateLayers !== undefined) {
      const updates: Record<string, Partial<TemplateLayer>> = {}
      for (const id of ids) {
        const base = drag.origins[id]
        updates[id] = { x: clamp(base.x + dx, -50, 150), y: clamp(base.y + dy, -50, 220) }
      }
      onUpdateLayers(updates, true)
    } else {
      onUpdateLayer?.(drag.primaryId, { x: clamp(nextX, -50, 150), y: clamp(nextY, -50, 220) }, true)
    }

    event.preventDefault()
  }

  const endDrag = (event: ReactPointerEvent<HTMLElement>) => {
    dragRef.current = null
    setGuides({ vertical: null, horizontal: null })
    if (event.currentTarget.hasPointerCapture(event.pointerId)) {
      event.currentTarget.releasePointerCapture(event.pointerId)
    }
  }

  const startResize = (handle: string, event: ReactPointerEvent<HTMLDivElement>) => {
    if (!editable || selectedLayer === null || targetRect === null || editorRef.current === null) return
    event.stopPropagation()
    event.preventDefault()

    const canvasWidth = Math.max(1, editorRef.current.getBoundingClientRect().width)
    const measuredH = Math.max(1, (targetRect.height / canvasWidth) * 100)
    const originH = selectedLayer.height ?? measuredH
    const aspectRatio =
      selectedLayer.naturalWidth && selectedLayer.naturalHeight && selectedLayer.naturalHeight > 0
        ? selectedLayer.naturalWidth / selectedLayer.naturalHeight
        : selectedLayer.width / Math.max(1, originH)

    const mode: LayerResizeState['mode'] =
      selectedLayer.type === 'logo' && selectedLayer.lockAspectRatio !== false
        ? 'logo-locked'
        : selectedLayer.type === 'slot' || selectedLayer.type === 'text'
          ? 'text'
          : 'box'

    resizeRef.current = {
      id: selectedLayer.id,
      handle,
      mode,
      startX: event.clientX,
      startY: event.clientY,
      canvasWidth,
      originX: selectedLayer.x,
      originY: selectedLayer.y,
      originW: selectedLayer.width,
      originH,
      originFontSize: selectedLayer.fontSize ?? 32,
      aspectRatio
    }

    event.currentTarget.setPointerCapture(event.pointerId)
  }

  const moveResize = (event: ReactPointerEvent<HTMLDivElement>) => {
    const drag = resizeRef.current
    if (drag === null || onUpdateLayer === undefined) return
    event.stopPropagation()
    event.preventDefault()

    const dx = ((event.clientX - drag.startX) / drag.canvasWidth) * 100
    const dy = ((event.clientY - drag.startY) / drag.canvasWidth) * 100

    if (drag.mode === 'logo-locked') {
      const sx = drag.handle.includes('e') ? 1 : -1
      const width = clamp(drag.originW + dx * sx, 4, 100)
      const height = clamp(width / Math.max(0.1, drag.aspectRatio), 2, 180)
      const x = drag.handle.includes('w') ? clamp(drag.originX + (drag.originW - width), -50, 150) : drag.originX
      const y = drag.handle.includes('n') ? clamp(drag.originY + (drag.originH - height), -50, 220) : drag.originY

      onUpdateLayer(drag.id, { x, y, width, height }, true)

      return
    }

    if (drag.mode === 'text') {
      if (drag.handle === 'e' || drag.handle === 'w') {
        const width = clamp(drag.handle === 'e' ? drag.originW + dx : drag.originW - dx, 8, 100)
        const x = drag.handle === 'w' ? clamp(drag.originX + (drag.originW - width), -50, 150) : drag.originX

        onUpdateLayer(drag.id, { x, width, height: null }, true)

        return
      }

      const sx = drag.handle.includes('e') ? 1 : -1
      const sy = drag.handle.includes('s') ? 1 : -1
      const base = Math.max(8, (drag.originW + drag.originH) / 2)
      const factor = 1 + (dx * sx + dy * sy) / base
      const fontSize = Math.round(Math.max(6, Math.min(500, drag.originFontSize * factor)))

      onUpdateLayer(drag.id, { fontSize, height: null }, true)

      return
    }

    let width = drag.originW
    let height = drag.originH
    let x = drag.originX
    let y = drag.originY

    if (drag.handle.includes('e')) width = drag.originW + dx
    if (drag.handle.includes('w')) width = drag.originW - dx
    if (drag.handle.includes('s')) height = drag.originH + dy
    if (drag.handle.includes('n')) height = drag.originH - dy

    width = clamp(width, 0.3, 120)
    height = clamp(height, 0.3, 220)

    if (drag.handle.includes('w')) x = clamp(drag.originX + (drag.originW - width), -50, 150)
    if (drag.handle.includes('n')) y = clamp(drag.originY + (drag.originH - height), -50, 220)

    onUpdateLayer(drag.id, { x, y, width, height }, true)
  }

  const endResize = (event: ReactPointerEvent<HTMLDivElement>) => {
    resizeRef.current = null
    if (event.currentTarget.hasPointerCapture(event.pointerId)) {
      event.currentTarget.releasePointerCapture(event.pointerId)
    }
  }

  const resolveSlotText = (slotKey: SlotKey): string => {
    if (slotKey === 'category' && !showCategory) return ''
    if (slotKey === 'source' && !showSource) return ''
    if (hiddenSlots.includes(slotKey)) return ''

    return values[slotKey] ?? ''
  }

  const resizeHandles = handlesForLayer(selectedLayer)

  return (
    <>
      <div
        ref={containerRef}
        className={cn('pointer-events-none absolute inset-0 overflow-hidden', zClassName)}
        style={{
          '--simedia-headline-scale': headlineScale,
          '--simedia-body-scale': bodyScale
        } as CSSProperties}
      >
        {layers.map((layer) => {
          if (!layer.visible) return null

          if (layer.type === 'scrim') {
            return (
              <div
                key={layer.id}
                aria-hidden='true'
                className='pointer-events-none absolute inset-0'
                style={{
                  background: scrimBackgroundCss(layer),
                  opacity: (layer.opacity ?? 90) / 100
                }}
              />
            )
          }

          const isSelected = activeIds.includes(layer.id)
          const interactive = editable && !layer.locked
          const rotation = layer.rotation ?? 0
          const borderWidth = layer.borderWidth ?? 0
          const borderColor = layer.borderColor && layer.borderColor !== 'transparent' ? layer.borderColor : 'transparent'

          const boxStyle: CSSProperties = {
            position: 'absolute',
            left: `${layer.x}cqw`,
            top: `${layer.y}cqw`,
            width: `${layer.width}cqw`,
            height: layer.height !== null ? `${layer.height}cqw` : 'auto',
            opacity: (layer.opacity ?? 100) / 100,
            transform: rotation !== 0 ? `rotate(${rotation}deg)` : undefined,
            transformOrigin: 'center',
            boxSizing: 'border-box',
            backgroundColor: layer.background && layer.background !== 'transparent' ? layer.background : 'transparent',
            borderRadius:
              layer.type === 'shape' && layer.shapeKind === 'circle'
                ? '9999px'
                : layer.borderRadius
                  ? px1080ToCqw(layer.borderRadius)
                  : undefined,
            border: borderWidth > 0 ? `${px1080ToCqw(borderWidth)} solid ${borderColor}` : undefined,
            padding:
              (layer.paddingX ?? 0) > 0 || (layer.paddingY ?? 0) > 0
                ? `${layer.paddingY ?? 0}cqw ${layer.paddingX ?? 0}cqw`
                : undefined
          }

          const interactiveClass = interactive
            ? cn(
                'pointer-events-auto cursor-grab touch-none select-none active:cursor-grabbing',
                !isSelected && 'hover:outline hover:outline-2 hover:outline-dashed hover:outline-blue-500/80',
                isSelected && activeIds.length > 1 && 'outline-[1.5px] outline-dashed outline-blue-500 outline-offset-2'
              )
            : 'pointer-events-none'

          const pointerHandlers = interactive
            ? {
                onPointerDown: (event: ReactPointerEvent<HTMLDivElement>) => startDrag(layer, event),
                onPointerMove: moveDrag,
                onPointerUp: endDrag,
                onPointerCancel: endDrag
              }
            : {}

          if (layer.type === 'shape') {
            const fill = layer.background && layer.background !== 'transparent' ? layer.background : '#FFFFFF'

            if (layer.shapeKind === 'stripes') {
              return (
                <div
                  key={layer.id}
                  data-layer-id={layer.id}
                  data-layer-type='shape'
                  className={interactiveClass}
                  style={{
                    ...boxStyle,
                    backgroundColor: 'transparent',
                    backgroundImage: `repeating-linear-gradient(-45deg, ${fill} 0 1.2cqw, transparent 1.2cqw 2.4cqw)`
                  }}
                  {...pointerHandlers}
                />
              )
            }

            if (layer.shapeKind === 'wave') {
              return (
                <div
                  key={layer.id}
                  data-layer-id={layer.id}
                  data-layer-type='shape'
                  className={interactiveClass}
                  style={{ ...boxStyle, backgroundColor: 'transparent', overflow: 'hidden' }}
                  {...pointerHandlers}
                >
                  <svg viewBox='0 0 1000 100' preserveAspectRatio='none' className='block size-full' aria-hidden='true'>
                    <path d='M0,18 Q500,100 1000,18 L1000,100 L0,100 Z' fill={fill} />
                  </svg>
                </div>
              )
            }

            return (
              <div
                key={layer.id}
                data-layer-id={layer.id}
                data-layer-type='shape'
                className={interactiveClass}
                style={boxStyle}
                {...pointerHandlers}
              />
            )
          }

          if (layer.type === 'logo') {
            return (
              <div
                key={layer.id}
                data-layer-id={layer.id}
                data-layer-type='logo'
                className={cn('flex items-center justify-center overflow-hidden', interactiveClass)}
                style={boxStyle}
                {...pointerHandlers}
              >
                {layer.src ? (
                  <img
                    src={layer.src}
                    alt={layer.name}
                    loading={imageLoading}
                    decoding='async'
                    draggable={false}
                    className='size-full select-none'
                    style={{ objectFit: layer.objectFit ?? 'contain' }}
                  />
                ) : editable ? (
                  <span className='border-border bg-muted/60 text-foreground flex size-full items-center justify-center border border-dashed text-[2cqw] font-medium'>
                    LOGO
                  </span>
                ) : null}
              </div>
            )
          }

          const isSlot = layer.type === 'slot'
          const slotKey = layer.slotKey ?? 'headline'
          const content = isSlot ? resolveSlotText(slotKey) : (layer.text ?? '')

          if (isSlot && content.trim() === '' && (layer.hideIfEmpty !== false || hiddenSlots.includes(slotKey))) {
            return null
          }

          const baseCqw = ptToCqw(layer.fontSize ?? (slotKey === 'headline' ? 54 : 22))
          const fontSizeCss =
            isSlot && slotKey === 'headline'
              ? `calc(${baseCqw}cqw * var(--simedia-headline-scale, 1))`
              : isSlot && slotKey === 'opening'
                ? `calc(${baseCqw}cqw * var(--simedia-body-scale, 1))`
                : `${baseCqw}cqw`

          const layerFontCss = resolveTemplateFontCss(layer.fontFamily)
          const textStyleCss: CSSProperties = {
            ...boxStyle,
            color: layer.color && layer.color !== 'transparent' ? layer.color : '#FFFFFF',
            fontFamily: layerFontCss,
            fontSize: fontSizeCss,
            fontWeight: layer.fontWeight ?? 700,
            textAlign: layer.textAlign ?? 'left',
            lineHeight: layer.lineHeight ?? 1.2,
            letterSpacing: layer.letterSpacing !== undefined ? `${layer.letterSpacing}em` : undefined,
            textTransform: layer.uppercase ? 'uppercase' : undefined,
            overflowWrap: 'break-word',
            whiteSpace: 'pre-wrap'
          }

          return (
            <div
              key={layer.id}
              data-layer-id={layer.id}
              data-layer-type={layer.type}
              data-layer-slot={isSlot ? slotKey : undefined}
              className={interactiveClass}
              style={textStyleCss}
              {...pointerHandlers}
            >
              {content}
            </div>
          )
        })}

        {showSafeGuides ? (
          <div aria-hidden='true' className='pointer-events-none absolute inset-0 z-30'>
            <div
              className='border-background/60 absolute border border-dashed'
              style={{ left: '6cqw', right: '6cqw', top: '6cqw', bottom: aspect === '9/16' ? '22%' : '6cqw' }}
            />
            {aspect === '9/16' ? (
              <div
                className='absolute inset-x-0 bottom-0 flex items-center justify-center border-t border-dashed border-amber-400/80 bg-amber-500/15'
                style={{ height: '22%' }}
              >
                <span className='bg-foreground/80 text-background rounded px-2 py-0.5 text-[2cqw] font-medium tracking-wide uppercase'>
                  Reels UI safe zone
                </span>
              </div>
            ) : null}
          </div>
        ) : null}
      </div>

      {editable ? (
        <TemplateSlideEditorOverlay
          activeGuides={guides}
          showResizeEditor={selectedLayer !== null && !selectedLayer.locked && selectedLayer.type !== 'scrim' && activeIds.length <= 1}
          editorRef={editorRef}
          targetRect={targetRect}
          resizeHandles={resizeHandles}
          onStartResize={startResize}
          onMoveResize={moveResize}
          onFinishResize={endResize}
        />
      ) : null}
    </>
  )
}

export default TemplateLayerCanvas
