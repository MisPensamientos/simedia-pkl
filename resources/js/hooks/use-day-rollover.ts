import { useEffect } from 'react'

import { router } from '@inertiajs/react'

import { witaDate } from '@/lib/dashboard'

/**
 * Reload once when the WITA calendar day moves past the server's `lastDay`.
 *
 * Every window on these pages is anchored to `lastDay` (7/30/90-day filters, the 14-day activity
 * bar, the calendar's "today"), and the props never change on their own. A tab left open overnight
 * would keep drawing yesterday. One timer, one comparison, no polling.
 */
export const useDayRollover = (lastDay: string): void => {
  useEffect(() => {
    const timer = window.setInterval(() => {
      if (witaDate(new Date().toISOString()) === lastDay) {
        return
      }

      router.reload()
    }, 60_000)

    return () => window.clearInterval(timer)
  }, [lastDay])
}
