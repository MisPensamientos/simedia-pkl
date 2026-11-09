import { useEffect } from 'react'

import { usePoll } from '@inertiajs/react'

/**
 * Keep the account rows fresh while the operator is on the page.
 *
 * A connection finished in another tab, or a `verify` the provider answered slowly, changes the
 * table without a page visit. The poll is off while the setup wizard is open: the wizard holds
 * province and template in local state, and a reload would rewrite the rows under the operator's
 * hands.
 */
export const useAccountsWatch = (active: boolean): void => {
  const poll = usePoll(5000, { only: ['accounts'] }, { autoStart: active })

  useEffect(() => {
    if (active) {
      poll.start()
    } else {
      poll.stop()
    }
  }, [active])
}
