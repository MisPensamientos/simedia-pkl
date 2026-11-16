import { CheckIcon } from '@phosphor-icons/react'

import { ScrollArea } from '@/components/ui/scroll-area'
import { cn } from '@/lib/utils'
import type { InstagramAccount } from '@/types/narvia-types'

const usable = (account: InstagramAccount) => account.connected && account.status === 'connected'

/**
 * Account step of the setup.
 *
 * One row per account: handle, province, and a written status. The chosen row gets a check on the
 * right — the row's background does not change, so selection never competes with hover. An account
 * that cannot publish says why in its own row instead of failing silently further on.
 *
 * Clicking a row only selects it. Moving to the next question belongs to the setup's footer, so
 * there is one way forward on every screen.
 *
 * Nothing is preselected: publishing is irreversible, so the operator has to name the account
 * themselves rather than accept one the flow guessed.
 */
export const CreateAccountDialog = ({
  accounts,
  selectedId,
  onSelect
}: {
  accounts: InstagramAccount[]
  /** The account the page already holds, so coming back to this step shows the current choice. */
  selectedId: string | null
  onSelect: (account: InstagramAccount) => void
}) => {
  const activeId = selectedId

  if (accounts.length === 0) {
    return (
      <p className='text-muted-foreground px-5 py-8 text-center text-sm'>
        No accounts yet. Connect an Instagram account first.
      </p>
    )
  }

  return (
    <ScrollArea className='my-auto max-h-full min-h-0 w-full overflow-hidden'>
      <ul role='listbox' aria-label='Accounts' className='pr-3'>
      {accounts.map((account) => {
        const active = account.id === activeId
        const disabled = !usable(account)
        const location = account.location?.trim()

        return (
          <li key={account.id} className='border-border border-b last:border-b-0'>
            <button
              type='button'
              role='option'
              aria-selected={active}
              disabled={disabled}
              onClick={() => {
                onSelect(account)
              }}
              className={cn(
                'focus-visible:ring-ring flex w-full items-center gap-3 px-5 py-2.5 text-left transition-colors focus-visible:ring-2 focus-visible:outline-none focus-visible:ring-inset',
                disabled ? 'cursor-not-allowed opacity-55' : 'hover:bg-muted/60'
              )}
            >
              {account.profile_picture_url ? (
                <img
                  src={account.profile_picture_url}
                  alt=''
                  width={32}
                  height={32}
                  decoding='async'
                  className='size-8 shrink-0 rounded-full object-cover'
                />
              ) : (
                <span aria-hidden='true' className='bg-muted size-8 shrink-0 rounded-full' />
              )}

              <span className='flex min-w-0 flex-1 flex-col'>
                <span className='text-foreground truncate text-sm font-medium'>{account.handle}</span>
                <span className='text-muted-foreground truncate text-xs'>
                  {location ? location : 'No location set'}
                  {' · '}
                  {disabled ? 'Needs reconnect' : 'Connected'}
                </span>
              </span>

              {active ? <CheckIcon aria-hidden='true' className='size-4 shrink-0' weight='bold' /> : null}
            </button>
          </li>
        )
      })}
      </ul>
    </ScrollArea>
  )
}

export default CreateAccountDialog
