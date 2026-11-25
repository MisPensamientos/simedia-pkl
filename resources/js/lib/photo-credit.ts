/** Credit labels shared by the slide canvas and the saved caption. */

export type CreditInput = {
  showSource?: boolean
  newsSource?: string | null
}

const clean = (value?: string | null): string => (value ?? '').trim()

/** Normalize any source label into a single "Sumber: ..." badge string. */
export function formatSourceBadge(newsSource?: string | null): string {
  const source = clean(newsSource).replace(/^sumber\s*:\s*/i, '').trim()

  return source !== '' ? `Sumber: ${source}` : ''
}

/** One source line, only when the operator has chosen to show it. */
export function creditLines({ showSource, newsSource }: CreditInput): string[] {
  const badge = formatSourceBadge(newsSource)

  return showSource && badge !== '' ? [badge] : []
}

/** Append only lines the caption does not already contain, with one blank line between blocks. */
export function appendCreditLines(caption: string, lines: string[]): string {
  const body = clean(caption)
  const missing = lines.filter((line) => line.trim() !== '' && !body.includes(line))

  if (missing.length === 0) {
    return body
  }

  return body === '' ? missing.join('\n') : `${body}\n\n${missing.join('\n')}`
}

/** Remove only complete credit lines, e.g. when its checkbox is turned off. */
export function removeCreditLines(caption: string, lines: string[]): string {
  const body = clean(caption)
  const remove = new Set(lines.map((line) => line.trim()))

  return body
    .split('\n')
    .filter((line) => !remove.has(line.trim()))
    .join('\n')
    .replace(/\n{3,}/g, '\n\n')
    .trim()
}
