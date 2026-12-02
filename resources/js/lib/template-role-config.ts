import type { TemplateRole } from '@/components/simedia/wizard/TemplateSlide'
import type {
  CustomTemplateConfig,
  CustomTemplateFrameKey,
  ElementColorStyle,
  RoleTemplateDesign,
  SlotKey,
  SlotOffset,
  TemplateLayer
} from '@/types/template-config'

export type ResolvedRoleTemplateConfig = {
  html: string
  css: string
  layers: TemplateLayer[]
  slots: CustomTemplateConfig['slots']
  slotOffsets: Partial<Record<string, SlotOffset>>
  slotStyles: Partial<Record<string, ElementColorStyle>>
}

export const toRoleKey = (role: TemplateRole): CustomTemplateFrameKey => role === 'single' ? 'cover' : role

export const ROLE_SLOT_DEFINITIONS: Record<CustomTemplateFrameKey, readonly { key: SlotKey; label: string }[]> = {
  cover: [
    { key: 'category', label: 'Category' },
    { key: 'headline', label: 'Headline' },
    { key: 'opening', label: 'Opening text' },
    { key: 'handle', label: 'Handle' },
    { key: 'source', label: 'Source' }
  ],
  content: [
    { key: 'headline', label: 'Point title' },
    { key: 'opening', label: 'Explanation' },
    { key: 'handle', label: 'Handle' },
    { key: 'source', label: 'Source' }
  ],
  cta: [
    { key: 'headline', label: 'Conclusion title' },
    { key: 'opening', label: 'Closing text' },
    { key: 'handle', label: 'Handle' },
    { key: 'source', label: 'Source' }
  ]
}

export const ROLE_SAMPLE_COPY: Record<CustomTemplateFrameKey, { headline: string; opening: string }> = {
  cover: { headline: 'A headline from your story', opening: 'A short explanation of the point this slide makes.' },
  content: { headline: 'The point this slide makes', opening: 'A short explanation that supports the point above.' },
  cta: { headline: 'Closing thought', opening: 'A closing call to action for the reader.' }
}

const EMPTY_OFFSETS: Partial<Record<string, SlotOffset>> = {}
const EMPTY_STYLES: Partial<Record<string, ElementColorStyle>> = {}
const EMPTY_LAYERS: TemplateLayer[] = []

const topLevelDesign = (config: CustomTemplateConfig, role?: CustomTemplateFrameKey): ResolvedRoleTemplateConfig => {
  const roleOverride = role !== undefined ? config.roles?.[role] : undefined

  return {
    html: config.html ?? '',
    css: config.css ?? '',
    layers: roleOverride?.layers ?? config.layers ?? EMPTY_LAYERS,
    slots: roleOverride?.slots !== undefined ? { ...config.slots, ...roleOverride.slots } : config.slots,
    slotOffsets: roleOverride?.slotOffsets ?? config.slotOffsets ?? EMPTY_OFFSETS,
    slotStyles: roleOverride?.slotStyles ?? config.slotStyles ?? EMPTY_STYLES
  }
}

const hasContent = (design?: RoleTemplateDesign | null): boolean =>
  Boolean(design?.html?.trim()) || (design?.layers?.length ?? 0) > 0

const roleDesign = (config: CustomTemplateConfig, role: CustomTemplateFrameKey): ResolvedRoleTemplateConfig => {
  const design = config.roles?.[role]
  const fallback = config.roles?.cover
  const source = hasContent(design) ? design : (hasContent(fallback) ? fallback : null)

  if (source === null || source === undefined) {
    return topLevelDesign(config, role)
  }

  return {
    html: source.html ?? '',
    css: source.css ?? '',
    layers: design?.layers ?? source.layers ?? config.layers ?? EMPTY_LAYERS,
    slots: { ...config.slots, ...source.slots, ...design?.slots },
    slotOffsets: design?.slotOffsets ?? source.slotOffsets ?? config.slotOffsets ?? EMPTY_OFFSETS,
    slotStyles: design?.slotStyles ?? source.slotStyles ?? config.slotStyles ?? EMPTY_STYLES
  }
}

export const resolveRoleTemplateConfig = (config: CustomTemplateConfig, role: TemplateRole): ResolvedRoleTemplateConfig => {
  const roleKey = toRoleKey(role)

  return config.designMode === 'per-role' ? roleDesign(config, roleKey) : topLevelDesign(config, roleKey)
}

export const hasRoleDesign = (config: CustomTemplateConfig, role: CustomTemplateFrameKey): boolean =>
  hasContent(config.roles?.[role])

export const patchRoleTemplateConfig = (
  config: CustomTemplateConfig,
  role: CustomTemplateFrameKey,
  updater: (current: RoleTemplateDesign) => RoleTemplateDesign
): CustomTemplateConfig => {
  const current = resolveRoleTemplateConfig(config, role)
  const next = updater({
    html: current.html,
    css: current.css,
    layers: current.layers,
    slots: current.slots,
    slotOffsets: current.slotOffsets,
    slotStyles: current.slotStyles
  })

  if (config.designMode !== 'per-role') {
    const slotsChanged = next.slots !== undefined && next.slots !== current.slots
    const offsetsChanged = next.slotOffsets !== undefined && next.slotOffsets !== current.slotOffsets
    const stylesChanged = next.slotStyles !== undefined && next.slotStyles !== current.slotStyles
    const layersChanged = next.layers !== undefined && next.layers !== current.layers
    const existingRole = config.roles?.[role]

    return {
      ...config,
      ...(next.html !== undefined && next.html !== current.html ? { html: next.html } : {}),
      ...(next.css !== undefined && next.css !== current.css ? { css: next.css } : {}),
      ...(layersChanged ? { layers: next.layers } : {}),
      ...(slotsChanged || offsetsChanged || stylesChanged
        ? {
            roles: {
              ...config.roles,
              [role]: {
                ...existingRole,
                ...(slotsChanged ? { slots: { ...existingRole?.slots, ...next.slots } } : {}),
                ...(offsetsChanged ? { slotOffsets: next.slotOffsets } : {}),
                ...(stylesChanged ? { slotStyles: next.slotStyles } : {})
              }
            }
          }
        : {})
    }
  }

  return {
    ...config,
    roles: {
      ...config.roles,
      [role]: {
        ...config.roles?.[role],
        ...next
      }
    }
  }
}
