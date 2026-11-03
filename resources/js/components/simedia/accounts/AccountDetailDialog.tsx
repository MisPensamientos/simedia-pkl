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
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs'
import { platforms } from '@/configs/platforms'
import { formatDate, maskSecret } from '@/lib/accounts'
import { cn } from '@/lib/utils'
import { templateFor, type AccountRow } from '@/mock/accounts'

/**
 * Read-only facts for one account, opened from its table row.
 *
 * The width classes are copied from `ContentDetailDialog`: `sm:max-w-none` has to come along because
 * the primitive's own `sm:max-w-md` would otherwise win between 640 and 767 px.
 */
const dialogClassName =
  'max-md:top-0 max-md:left-0 max-md:h-dvh max-md:max-h-dvh max-md:w-full max-md:max-w-none max-md:translate-x-0 max-md:translate-y-0 max-md:items-start max-md:rounded-none gap-0 overflow-y-auto p-0 sm:max-w-none md:w-[56rem] md:max-w-[calc(100vw-2rem)]'

/**
 * Both tabs share this floor so switching between them does not resize the dialog: the template
 * preview is taller than the fact list, and without it the dialog jumped on every switch. The value
 * is the measured height of the preview: 352px frame + gap + the dots row.
 */
const tabPanelClassName = 'min-h-[26rem]'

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
  const PlatformIcon = platform?.icon
  const template = templateFor(account)

  return (
    <Dialog open onOpenChange={onOpenChange}>
      <DialogContent
        showCloseButton={false}
        className={dialogClassName}
        data-testid='dialog-account-detail'
      >
        <div className='flex min-w-0 flex-col gap-4 px-5 pt-5 pb-3'>
          <div className='flex items-center gap-3 pr-12'>
            {account.profilePictureUrl ? (
              <img
                src={account.profilePictureUrl}
                alt=''
                width={40}
                height={40}
                decoding='async'
                className='size-10 shrink-0 rounded-full object-cover'
              />
            ) : (
              <span
                aria-hidden='true'
                className='bg-muted text-muted-foreground flex size-10 shrink-0 items-center justify-center rounded-full text-sm font-bold'
              >
                {account.handle.slice(0, 1).toUpperCase()}
              </span>
            )}

            <div className='flex min-w-0 flex-col'>
              <DialogTitle className='truncate text-base leading-snug'>{account.handle}</DialogTitle>
              <DialogDescription className='sr-only'>Details for {account.handle}.</DialogDescription>
              {platform && (
                <p className='text-muted-foreground flex items-center gap-1.5 text-xs'>
                  {PlatformIcon && <PlatformIcon aria-hidden='true' className='size-3.5' />}
                  {platform.label}
                  {platform.readOnly && ' · Read only'}
                </p>
              )}
            </div>

            <p className='ml-auto flex shrink-0 items-center gap-1.5 text-xs'>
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

          <Tabs defaultValue='info' className='gap-4'>
            <TabsList variant='line' className='h-auto min-h-14 w-full p-1'>
              <TabsTrigger value='info' className='min-h-11'>Info</TabsTrigger>
              <TabsTrigger value='template' className='min-h-11'>Template</TabsTrigger>
            </TabsList>

            <TabsContent value='info' className={tabPanelClassName}>
              <dl className='grid grid-cols-[auto_minmax(0,1fr)] gap-x-3 gap-y-2 text-sm'>
                <dt className='text-muted-foreground'>Username</dt>
                <dd className='break-all'>{account.username}</dd>

                <dt className='text-muted-foreground'>Password</dt>
                <dd className='font-mono break-all'>{maskSecret(account.mockSecret)}</dd>

                <dt className='text-muted-foreground'>Location</dt>
                <dd>{account.location}</dd>

                <dt className='text-muted-foreground'>Platform</dt>
                <dd>{platform?.label ?? account.platform}</dd>

                <dt className='text-muted-foreground'>Template</dt>
                <dd>{template.name}</dd>

                <dt className='text-muted-foreground'>Status</dt>
                <dd>{account.connected ? 'Connected' : 'Disconnected'}</dd>

                <dt className='text-muted-foreground'>Connected at</dt>
                <dd>{formatDate(account.connectedAt)}</dd>

                <dt className='text-muted-foreground'>Last verified</dt>
                <dd>{formatDate(account.lastVerifiedAt)}</dd>
              </dl>

              {/* The status sits in this tab, so the action that changes it belongs beside the
                  facts rather than hidden behind a menu. */}
              {onToggleConnection ? (
                <div className='mt-4 border-t pt-4'>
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
                    <Button
                      type='button'
                      onClick={() => onToggleConnection(account.id)}
                      className='w-full'
                    >
                      Connect again
                    </Button>
                  )}
                </div>
              ) : null}
            </TabsContent>

            <TabsContent value='template' className={tabPanelClassName}>
              <div className='flex flex-col gap-4'>
                <div className='text-sm'>
                  <p className='font-medium'>{template.name}</p>
                  <p className='text-muted-foreground'>{template.description}</p>
                </div>
                <AccountTemplateCarousel template={template} handle={account.handle} />
              </div>
            </TabsContent>
          </Tabs>
        </div>

        <DialogClose
          render={<Button type='button' variant='ghost' size='icon-sm' className='absolute top-4 right-4' />}
        >
          <XIcon aria-hidden='true' />
          <span className='sr-only'>Close</span>
        </DialogClose>
      </DialogContent>
    </Dialog>
  )
}

export default AccountDetailDialog
