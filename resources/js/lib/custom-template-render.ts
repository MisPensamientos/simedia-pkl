export type CustomTemplateValues = {
  category: string
  headline: string
  opening: string
  handle: string
  source: string
}

export type SlotKey = keyof CustomTemplateValues
export type SlotOffset = { x: number; y: number }

const SLOT_KEYS: SlotKey[] = ['category', 'headline', 'opening', 'handle', 'source']

const escapeHtml = (value: string): string =>
  value
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;')

const placeholders = (inner: string): SlotKey[] =>
  [...inner.matchAll(/\{\{\s*(category|headline|opening|handle|source)\s*\}\}/gi)]
    .map((match) => match[1].toLowerCase() as SlotKey)

/** Substitute the trusted placeholders with escaped slide text. */
export const renderCustomTemplateHtml = (
  html: string,
  values: CustomTemplateValues,
  offsets: Partial<Record<SlotKey, SlotOffset>> = {}
): string => {
  const withoutEmpty = html.replace(
    /<([a-z][\w-]*)([^>]*\bdata-hide-if-empty\b[^>]*)>(.*?)<\/\1>/gis,
    (full, _tag: string, _attributes: string, inner: string) => {
      const keys = placeholders(inner)

      return keys.length > 0 && keys.every((key) => (values[key] ?? '').trim() === '') ? '' : full
    }
  )

  const withSlots = withoutEmpty.replace(
    /<([a-z][\w-]*)([^>]*)>([^<]*)<\/\1>/gi,
    (full, tag: string, attributes: string, inner: string) => {
      const keys = placeholders(inner)

      if (keys.length === 0) {
        return full
      }

      if (keys.every((key) => (values[key] ?? '').trim() === '')) {
        return ''
      }

      if (keys.some((key) => (values[key] ?? '').trim() === '')) {
        return full
      }

      if (keys.length !== 1) {
        return full
      }

      const key = keys[0]
      const offset = offsets[key]
      let nextAttributes = attributes

      if (! /\bdata-slot\s*=/.test(nextAttributes)) {
        nextAttributes += ` data-slot="${key}"`
      }

      if (offset !== undefined && (offset.x !== 0 || offset.y !== 0)) {
        const translate = `translate:${offset.x}cqw ${offset.y}cqh;`

        nextAttributes = /\bstyle\s*=/.test(nextAttributes)
          ? nextAttributes.replace(/\bstyle\s*=\s*"([^"]*)"/i, (_match, style: string) => `style="${style}${translate}"`)
          : `${nextAttributes} style="${translate}"`
      }

      return `<${tag}${nextAttributes}>${inner}</${tag}>`
    }
  )

  let rendered = withSlots

  for (const key of SLOT_KEYS) {
    rendered = rendered.replace(new RegExp(`\\{\\{\\s*${key}\\s*\\}\\}`, 'gi'), escapeHtml(values[key]))
  }

  return rendered
}
