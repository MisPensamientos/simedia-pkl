/**
 * Display helpers for the Accounts page.
 *
 * `AccountRow` lives here rather than beside the sample rows: the server sends these rows now, and
 * the type is the contract both sides agree on.
 *
 * shortcut: `mockSecret` is a placeholder from the server, never a credential. Remove the field and
 * the mask helper when Instagram OAuth lands.
 */

import type { Platform } from '@/configs/platforms'
import type { NarviaTemplate } from '@/types/narvia-types'

/** One row of the accounts table, as the server shapes it. */
export type AccountRow = {
  id: number
  handle: string
  username: string
  location: string
  templateId: string
  platform: Platform['value']
  profilePictureUrl: string | null
  connected: boolean
  mockSecret: string
  connectedAt: string | null
  lastVerifiedAt: string | null
}

/**
 * Resolve a row's template from the list the client already carries.
 *
 * The dialog dereferences the result without a null check, and every workspace has at least the
 * default design, so a missing match falls back to the first template rather than to null.
 */
export const templateFor = (row: AccountRow, templates: NarviaTemplate[]): NarviaTemplate =>
  templates.find((template) => template.id === row.templateId) ?? templates[0]

/** The whole value is hidden; one bullet per character, nothing readable. */
export const maskSecret = (value: string): string => '•'.repeat(value.length)

export const DISPLAY_TIMEZONE = 'Asia/Makassar'

/** WITA date; a missing or malformed timestamp reads as an em dash, not "Invalid Date". */
export const formatDate = (iso: string | null): string => {
  if (!iso) {
    return '—'
  }

  const date = new Date(iso)

  if (Number.isNaN(date.getTime())) {
    return '—'
  }

  return new Intl.DateTimeFormat('en-GB', { dateStyle: 'medium', timeZone: DISPLAY_TIMEZONE }).format(
    date
  )
}
