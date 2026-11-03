import { useState } from 'react'

import { CheckIcon } from '@phosphor-icons/react'

import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog'
import { cn } from '@/lib/utils'
import type { InstagramAccount } from '@/types/narvia-types'

const usable = (account: InstagramAccount) => account.connected && account.status === 'connected'

/**
 * Account picker, shown after the mode step.
 *
 * One row per account: handle, name, and a written status. The chosen row gets a check on the
 * right — the row's background does not change, so selection never competes with hover. An account
 * that cannot publish says why in its own row instead of failing silently further on.
 */
export const CreateAccountDialog = ({
  accounts,
  onConfirm,
  onBack,
  onClose
}: {
  accounts: InstagramAccount[]
  onConfirm: (account: InstagramAccount) => void
  onBack: () => void
  onClose: () => void
}) => {
  const [selectedId, setSelectedId] = useState<string | null>(
    accounts.find((account) => usable(account))?.id ?? null
  )
  const selected = accounts.find((account) => account.id === selectedId) ?? null

  return (
    <Dialog open disablePointerDismissal onOpenChange={(open) => !open && onClose()}>
      <DialogContent className='w-[420px]! max-w-[calc(100vw-2rem)]! gap-0 p-0'>
        <div className='flex flex-col gap-1 px-5 pt-5 pb-3'>
          <DialogTitle className='font-heading text-2xl leading-8 font-semibold'>Accounts</DialogTitle>
          <DialogDescription className='text-muted-foreground text-sm'>
            Choose where this post will be published.
          </DialogDescription>
        </div>

        {accounts.length === 0 ? (
          <p className='text-muted-foreground border-border border-t px-5 py-8 text-center text-sm'>
            No accounts yet. Connect an Instagram account first.
          </p>
        ) : (
          <ul className='border-border max-h-[320px] overflow-y-auto border-t' role='listbox' aria-label='Accounts'>
            {accounts.map((account) => {
              const active = account.id === selectedId
              const disabled = !usable(account)

              return (
                <li key={account.id} className='border-border border-b last:border-b-0'>
                  <button
                    type='button'
                    role='option'
                    aria-selected={active}
                    disabled={disabled}
                    onClick={() => setSelectedId(account.id)}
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
                        {account.username ?? account.handle}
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
        )}

        <div className='border-border flex items-center justify-between border-t px-5 py-3'>
          <Button type='button' variant='ghost' size='sm' className='h-8 px-2 text-sm' onClick={onBack}>
            Prev
          </Button>

          <Button
            type='button'
            size='sm'
            className='h-8 px-3 text-sm font-semibold'
            disabled={!selected || !usable(selected)}
            onClick={() => selected && onConfirm(selected)}
          >
            Next
          </Button>
        </div>
      </DialogContent>
    </Dialog>
  )
}

export default CreateAccountDialog
