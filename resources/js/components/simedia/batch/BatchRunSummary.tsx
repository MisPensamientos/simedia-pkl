import { useLocale } from '@/components/LocaleProvider'
import { SparkleIcon, SpinnerGapIcon } from '@phosphor-icons/react'

import { AccountAvatar } from '@/components/simedia/accounts/AccountAvatar'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { cn } from '@/lib/utils'
import type { BatchAccount, BatchReference, BatchReferenceType } from '@/components/simedia/batch/types'

/** The sticky checklist that explains exactly what is still missing before a batch can run. */
export const BatchRunSummary = ({
  selectedAccounts,
  assignments,
  nationalReference,
  referenceType,
  format,
  slideCount,
  busy,
  onStart
}: {
  selectedAccounts: BatchAccount[]
  assignments: Record<number, BatchReference>
  nationalReference: BatchReference | null
  referenceType: BatchReferenceType
  format: 'Single Image' | 'Carousel'
  slideCount: number
  busy: boolean
  onStart: () => void
}) => {
  const { t } = useLocale()
  const isShared = referenceType === 'national' || referenceType === 'url'
  const referenceFor = (accountId: number): BatchReference | null =>
    isShared ? nationalReference : assignments[accountId] ?? null

  const missing = selectedAccounts.find((account) => referenceFor(account.id) === null) ?? null
  const ready = selectedAccounts.length > 0
    && (isShared ? nationalReference !== null : missing === null)
  const reason = selectedAccounts.length === 0
    ? t('Select at least one account')
    : referenceType === 'url'
      ? nationalReference === null ? t('Scrape a reference URL first.') : null
      : referenceType === 'national'
        ? nationalReference === null ? t('Choose a national reference') : null
        : missing === null ? null : t('Assign a reference to {handle}', { handle: missing.handle })
  const formatLabel = format === 'Carousel' ? `${t('Carousel')} · ${slideCount} ${t('Slides').toLowerCase()}` : t('Single Image')
  const reasonId = 'batch-run-reason'

  const cta = (
    <>
      <Button
        className='w-full'
        onClick={onStart}
        disabled={busy || !ready}
        title={!ready && reason ? reason : undefined}
        aria-describedby={!ready && reason ? reasonId : undefined}
      >
        {busy ? <SpinnerGapIcon aria-hidden='true' className='animate-spin' /> : <SparkleIcon aria-hidden='true' />}
        {t('Generate {count} drafts', { count: selectedAccounts.length || 0 })}
      </Button>
      <p className='text-muted-foreground mt-2 text-xs leading-5'>{t('AI creates drafts only. Review and publish from Content.')}</p>
    </>
  )

  return (
    <aside className='flex flex-col gap-3 lg:sticky lg:top-20'>
      <div className='border-border bg-card hidden rounded-xl border p-4 lg:block'>
        <div className='flex items-start justify-between gap-2'>
          <h2 className='text-sm font-medium'>{t('Run summary')}</h2>
          <Badge variant='outline'>{formatLabel}</Badge>
        </div>

        {selectedAccounts.length === 0 ? (
          <p className='text-muted-foreground mt-4 rounded-lg bg-muted px-3 py-2 text-xs'>{t('Select at least one account in step 1.')}</p>
        ) : (
          <ul className='mt-4 flex flex-col gap-2'>
            {selectedAccounts.map((account) => {
              const reference = referenceFor(account.id)

              return (
                <li key={account.id} className='flex min-w-0 items-center gap-2'>
                  <AccountAvatar src={account.profile_picture_url} className='size-7' />
                  <div className='flex min-w-0 flex-1 flex-col'>
                    <span className='truncate text-xs font-medium'>{account.handle}</span>
                    {reference === null ? (
                      <span className='text-muted-foreground text-[11px]'>{t('Needs reference')}</span>
                    ) : (
                      <span className='text-muted-foreground flex min-w-0 items-center gap-1 text-[11px]'>
                        {reference.image_url !== null ? <img src={reference.image_url} alt='' loading='lazy' className='size-4 shrink-0 rounded object-cover' /> : null}
                        <span className='truncate'>{reference.title}</span>
                      </span>
                    )}
                  </div>
                </li>
              )
            })}
          </ul>
        )}

        <p id={reasonId} className={cn('mt-4 rounded-lg px-3 py-2 text-xs leading-5', ready ? 'bg-brand/10 text-brand' : 'bg-muted text-muted-foreground')}>
          {ready ? t('Ready to generate {count} drafts', { count: selectedAccounts.length }) : reason}
        </p>

        <div className='mt-4'>{cta}</div>
      </div>

      <div className='bg-background/95 border-border fixed inset-x-3 bottom-[calc(4.5rem+env(safe-area-inset-bottom))] z-30 rounded-xl border p-3 shadow-lg backdrop-blur md:bottom-3 lg:hidden'>
        <p className='text-muted-foreground mb-2 text-xs'>{ready ? t('Ready to generate {count} drafts', { count: selectedAccounts.length }) : reason}</p>
        {cta}
      </div>
    </aside>
  )
}

export default BatchRunSummary
