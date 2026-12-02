import type { CustomTemplateConfig, SlotKey, TemplateLayer } from '@/types/template-config'
import type { WizardAspect } from '@/types/wizard'

export type LayerCanvasAlign = 'left' | 'center-x' | 'right' | 'top' | 'center-y' | 'bottom'

export type ManualTemplateStarter = {
  id: string
  name: string
  description: string
  layers: () => TemplateLayer[]
}

const SLOT_LABELS: Record<SlotKey, string> = {
  category: 'Category badge',
  headline: 'Headline',
  opening: 'Opening text',
  handle: 'Account handle',
  source: 'News source'
}

export const canvasHeightCqw = (aspect: WizardAspect): number =>
  aspect === '9/16' ? 177.8 : aspect === '1/1' ? 100 : 125

export const createLayerId = (prefix: string): string => {
  const random = Math.random().toString(36).slice(2, 8)

  return `layer-${prefix}-${random}`
}

export const createSlotLayer = (slotKey: SlotKey): TemplateLayer => {
  const base = {
    id: createLayerId(slotKey),
    type: 'slot' as const,
    name: SLOT_LABELS[slotKey],
    visible: true,
    locked: false,
    slotKey,
    rotation: 0,
    opacity: 100
  }

  switch (slotKey) {
    case 'category':
      return {
        ...base,
        x: 7,
        y: 66,
        width: 28,
        height: null,
        hideIfEmpty: true,
        fontSize: 18,
        fontWeight: 700,
        textAlign: 'center',
        lineHeight: 1.1,
        letterSpacing: 0.08,
        uppercase: true,
        color: '#FFFFFF',
        background: '#10B981',
        borderColor: 'transparent',
        borderWidth: 0,
        borderRadius: 999,
        paddingX: 2.4,
        paddingY: 1.1
      }
    case 'headline':
      return {
        ...base,
        x: 7,
        y: 74,
        width: 86,
        height: null,
        hideIfEmpty: false,
        fontSize: 58,
        fontWeight: 800,
        textAlign: 'left',
        lineHeight: 1.09,
        letterSpacing: -0.02,
        uppercase: false,
        color: '#FAFAFA',
        background: 'transparent',
        borderColor: 'transparent',
        borderWidth: 0,
        borderRadius: 0,
        paddingX: 0,
        paddingY: 0
      }
    case 'opening':
      return {
        ...base,
        x: 7,
        y: 96,
        width: 86,
        height: null,
        hideIfEmpty: true,
        fontSize: 22,
        fontWeight: 400,
        textAlign: 'left',
        lineHeight: 1.42,
        letterSpacing: 0,
        uppercase: false,
        color: '#FFFFFF',
        background: 'transparent',
        borderColor: 'transparent',
        borderWidth: 0,
        borderRadius: 0,
        paddingX: 0,
        paddingY: 0
      }
    case 'handle':
      return {
        ...base,
        x: 7,
        y: 113,
        width: 45,
        height: null,
        hideIfEmpty: true,
        fontSize: 18,
        fontWeight: 600,
        textAlign: 'left',
        lineHeight: 1.2,
        letterSpacing: 0.04,
        uppercase: false,
        color: '#FAFAFA',
        background: 'transparent',
        borderColor: 'transparent',
        borderWidth: 0,
        borderRadius: 0,
        paddingX: 0,
        paddingY: 0
      }
    case 'source':
      return {
        ...base,
        x: 56,
        y: 4,
        width: 38,
        height: null,
        hideIfEmpty: true,
        fontSize: 14,
        fontWeight: 600,
        textAlign: 'right',
        lineHeight: 1.2,
        letterSpacing: 0.04,
        uppercase: true,
        color: '#FAFAFA',
        background: 'transparent',
        borderColor: 'transparent',
        borderWidth: 0,
        borderRadius: 0,
        paddingX: 0,
        paddingY: 0
      }
  }
}

export const createLogoLayer = ({
  src,
  naturalWidth = null,
  naturalHeight = null,
  name = 'Brand logo'
}: {
  src: string
  naturalWidth?: number | null
  naturalHeight?: number | null
  name?: string
}): TemplateLayer => {
  const width = 22
  const ratio =
    naturalWidth !== null && naturalHeight !== null && naturalWidth > 0 && naturalHeight > 0
      ? naturalHeight / naturalWidth
      : 0.5
  const height = Math.round(Math.max(4, Math.min(48, width * ratio)) * 10) / 10

  return {
    id: createLayerId('logo'),
    type: 'logo',
    name,
    visible: true,
    locked: false,
    x: 6,
    y: 5,
    width,
    height,
    rotation: 0,
    opacity: 100,
    src,
    objectFit: 'contain',
    lockAspectRatio: true,
    naturalWidth,
    naturalHeight,
    background: 'transparent',
    borderColor: 'transparent',
    borderWidth: 0,
    borderRadius: 0,
    paddingX: 0,
    paddingY: 0
  }
}

