export type CustomTemplateValues = {
  category: string
  headline: string
  opening: string
  handle: string
  source: string
}

const escapeHtml = (value: string): string =>
  value
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;')

/** Substitute the trusted placeholders with escaped slide text. */
export const renderCustomTemplateHtml = (html: string, values: CustomTemplateValues): string => {
  const withoutEmpty = html.replace(
    /<([a-z][\w-]*)([^>]*\bdata-hide-if-empty\b[^>]*)>(.*?)<\/\1>/gis,
    (full, _tag: string, _attributes: string, inner: string) => {
      const keys = [...inner.matchAll(/\{\{\s*(category|headline|opening|handle|source)\s*\}\}/gi)].map((match) => match[1].toLowerCase())

      return keys.length > 0 && keys.every((key) => (values[key as keyof CustomTemplateValues] ?? '').trim() === '')
        ? ''
        : full
    }
  )
  let rendered = withoutEmpty

  for (const [key, value] of Object.entries(values)) {
    rendered = rendered.replace(new RegExp(`\\{\\{\\s*${key}\\s*\\}\\}`, 'gi'), escapeHtml(value))
  }

  return rendered
}
