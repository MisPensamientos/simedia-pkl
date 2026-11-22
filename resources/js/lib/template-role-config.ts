import type { TemplateRole } from '@/components/simedia/wizard/TemplateSlide'
import type {
  CustomTemplateConfig,
  CustomTemplateFrameKey,
  ElementColorStyle,
  RoleTemplateDesign,
  SlotKey,
  SlotOffset
} from '@/types/template-config'

export type ResolvedRoleTemplateConfig = {
  html: string
  css: string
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
    { key: 'handle', label: 'Handle' }
  ]
}

export const ROLE_SAMPLE_COPY: Record<CustomTemplateFrameKey, { headline: string; opening: string }> = {
  cover: { headline: 'A headline from your story', opening: 'A short explanation of the point this slide makes.' },
  content: { headline: 'The point this slide makes', opening: 'A short explanation that supports the point above.' },
  cta: { headline: 'Closing thought', opening: 'A closing call to action for the reader.' }
}

const topLevelDesign = (config: CustomTemplateConfig): ResolvedRoleTemplateConfig => ({
  html: config.html ?? '',
  css: config.css ?? '',
  slots: config.slots,
  slotOffsets: config.slotOffsets ?? {},
  slotStyles: config.slotStyles ?? {}
})

const roleDesign = (config: CustomTemplateConfig, role: CustomTemplateFrameKey): ResolvedRoleTemplateConfig => {
  const design = config.roles?.[role]
  const fallback = config.roles?.cover
  const source = design?.html?.trim() ? design : (fallback?.html?.trim() ? fallback : null)

  if (source === null) {
    return topLevelDesign(config)
  }

  return {
    html: source.html ?? '',
    css: source.css ?? '',
    slots: { ...config.slots, ...source.slots },
    slotOffsets: source.slotOffsets ?? {},
    slotStyles: source.slotStyles ?? {}
  }
}

export const resolveRoleTemplateConfig = (config: CustomTemplateConfig, role: TemplateRole): ResolvedRoleTemplateConfig =>
  config.designMode === 'per-role' ? roleDesign(config, toRoleKey(role)) : topLevelDesign(config)

export const hasRoleDesign = (config: CustomTemplateConfig, role: CustomTemplateFrameKey): boolean =>
  Boolean(config.roles?.[role]?.html?.trim())

export const patchRoleTemplateConfig = (
  config: CustomTemplateConfig,
  role: CustomTemplateFrameKey,
  updater: (current: RoleTemplateDesign) => RoleTemplateDesign
): CustomTemplateConfig => {
  if (config.designMode !== 'per-role') {
    const current = topLevelDesign(config)
    const next = updater({
      html: current.html,
      css: current.css,
      slots: current.slots,
      slotOffsets: current.slotOffsets,
      slotStyles: current.slotStyles
    })

    return {
      ...config,
      ...(next.html !== undefined ? { html: next.html } : {}),
      ...(next.css !== undefined ? { css: next.css } : {}),
      ...(next.slots !== undefined ? { slots: { ...config.slots, ...next.slots } } : {}),
      ...(next.slotOffsets !== undefined ? { slotOffsets: next.slotOffsets } : {}),
      ...(next.slotStyles !== undefined ? { slotStyles: next.slotStyles } : {})
    }
  }

  return {
    ...config,
    roles: {
      ...config.roles,
      [role]: updater(config.roles?.[role] ?? {})
    }
  }
}
