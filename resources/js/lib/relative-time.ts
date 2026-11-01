/**
 * Time since publication, in words.
 *
 * `now` is a parameter so the value can be checked without waiting for a clock.
 */
export const relativeTime = (iso: string, now = Date.now()): string => {
  const minutes = Math.max(0, Math.round((now - new Date(iso).getTime()) / 60000))

  if (minutes < 60) {
    return `${minutes} ${minutes === 1 ? 'minute' : 'minutes'} ago`
  }

  const hours = Math.round(minutes / 60)

  if (hours < 24) {
    return `${hours} ${hours === 1 ? 'hour' : 'hours'} ago`
  }

  const days = Math.round(hours / 24)

  return `${days} ${days === 1 ? 'day' : 'days'} ago`
}
