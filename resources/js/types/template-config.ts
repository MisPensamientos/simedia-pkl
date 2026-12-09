export type SlotKey = 'category' | 'headline' | 'opening' | 'handle' | 'source'
export type TemplateDesignMode = 'shared' | 'per-role'

export type SlotOffset = { x: number; y: number }

export type TemplateLayerType = 'slot' | 'logo' | 'text' | 'shape' | 'scrim'

export type TemplateLayer = {
  id: string
  type: TemplateLayerType
  name: string
  visible: boolean
  locked: boolean
  /** Left position in cqw (1 cqw = 1% of 1080px canvas width). */
  x: number
  /** Top position in cqw (1 cqw = 1% of 1080px canvas width). */
  y: number
  /** Width in cqw. */
  width: number
  /** Height in cqw, or null for auto-height text/slot or full-bleed scrim. */
  height: number | null
  rotation?: number
  opacity?: number

  slotKey?: SlotKey
  hideIfEmpty?: boolean

  text?: string

  fontFamily?: string | null
  fontSize?: number
  fontWeight?: 400 | 500 | 600 | 700 | 800
  textAlign?: 'left' | 'center' | 'right' | 'justify'
  lineHeight?: number
  letterSpacing?: number
  uppercase?: boolean
  color?: string | null

  shapeKind?: 'rectangle' | 'circle' | 'line' | 'stripes' | 'wave'
  background?: string | null
  borderColor?: string | null
  borderWidth?: number
  borderRadius?: number
  paddingX?: number
  paddingY?: number

  src?: string
  objectFit?: 'contain' | 'cover'
  lockAspectRatio?: boolean
  naturalWidth?: number | null
  naturalHeight?: number | null

  scrimDirection?: 'bottom' | 'top' | 'full'
  scrimColor?: string
  scrimCoverage?: number
}

export type StyleTargetKey =
  | 'category'
  | 'headline'
  | 'opening'
  | 'handle'
  | 'source'
  | 'panel'
  | 'card'
  | 'ornament'
  | `ornament-${number}`

export type ElementColorStyle = {
  color?: string | null
  background?: string | null
  fontFamily?: string | null
  fontSize?: number | null
  width?: number | null
  height?: number | null
  scale?: number | null
}

export type CustomTemplateFrameKey = 'cover' | 'content' | 'cta'

export type RoleTemplateDesign = {
  html?: string
  css?: string
  layers?: TemplateLayer[]
  slotOffsets?: Partial<Record<StyleTargetKey, SlotOffset>>
  slotStyles?: Partial<Record<StyleTargetKey, ElementColorStyle>>
  slots?: Partial<CustomTemplateConfig['slots']>
}

export type CustomTemplateConfig = {
  designMode?: TemplateDesignMode
  fontFamily?: string | null
  roles?: Partial<Record<CustomTemplateFrameKey, RoleTemplateDesign>>
  html?: string
  css?: string
  layers?: TemplateLayer[]
  frames: Record<CustomTemplateFrameKey, string | null>
  colors: {
    accent: string
    tag: string
    ink: string
    footer: string
    scrim: string
    scrimOpacity: number
  }
  layout: {
    verticalAlign: 'top' | 'center' | 'bottom'
    textAlign: 'left' | 'center'
    paddingX: number
    paddingY: number
  }
  slotOffsets?: Partial<Record<StyleTargetKey, SlotOffset>>
  slotStyles?: Partial<Record<StyleTargetKey, ElementColorStyle>>
  slots: {
    category: boolean
    headline: boolean
    opening: boolean
    handle: boolean
    source: boolean
  }
}

export const DEFAULT_CUSTOM_TEMPLATE_CONFIG: CustomTemplateConfig = {
  designMode: 'shared',
  frames: { cover: null, content: null, cta: null },
  colors: {
    accent: 'oklch(0.61 0.134 161)',
    tag: 'oklch(0.35 0.09 161)',
    ink: 'oklch(0.98 0 0)',
    footer: 'oklch(0.27 0.06 161 / 55%)',
    scrim: 'linear-gradient(to top, rgba(0,0,0,0.92), rgba(0,0,0,0))',
    scrimOpacity: 80
  },
  layout: { verticalAlign: 'bottom', textAlign: 'left', paddingX: 8, paddingY: 12 },
  slots: { category: true, headline: true, opening: true, handle: true, source: true }
}
