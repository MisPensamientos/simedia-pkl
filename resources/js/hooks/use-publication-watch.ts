import { useEffect } from 'react'

import { usePoll } from '@inertiajs/react'

import type { Publication, PublicationState } from '@/types/narvia-types'

/** States that can still change on their own; everything else is terminal. */
export const OPEN_STATES: PublicationState[] = ['PENDING', 'SUBMITTING', 'UNKNOWN']

export const needsPolling = (publications: Publication[]): boolean =>
  publications.some((publication) => OPEN_STATES.includes(publication.state))

/**
 * Keep the publication rows fresh while any of them can still move.
 *
 * The server owns the states; the worker and the scheduler move them without telling the page. A
 * finished workspace polls nothing, and the partial reload asks only for the props the page reads,
 * so a poll costs the same as a page visit minus the queries the page does not need.
 */
export const usePublicationWatch = (publications: Publication[], only: string[]): void => {
  const open = needsPolling(publications)
  const poll = usePoll(3000, { only }, { autoStart: open })

  // Started and stopped by hand because `autoStart` is read once, at mount.
  useEffect(() => {
    if (open) {
      poll.start()
    } else {
      poll.stop()
    }
  }, [open])
}
