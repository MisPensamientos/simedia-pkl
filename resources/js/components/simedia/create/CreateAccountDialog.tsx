import { CheckIcon, TrayIcon } from '@phosphor-icons/react'

import { AccountAvatar } from '@/components/simedia/accounts/AccountAvatar'
import { useLocale } from '@/components/LocaleProvider'
import { Button } from '@/components/ui/button'
import { ScrollArea } from '@/components/ui/scroll-area'
import { cn } from '@/lib/utils'
import type { InstagramAccount } from '@/types/narvia-types'

const usable = (account: InstagramAccount) => account.connected && account.status === 'connected'

/**
 * Account step of the setup.
 *
 * Supports choosing one or many connected accounts so the operator can create a single post or a
 * multi-account batch in the same flow, or choosing Content Bank to generate account-free drafts.
 */
export const CreateAccountDialog = ({
  accounts,
  selectedIds,
  contentBank = false,
  onToggle,
  onToggleContentBank,
  onSelectAll,
  onClear,
  onGoToAccounts
}: {
  accounts: InstagramAccount[]
  selectedIds: string[]
  contentBank?: boolean
  onToggle: (account: InstagramAccount) => void
  onToggleContentBank?: () => void
  onSelectAll: (accounts: InstagramAccount[]) => void
  onClear: () => void
  onGoToAccounts?: () => void
}) => {
  const { t } = useLocale()
  const usableAccounts = accounts.filter(usable)
  const selectedSet = new Set(selectedIds)
  const allSelected = usableAccounts.length > 0 && usableAccounts.every((account) => selectedSet.has(account.id))

  const contentBankOption = onToggleContentBank ? (
    <div className='border-border shrink-0 border-b'>
      <button
        type='button'
        role='option'
        aria-selected={contentBank}
        onClick={onToggleContentBank}
        className={cn(
          'focus-visible:ring-ring flex w-full items-center gap-3 px-5 py-3 text-left transition-colors focus-visible:ring-2 focus-visible:outline-none focus-visible:ring-inset',
          contentBank ? 'bg-primary/8 hover:bg-primary/10' : 'hover:bg-muted/60'
        )}
      >
        <span
          aria-hidden='true'
          className={cn(
            'flex size-4 shrink-0 items-center justify-center rounded-sm border transition-colors',
            contentBank
              ? 'border-primary bg-primary text-primary-foreground'
              : 'border-border bg-background'
          )}
        >
          {contentBank ? <CheckIcon className='size-3' weight='bold' /> : null}
        </span>

        <span
          aria-hidden='true'
          className='bg-muted text-foreground flex size-8 shrink-0 items-center justify-center rounded-full'
        >
          <TrayIcon className='size-4' />
        </span>

        <span className='flex min-w-0 flex-1 flex-col'>
          <span className='text-foreground truncate text-sm font-medium'>{t('Content Bank (No account)')}</span>
          <span className='text-muted-foreground truncate text-xs'>
            {t('Save generated drafts without an account and assign one later.')}
          </span>
        </span>
      </button>
    </div>
  ) : null

  if (accounts.length === 0) {
    return (
      <div className='flex min-h-0 flex-1 flex-col'>
        {contentBankOption}
        <div className='my-auto flex flex-col items-center justify-center gap-3 px-5 py-8 text-center'>
          <p className='text-muted-foreground text-sm'>
            {t('No accounts yet. Connect an Instagram account first.')}
          </p>
          {onGoToAccounts !== undefined ? (
            <Button type='button' variant='outline' size='sm' className='h-11 lg:h-9' onClick={onGoToAccounts}>
              {t('Go to Accounts')}
            </Button>
          ) : null}
        </div>
      </div>
    )
  }

  return (
    <div className='flex min-h-0 flex-1 flex-col'>
      {contentBankOption}

      {usableAccounts.length > 1 ? (
        <div className='border-border flex shrink-0 items-center justify-between gap-2 border-b px-5 py-2'>
          <span className='text-muted-foreground text-xs tabular-nums'>
            {contentBank
              ? t('Content Bank selected')
              : t('{selected} of {total} selected', { selected: selectedIds.length, total: usableAccounts.length })}
          </span>

          <div className='flex items-center gap-1'>
            {!allSelected ? (
              <Button
                type='button'
                variant='ghost'
                size='sm'
                className='h-7 px-2 text-xs'
                onClick={() => onSelectAll(usableAccounts)}
              >
                {t('Select all')}
              </Button>
            ) : null}
            {selectedIds.length > 0 || contentBank ? (
              <Button
                type='button'
                variant='ghost'
                size='sm'
                className='text-muted-foreground h-7 px-2 text-xs'
                onClick={onClear}
              >
                {t('Clear')}
              </Button>
            ) : null}
          </div>
        </div>
      ) : null}

      <ScrollArea className='my-auto max-h-full min-h-0 w-full flex-1 overflow-hidden'>
        <ul role='listbox' aria-multiselectable='true' aria-label={t('Accounts')} className='pr-3'>
          {accounts.map((account) => {
            const active = selectedSet.has(account.id)
            const disabled = !usable(account)
            const location = account.location?.trim()

            return (
              <li key={account.id} className='border-border border-b last:border-b-0'>
                <button
                  type='button'
                  role='option'
                  aria-selected={active}
                  disabled={disabled}
                  onClick={() => onToggle(account)}
                  className={cn(
                    'focus-visible:ring-ring flex w-full items-center gap-3 px-5 py-2.5 text-left transition-colors focus-visible:ring-2 focus-visible:outline-none focus-visible:ring-inset',
                    disabled ? 'cursor-not-allowed opacity-55' : 'hover:bg-muted/60'
                  )}
                >
                  <span
                    aria-hidden='true'
                    className={cn(
                      'flex size-4 shrink-0 items-center justify-center rounded-sm border transition-colors',
                      active
                        ? 'border-primary bg-primary text-primary-foreground'
                        : 'border-border bg-background'
                    )}
                  >
                    {active ? <CheckIcon className='size-3' weight='bold' /> : null}
                  </span>

                  <AccountAvatar src={account.profile_picture_url} className='size-8' />

                  <span className='flex min-w-0 flex-1 flex-col'>
                    <span className='text-foreground truncate text-sm font-medium'>{account.handle}</span>
                    <span className='text-muted-foreground truncate text-xs'>
                      {location ? location : t('No location set')}
                      {' · '}
                      {disabled ? t('Needs reconnect') : t('Connected')}
                    </span>
                  </span>
                </button>
              </li>
            )
          })}
        </ul>
      </ScrollArea>
    </div>
  )
}

export default CreateAccountDialog