export const createTextLayer = (text = 'GESER →'): TemplateLayer => ({
  id: createLayerId('text'),
  type: 'text',
  name: 'Custom text',
  visible: true,
  locked: false,
  x: 65,
  y: 111,
  width: 28,
  height: null,
  rotation: 0,
  opacity: 100,
  text,
  fontSize: 18,
  fontWeight: 700,
  textAlign: 'center',
  lineHeight: 1.15,
  letterSpacing: 0.04,
  uppercase: false,
  color: '#FFFFFF',
  background: '#10B981',
  borderColor: 'transparent',
  borderWidth: 0,
  borderRadius: 999,
  paddingX: 2,
  paddingY: 1.1
})

export const createShapeLayer = (shapeKind: 'rectangle' | 'circle' | 'line' | 'stripes' | 'wave' = 'rectangle'): TemplateLayer => {
  if (shapeKind === 'line') {
    return {
      id: createLayerId('line'),
      type: 'shape',
      name: 'Accent line',
      visible: true,
      locked: false,
      x: 7,
      y: 71,
      width: 18,
      height: 0.6,
      rotation: 0,
      opacity: 100,
      shapeKind: 'line',
      background: '#10B981',
      borderColor: 'transparent',
      borderWidth: 0,
      borderRadius: 999
    }
  }

  if (shapeKind === 'stripes') {
    return {
      id: createLayerId('stripes'),
      type: 'shape',
      name: 'Diagonal stripes',
      visible: true,
      locked: false,
      x: 0,
      y: 87,
      width: 4,
      height: 35,
      rotation: 0,
      opacity: 100,
      shapeKind: 'stripes',
      background: '#F36F21',
      borderColor: 'transparent',
      borderWidth: 0,
      borderRadius: 0
    }
  }

  if (shapeKind === 'wave') {
    return {
      id: createLayerId('wave'),
      type: 'shape',
      name: 'Curved wave',
      visible: true,
      locked: false,
      x: 0,
      y: 72,
      width: 100,
      height: 9,
      rotation: 0,
      opacity: 100,
      shapeKind: 'wave',
      background: '#62DDE3',
      borderColor: 'transparent',
      borderWidth: 0,
      borderRadius: 0
    }
  }

  if (shapeKind === 'circle') {
    return {
      id: createLayerId('circle'),
      type: 'shape',
      name: 'Circle',
      visible: true,
      locked: false,
      x: 78,
      y: 10,
      width: 14,
      height: 14,
      rotation: 0,
      opacity: 90,
      shapeKind: 'circle',
      background: '#10B981',
      borderColor: 'transparent',
      borderWidth: 0,
      borderRadius: 999
    }
  }

  return {
    id: createLayerId('card'),
    type: 'shape',
    name: 'Card panel',
    visible: true,
    locked: false,
    x: 6,
    y: 66,
    width: 88,
    height: 46,
    rotation: 0,
    opacity: 95,
    shapeKind: 'rectangle',
    background: '#FFFFFF',
    borderColor: 'transparent',
    borderWidth: 0,
    borderRadius: 24
  }
}

export const createScrimLayer = (direction: 'bottom' | 'top' | 'full' = 'bottom'): TemplateLayer => ({
  id: createLayerId('scrim'),
  type: 'scrim',
  name: direction === 'top' ? 'Top gradient' : direction === 'full' ? 'Full tint' : 'Bottom gradient',
  visible: true,
  locked: true,
  x: 0,
  y: 0,
  width: 100,
  height: null,
  rotation: 0,
  opacity: direction === 'full' ? 45 : 90,
  scrimDirection: direction,
  scrimColor: '#000000',
  scrimCoverage: 78
})

export const duplicateLayer = (layer: TemplateLayer): TemplateLayer => ({
  ...layer,
  id: createLayerId(layer.type),
  name: `${layer.name} copy`.slice(0, 60),
  locked: false,
  x: Math.round(Math.min(140, layer.x + 3) * 10) / 10,
  y: Math.round(Math.min(200, layer.y + 3) * 10) / 10
})

