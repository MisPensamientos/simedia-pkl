import { useEffect, useState } from 'react'

import { ChartBarIcon, FlipHorizontalIcon, SpinnerGapIcon, TrashIcon, XIcon } from '@phosphor-icons/react'

import CardFlip from '@/components/kokonutui/card-flip'
import { useLocale } from '@/components/LocaleProvider'
import { AccountAvatar } from '@/components/simedia/accounts/AccountAvatar'
import AccountTemplateCarousel from '@/components/simedia/accounts/AccountTemplateCarousel'
import { Button } from '@/components/ui/button'
import { ScrollArea } from '@/components/ui/scroll-area'
import {
  Dialog,
  DialogClose,
  DialogContent,
  DialogDescription,
  DialogTitle
} from '@/components/ui/dialog'
import { platforms } from '@/configs/platforms'
import { TEMPLATES } from '@/configs/templates'
import { formatDate, maskSecret, templateFor } from '@/lib/accounts'
import { detailCardSize } from '@/lib/detail-card'
import type { AccountRow } from '@/lib/accounts'
import type { NarviaTemplate } from '@/types/narvia-types'
import { cn } from '@/lib/utils'

/**
 * The account detail is the same flip card as the content detail.
 *
 * The template is what the account publishes with, so it is the front — the face the operator
 * checks before turning the card. The facts sit on the back: identity, template, connection dates
 * and the action that changes the connection. The dialog panel is transparent because a turn
 * narrows the card by projection; any panel background would show as a frame behind it.
 */
