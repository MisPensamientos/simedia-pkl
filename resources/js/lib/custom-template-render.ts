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

const onlyPlaceholders = (inner: string): boolean =>
  inner.replace(/\{\{\s*(category|headline|opening|handle|source)\s*\}\}/gi, '').trim() === ''

const addStyle = (attributes: string, style: string): string =>
  /\bstyle\s*=/.test(attributes)
    ? attributes.replace(/\bstyle\s*=\s*"([^"]*)"/i, (_match, current: string) => `style="${current}${current.endsWith(';') ? '' : ';'}${style}"`)
    : `${attributes} style="${style}"`

/** Substitute the trusted placeholders with escaped slide text. */
export const renderCustomTemplateHtml = (
  html: string,
  values: CustomTemplateValues,
  hiddenSlots: SlotKey[] = [],
): string => {
  const withSource = values.source.trim() !== '' && !/\{\{\s*source\s*\}\}/i.test(html)
    ? html + '<div data-slot="source" style="position:absolute;top:4cqw;right:4cqw;font-size:2cqw;font-weight:600;padding:0.8cqw 1.8cqw;border-radius:999px;background:rgba(0,0,0,0.45);color:#ffffff;">{{source}}</div>'
    : html
  const withoutEmpty = withSource.replace(
    /<([a-z][\w-]*)([^>]*\bdata-hide-if-empty\b[^>]*)>(.*?)<\/\1>/gis,
    (full, _tag: string, _attributes: string, inner: string) => {
      const keys = placeholders(inner)

      return keys.length > 0
        && keys.every((key) => !hiddenSlots.includes(key) && (values[key] ?? '').trim() === '')
        && onlyPlaceholders(inner)
        ? ''
        : full
    }
  )

  const withSlots = withoutEmpty.replace(
    /<([a-z][\w-]*)([^>]*)>([^<]*)<\/\1>/gi,
    (full, tag: string, attributes: string, inner: string) => {
      const keys = placeholders(inner)

      if (keys.length === 0) {
        return full
      }

      const hidden = keys.filter((key) => hiddenSlots.includes(key))

      if (hidden.length === keys.length && onlyPlaceholders(inner)) {
        let nextAttributes = attributes

        if (! /\bdata-slot\s*=/.test(nextAttributes)) {
          nextAttributes += ` data-slot="${keys[0]}"`
        }

        return `<${tag}${addStyle(nextAttributes, 'visibility:hidden;pointer-events:none;')} data-slot-hidden="true">${inner}</${tag}>`
      }

      if (keys.every((key) => (values[key] ?? '').trim() === '') && onlyPlaceholders(inner)) {
        return ''
      }

      if (keys.some((key) => (values[key] ?? '').trim() === '')) {
        return full
      }

      if (keys.length !== 1) {
        return full
      }

      let nextAttributes = attributes

      if (! /\bdata-slot\s*=/.test(nextAttributes)) {
        nextAttributes += ` data-slot="${keys[0]}"`
      }

      return `<${tag}${nextAttributes}>${inner}</${tag}>`
    }
  )

  const promoted = withSlots.replace(
    /<([a-z][\w-]*)([^>]*)>\s*<([a-z][\w-]*)([^>]*\bdata-slot="(category|headline|opening|handle|source)"[^>]*)>([^<]*)<\/\3>\s*<\/\1>/gis,
    (_full, outerTag: string, outerAttributes: string, _innerTag: string, innerAttributes: string, key: string) => {
      let nextOuter = outerAttributes

      if (! /\bdata-slot\s*=/.test(nextOuter)) {
        nextOuter += ` data-slot="${key}"`
      }

      if (/data-slot-hidden="true"/i.test(innerAttributes)) {
        nextOuter = addStyle(nextOuter, 'visibility:hidden;pointer-events:none;')
      }

      const innerWithoutSlot = innerAttributes.replace(/\s*data-slot="category"|\s*data-slot="headline"|\s*data-slot="opening"|\s*data-slot="handle"|\s*data-slot="source"/i, '')

      return `<${outerTag}${nextOuter}><${_innerTag}${innerWithoutSlot}>{{${key}}}</${_innerTag}></${outerTag}>`
    }
  )

  let rendered = promoted

  if ((rendered.match(/data-part="ornament"/g) ?? []).length > 1) {
    let index = 0
    rendered = rendered.replace(/data-part="ornament"/g, () => `data-part="ornament-${++index}"`)
  }

  for (const key of SLOT_KEYS) {
    rendered = rendered.replace(new RegExp(`\\{\\{\\s*${key}\\s*\\}\\}`, 'gi'), escapeHtml(values[key]))
  }

  return rendered
}