export const MANUAL_TEMPLATE_STARTERS: ManualTemplateStarter[] = [
  {
    id: 'editorial-bottom',
    name: 'Editorial bottom',
    description: 'Dark bottom gradient, category pill, bold headline, opening text, and handle.',
    layers: () => [
      createScrimLayer('bottom'),
      createSlotLayer('source'),
      createSlotLayer('category'),
      createSlotLayer('headline'),
      createSlotLayer('opening'),
      createSlotLayer('handle'),
      createTextLayer('GESER →')
    ]
  },
  {
    id: 'floating-card',
    name: 'Floating card',
    description: 'Clean white editorial card anchored at the bottom, ideal for crisp dark typography.',
    layers: () => [
      createScrimLayer('top'),
      createSlotLayer('source'),
      {
        ...createShapeLayer('rectangle'),
        name: 'White card',
        x: 5,
        y: 62,
        width: 90,
        height: 56,
        background: '#FFFFFF',
        borderRadius: 28,
        opacity: 98
      },
      {
        ...createSlotLayer('category'),
        x: 10,
        y: 67,
        width: 26,
        background: '#0F172A',
        color: '#FFFFFF'
      },
      {
        ...createSlotLayer('headline'),
        x: 10,
        y: 75,
        width: 80,
        fontSize: 48,
        color: '#0F172A'
      },
      {
        ...createSlotLayer('opening'),
        x: 10,
        y: 95,
        width: 80,
        fontSize: 20,
        color: '#334155'
      },
      {
        ...createSlotLayer('handle'),
        x: 10,
        y: 110,
        width: 50,
        fontSize: 16,
        color: '#64748B'
      }
    ]
  },
  {
    id: 'minimal-center',
    name: 'Minimal centered',
    description: 'Full photo tint with centered accent line, headline, and handle.',
    layers: () => [
      createScrimLayer('full'),
      createSlotLayer('source'),
      {
        ...createShapeLayer('line'),
        x: 41,
        y: 44,
        width: 18,
        height: 0.9,
        background: '#FACC15'
      },
      {
        ...createSlotLayer('headline'),
        x: 8,
        y: 49,
        width: 84,
        fontSize: 56,
        textAlign: 'center',
        color: '#FFFFFF'
      },
      {
        ...createSlotLayer('opening'),
        x: 12,
        y: 74,
        width: 76,
        fontSize: 22,
        textAlign: 'center',
        color: '#E5E7EB'
      },
      {
        ...createSlotLayer('handle'),
        x: 25,
        y: 112,
        width: 50,
        textAlign: 'center',
        color: '#FFFFFF'
      }
    ]
  },
  {
    id: 'blank',
    name: 'Blank canvas',
    description: 'Start completely empty and place every slot, logo, text, and shape yourself.',
    layers: () => []
  }
]

export const syncSlotsFromLayers = (
  layers: TemplateLayer[],
  fallback: CustomTemplateConfig['slots']
): CustomTemplateConfig['slots'] => {
  if (layers.length === 0) {
    return fallback
  }

  const active = new Set<SlotKey>()
  for (const layer of layers) {
    if (layer.type === 'slot' && layer.visible && layer.slotKey !== undefined) {
      active.add(layer.slotKey)
    }
  }

  return {
    category: active.has('category'),
    headline: active.has('headline'),
    opening: active.has('opening'),
    handle: active.has('handle'),
    source: active.has('source')
  }
}

export const alignLayerToCanvas = (
  layer: TemplateLayer,
  align: LayerCanvasAlign,
  aspect: WizardAspect,
  measuredHeightCqw?: number
): Partial<TemplateLayer> => {
  const canvasH = canvasHeightCqw(aspect)
  const height = layer.height ?? measuredHeightCqw ?? 12
  const margin = 6

  switch (align) {
    case 'left':
      return { x: margin }
    case 'center-x':
      return { x: Math.round(((100 - layer.width) / 2) * 10) / 10 }
    case 'right':
      return { x: Math.round((100 - layer.width - margin) * 10) / 10 }
    case 'top':
      return { y: margin }
    case 'center-y':
      return { y: Math.round(((canvasH - height) / 2) * 10) / 10 }
    case 'bottom':
      return { y: Math.round((canvasH - height - margin) * 10) / 10 }
  }
}

export const hexToRgba = (hex: string, alpha: number): string => {
  const clean = hex.replace('#', '').trim()
  const clamped = Math.max(0, Math.min(1, alpha))

  if (clean.length === 3) {
    const r = Number.parseInt(clean[0] + clean[0], 16)
    const g = Number.parseInt(clean[1] + clean[1], 16)
    const b = Number.parseInt(clean[2] + clean[2], 16)

    return `rgba(${r}, ${g}, ${b}, ${clamped})`
  }

  if (clean.length === 6 || clean.length === 8) {
    const r = Number.parseInt(clean.slice(0, 2), 16)
    const g = Number.parseInt(clean.slice(2, 4), 16)
    const b = Number.parseInt(clean.slice(4, 6), 16)

    return `rgba(${r}, ${g}, ${b}, ${clamped})`
  }

  return `rgba(0, 0, 0, ${clamped})`
}

export const scrimBackgroundCss = (layer: TemplateLayer): string => {
  const color = layer.scrimColor && layer.scrimColor.startsWith('#') ? layer.scrimColor : '#000000'
  const coverage = Math.max(20, Math.min(100, layer.scrimCoverage ?? 78))
  const direction = layer.scrimDirection ?? 'bottom'

  if (direction === 'full') {
    return color
  }

  const mid = Math.round(coverage * 0.42)
  const fade = Math.round(coverage * 0.72)
  const dir = direction === 'top' ? 'to bottom' : 'to top'

  return `linear-gradient(${dir}, ${hexToRgba(color, 0.96)} 0%, ${hexToRgba(color, 0.72)} ${mid}%, ${hexToRgba(color, 0.22)} ${fade}%, ${hexToRgba(color, 0)} ${coverage}%)`
}

export const ptToCqw = (pt: number): number =>
  Number((((pt * 4) / 3) / 10.8).toFixed(3))

export const px1080ToCqw = (px: number): string =>
  px >= 900 ? '999px' : `${Number((px / 10.8).toFixed(3))}cqw`