export const AccountDetailDialog = ({
  account,
  templates = [],
  verifying = false,
  deleting = false,
  onOpenChange,
  onToggleConnection,
  onVerifyConnection,
  onDeleteAccount,
  onChangeTemplate,
  onViewAnalytics
}: {
  account: AccountRow | null
  templates?: NarviaTemplate[]
  verifying?: boolean
  deleting?: boolean
  onOpenChange: (open: boolean) => void
  /** Flips the account's connection state; the page owns the value and every read of it. */
  onToggleConnection?: (id: number) => void
  onVerifyConnection?: (id: number) => void
  onDeleteAccount?: (id: number) => void
  onChangeTemplate?: (account: AccountRow) => void
  onViewAnalytics?: (account: AccountRow) => void
}) => {
  const { t } = useLocale()
  const [flipped, setFlipped] = useState(false)
  const [confirmDelete, setConfirmDelete] = useState(false)

  // Inertia keeps this component mounted across rows: a new account always starts face up.
  useEffect(() => {
    setFlipped(false)
    setConfirmDelete(false)
  }, [account?.id])

  if (!account) {
    return null
  }

  const platform = platforms.find((entry) => entry.value === account.platform)
  const hasAssignedTemplate = templates.length === 0 || templates.some((entry) => entry.id === account.templateId)
  const template = templateFor(account, templates.length > 0 ? templates : TEMPLATES)
  const size = detailCardSize('4/5')

  const front = (
    <div className='relative flex h-full w-full flex-col'>
      <div className='bg-muted relative min-h-0 w-full flex-1 overflow-hidden'>
        <AccountTemplateCarousel template={template} handle={account.handle} />
      </div>

      {/* The face says it can be turned; the hint is inside the card's click area. */}
      <div className='text-muted-foreground flex items-center justify-between gap-2 px-4 py-2.5'>
        <div className='flex min-w-0 items-center gap-2'>
          <AccountAvatar src={account.profilePictureUrl} className='size-6' />

          <p className='truncate text-xs font-medium'>{account.handle}</p>
        </div>

        <span className='flex items-center gap-1.5 text-xs'>
          Flip for details
          <FlipHorizontalIcon aria-hidden='true' className='size-3.5' />
        </span>
      </div>
    </div>
  )

  const back = (
    <div className='flex h-full w-full flex-col'>
      {/* `pr-14` keeps the header text clear of the dialog's close button, which floats over this corner. */}
      <div className='flex shrink-0 items-center gap-3 border-b py-3 pr-14 pl-4'>
        <AccountAvatar src={account.profilePictureUrl} className='size-8' />

        <div className='flex min-w-0 flex-1 flex-col'>
          <p className='truncate text-sm font-semibold'>{account.handle}</p>
          <p className='text-muted-foreground truncate text-xs'>{account.location}</p>
        </div>

        <p className='flex shrink-0 items-center gap-1.5 text-xs'>
          <span
            aria-hidden='true'
            className={cn('size-1.5 rounded-full', account.connected ? 'bg-brand' : 'bg-destructive')}
          />
          {account.connected ? t('Connected') : t('Disconnected')}
        </p>
      </div>

      {/* The facts scroll on their own, so a long template description never grows the card. */}
      <ScrollArea className='min-h-0 flex-1 overflow-hidden'>
        <div className='flex flex-col gap-4 px-5 py-5'>
        <div className='text-sm'>
          <p className='font-medium break-words'>{hasAssignedTemplate ? template.name : t('No template assigned')}</p>
          <p className={cn('text-xs leading-relaxed break-words', hasAssignedTemplate ? 'text-muted-foreground' : 'text-destructive')}>
            {hasAssignedTemplate ? template.description : t('The previously assigned template was removed. Choose a new template.')}
          </p>
          {onChangeTemplate ? (
            <Button
              type='button'
              size='sm'
              variant='outline'
              onClick={() => onChangeTemplate(account)}
              className='mt-2 w-full'
            >
              Change template
            </Button>
          ) : null}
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
      </ScrollArea>

      {/* The status sits in the header, so the action that changes it sits at the foot of the card. */}
      {onViewAnalytics || onToggleConnection || onVerifyConnection || onDeleteAccount ? (
        <div className='bg-muted/60 flex shrink-0 flex-col gap-2 border-t px-5 py-4'>
          {onViewAnalytics ? (
            <Button
              type='button'
              variant='default'
              onClick={() => onViewAnalytics(account)}
              className='w-full gap-1.5'
            >
              <ChartBarIcon aria-hidden='true' className='size-4' />
              {t('View account analytics')}
            </Button>
          ) : null}
          {account.connected && onVerifyConnection ? (
            <Button
              type='button'
              variant='secondary'
              disabled={verifying}
              onClick={() => onVerifyConnection(account.id)}
              className='w-full'
            >
              {verifying ? <SpinnerGapIcon aria-hidden='true' className='animate-spin' /> : null}
              {verifying ? t('Verifying…') : t('Verify connection')}
            </Button>
          ) : null}
          {onToggleConnection ? (
            account.connected ? (
              <Button
                type='button'
                variant='outline'
                disabled={verifying}
                onClick={() => onToggleConnection(account.id)}
                className='text-destructive hover:text-destructive w-full'
              >
                Disconnect
              </Button>
            ) : (
              <Button type='button' disabled={deleting} onClick={() => onToggleConnection(account.id)} className='w-full'>
                Connect again
              </Button>
            )
          ) : null}
          {!account.connected && onDeleteAccount ? (
            <Button
              type='button'
              variant='outline'
              disabled={deleting}
              onClick={() => setConfirmDelete(true)}
              className='text-destructive hover:text-destructive w-full'
            >
              {deleting ? <SpinnerGapIcon aria-hidden='true' className='animate-spin' /> : <TrashIcon aria-hidden='true' />}
              {deleting ? t('Deleting…') : t('Delete account')}
            </Button>
          ) : null}
        </div>
      ) : null}
    </div>
  )

  return (
    <Dialog open onOpenChange={onOpenChange}>
      <DialogContent
        showCloseButton={false}
        data-testid='dialog-account-detail'
        // The panel keeps position, focus and Escape, but paints nothing: the card is the surface.
        className='gap-0 bg-transparent p-0 ring-0 sm:max-w-none'
        style={{ width: size.width, maxWidth: 'calc(100vw - 2rem)' }}
      >
        <DialogTitle className='sr-only'>{t('Account details')}</DialogTitle>
        <DialogDescription className='sr-only'>Details for {account.handle}.</DialogDescription>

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
          <span className='sr-only'>{t('Close')}</span>
        </DialogClose>

        <CardFlip
          front={front}
          back={back}
          axis='y'
          flipped={flipped}
          onFlippedChange={setFlipped}
          label={`${account.handle}, account details`}
          className='aspect-auto! w-full rounded-xl'
          style={{ height: size.height }}
        />
      </DialogContent>

      <Dialog open={confirmDelete} onOpenChange={(next) => !deleting && setConfirmDelete(next)}>
        <DialogContent className='sm:max-w-sm'>
          <DialogTitle>{t('Delete {handle}?', { handle: `@${account.handle}` })}</DialogTitle>
          <DialogDescription>
            {t('This removes the account from simedia and deletes its saved session on Composio. Published post history stays intact.')}
          </DialogDescription>
          <div className='flex justify-end gap-2'>
            <Button type='button' variant='outline' disabled={deleting} onClick={() => setConfirmDelete(false)}>
              {t('Cancel')}
            </Button>
            <Button
              type='button'
              variant='destructive'
              disabled={deleting}
              onClick={() => {
                setConfirmDelete(false)
                onDeleteAccount?.(account.id)
              }}
            >
              {deleting ? <SpinnerGapIcon aria-hidden='true' className='animate-spin' /> : null}
              {deleting ? t('Deleting…') : t('Delete account')}
            </Button>
          </div>
        </DialogContent>
      </Dialog>
    </Dialog>
  )
}

export default AccountDetailDialog
