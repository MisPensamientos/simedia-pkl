import type { CSSProperties } from 'react'

import { XIcon } from '@phosphor-icons/react'

import AccountTemplateCarousel from '@/components/simedia/accounts/AccountTemplateCarousel'
import { Button } from '@/components/ui/button'
import {
  Dialog,
  DialogClose,
  DialogContent,
  DialogDescription,
  DialogTitle
} from '@/components/ui/dialog'
import { platforms } from '@/configs/platforms'
import { formatDate, maskSecret } from '@/lib/accounts'
import { cn } from '@/lib/utils'
import { templateFor, type AccountRow } from '@/mock/accounts'

/**
 * Read-only facts for one account, opened from its table row.
 *
 * One picture beside one column of facts, the same shape as `ContentDetailDialog`: the template is
 * what the account will publish with, so it belongs next to the facts rather than behind a second
 * click. Splitting them across two panes put the preview and the facts in each other's way, and only
 * one of them could be read at a time.
 *
 * The width classes are copied from `ContentDetailDialog`: `sm:max-w-none` has to come along because
 * the primitive's own `sm:max-w-md` would otherwise win between 640 and 767 px.
 */
const dialogClassName =
  'max-md:top-0 max-md:left-0 max-md:h-dvh max-md:max-h-dvh max-md:w-full max-md:max-w-none max-md:translate-x-0 max-md:translate-y-0 max-md:items-start max-md:rounded-none gap-0 overflow-y-auto p-0 sm:max-w-none md:w-[var(--account-detail-width)] md:max-w-[calc(100vw-2rem)] md:overflow-hidden'

export const AccountDetailDialog = ({
  account,
  onOpenChange,
  onToggleConnection
}: {
  account: AccountRow | null
  onOpenChange: (open: boolean) => void
  /** Flips the account's connection state; the page owns the value and every read of it. */
  onToggleConnection?: (id: number) => void
}) => {
  if (!account) {
    return null
  }

  const platform = platforms.find((entry) => entry.value === account.platform)
  const template = templateFor(account)
  const square = template.aspect === '1/1'

  // Same arithmetic as the content dialog: the preview gets the height it can have, and the panel
  // keeps its 24rem beside it.
  const mediaHeight = square
    ? 'min(720px, calc(100dvh - 3rem), calc(100vw - 2rem - 24rem))'
    : 'min(720px, calc(100dvh - 3rem), calc((100vw - 2rem - 24rem) * 1.25))'

  const mediaWidth = square
    ? 'calc(var(--account-detail-height) + 24rem)'
    : 'calc(var(--account-detail-height) * 0.8 + 24rem)'

  const dialogStyle = {
    '--account-detail-height': mediaHeight,
    '--account-detail-width': mediaWidth
  } as CSSProperties

  return (
    <Dialog open onOpenChange={onOpenChange}>
      <DialogContent
        showCloseButton={false}
        style={dialogStyle}
        className={dialogClassName}
        data-testid='dialog-account-detail'
      >
        <DialogClose
          render={
            <Button
              type='button'
              size='icon-sm'
              variant='secondary'
              className='bg-background/90 hover:bg-background absolute top-3 right-3 z-30 shadow-sm backdrop-blur'
            />
          }
        >
          <XIcon aria-hidden='true' />
          <span className='sr-only'>Close</span>
        </DialogClose>

        <div className='grid min-h-0 max-md:h-auto max-md:self-start md:h-[var(--account-detail-height)] md:grid-cols-[minmax(0,1fr)_24rem] md:overflow-hidden'>
          <AccountTemplateCarousel template={template} handle={account.handle} />

          <div className='bg-popover flex min-h-0 w-full flex-col md:w-[24rem]'>
            <div className='flex items-center gap-3 border-b px-4 py-3 pr-14'>
              {account.profilePictureUrl ? (
                <img
                  src={account.profilePictureUrl}
                  alt=''
                  width={32}
                  height={32}
                  decoding='async'
                  className='size-8 shrink-0 rounded-full object-cover'
                />
              ) : (
                <span
                  aria-hidden='true'
                  className='bg-muted text-muted-foreground flex size-8 shrink-0 items-center justify-center rounded-full text-xs font-bold'
                >
                  {account.handle.slice(0, 1).toUpperCase()}
                </span>
              )}

              <div className='flex min-w-0 flex-1 flex-col'>
                <DialogTitle className='truncate text-sm font-semibold'>{account.handle}</DialogTitle>
                <DialogDescription className='sr-only'>
                  Details for {account.handle}.
                </DialogDescription>
                <p className='text-muted-foreground truncate text-xs'>{account.location}</p>
              </div>

              <p className='flex shrink-0 items-center gap-1.5 text-xs'>
                <span
                  aria-hidden='true'
                  className={cn(
                    'size-1.5 rounded-full',
                    account.connected ? 'bg-brand' : 'bg-destructive'
                  )}
                />
                {account.connected ? 'Connected' : 'Disconnected'}
              </p>
            </div>

            <div className='flex flex-col gap-4 px-4 py-4 md:min-h-0 md:flex-1 md:overflow-y-auto'>
              <div className='text-sm'>
                <p className='font-medium'>{template.name}</p>
                <p className='text-muted-foreground text-xs leading-relaxed'>
                  {template.description}
                </p>
              </div>

              <dl className='grid grid-cols-[auto_minmax(0,1fr)] gap-x-3 gap-y-1.5 text-xs'>
                <dt className='text-muted-foreground'>Username</dt>
                <dd className='break-all'>{account.username}</dd>

                <dt className='text-muted-foreground'>Password</dt>
                <dd className='font-mono break-all'>{maskSecret(account.mockSecret)}</dd>

                <dt className='text-muted-foreground'>Platform</dt>
                <dd>{platform?.label ?? account.platform}</dd>

                <dt className='text-muted-foreground'>Connected at</dt>
                <dd>{formatDate(account.connectedAt)}</dd>

                <dt className='text-muted-foreground'>Last verified</dt>
                <dd>{formatDate(account.lastVerifiedAt)}</dd>
              </dl>
            </div>

            {/* The status is in the header, so the action that changes it sits in the footer of the
                same panel — never behind a menu. */}
            {onToggleConnection ? (
              <div className='border-t px-4 py-3'>
                {account.connected ? (
                  <Button
                    type='button'
                    variant='outline'
                    onClick={() => onToggleConnection(account.id)}
                    className='text-destructive hover:text-destructive w-full'
                  >
                    Disconnect
                  </Button>
                ) : (
                  <Button type='button' onClick={() => onToggleConnection(account.id)} className='w-full'>
                    Connect again
                  </Button>
                )}
              </div>
            ) : null}
          </div>
        </div>
      </DialogContent>
    </Dialog>
  )
}

export default AccountDetailDialog
