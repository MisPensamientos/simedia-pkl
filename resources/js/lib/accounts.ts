/**
 * Display helpers for the Accounts page.
 *
 * shortcut: `mockSecret` is invented sample data; a real product never sends credentials to the
 * client. Remove the field and this mask when Instagram OAuth lands.
 */

/** The whole value is hidden; one bullet per character, nothing readable. */
export const maskSecret = (value: string): string => '•'.repeat(value.length)

/** WITA date; a missing or malformed timestamp reads as an em dash, not "Invalid Date". */
export const formatDate = (iso: string | null): string => {
  if (!iso) {
    return '—'
  }

  const date = new Date(iso)

  if (Number.isNaN(date.getTime())) {
    return '—'
  }

  return new Intl.DateTimeFormat('en-GB', { dateStyle: 'medium', timeZone: 'Asia/Makassar' }).format(
    date
  )
}
