import {
  CheckCircleIcon,
  ClockIcon,
  PlusIcon,
  SpinnerGapIcon,
  XCircleIcon
} from '@phosphor-icons/react'

import ContentPreview from '@/components/simedia/content/ContentPreview'
import { useLocale } from '@/components/LocaleProvider'
import { AccountAvatar } from '@/components/simedia/accounts/AccountAvatar'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Skeleton } from '@/components/ui/skeleton'
import { cn } from '@/lib/utils'
import type { BatchAccount, BatchRun } from '@/components/simedia/batch/types'

export const batchStatusLabel = (status: string): string => ({
  queued: 'Queued',
  running: 'Generating…',
  completed: 'Completed',
  partial: 'Partial',
  failed: 'Failed'
}[status] ?? status)

const itemTone = (status: string): string =>
  status === 'completed'
    ? 'text-brand'
    : status === 'failed'
      ? 'text-destructive'
      : 'text-muted-foreground'

const ItemIcon = ({ status }: { status: string }) => {
  if (status === 'completed') return <CheckCircleIcon aria-hidden='true' className='size-3.5' weight='bold' />
  if (status === 'failed') return <XCircleIcon aria-hidden='true' className='size-3.5' weight='bold' />
  if (status === 'running') return <SpinnerGapIcon aria-hidden='true' className='size-3.5 animate-spin' />
  return <ClockIcon aria-hidden='true' className='size-3.5' />
}

/** Live batch progress and the visual draft review grid. */
export const BatchProgressView = ({
  batch,
  accounts,
  rendering,
  onRetry,
  onReset
}: {
  batch: BatchRun
  accounts: BatchAccount[]
  rendering: boolean
  onRetry: () => void
  onReset: () => void
}) => {
  const { t, tText } = useLocale()
  const percentage = batch.total === 0 ? 0 : Math.round(((batch.completed + batch.failed) / batch.total) * 100)
  const status = rendering ? 'Rendering previews…' : batchStatusLabel(batch.status)

  return (
    <div className='flex flex-col gap-4'>
      <section className='border-border bg-card flex flex-col gap-4 rounded-xl border p-4 sm:p-5'>
        <div className='flex flex-wrap items-start justify-between gap-3'>
          <div className='flex min-w-0 flex-col gap-1'>
            <h2 className='truncate text-sm font-medium'>{batch.title}</h2>
            <p className='text-muted-foreground text-xs'>{t('{completed} completed · {failed} failed · {total} total', { completed: batch.completed, failed: batch.failed, total: batch.total })}</p>
          </div>
          <div className='flex flex-wrap items-center gap-2'>
            <Badge variant={batch.status === 'failed' ? 'destructive' : 'outline'}>{status}</Badge>
            {batch.failed > 0 ? <Button size='sm' variant='outline' onClick={onRetry}>{t('Retry failed')}</Button> : null}
            <Button size='sm' variant='outline' onClick={onReset}><PlusIcon aria-hidden='true' />{t('New batch')}</Button>
          </div>
        </div>

        <div className='flex flex-col gap-1.5'>
          <div className='text-muted-foreground flex items-center justify-between text-xs'>
            <span>{status}</span>
            <span className='font-mono tabular-nums'>{percentage}%</span>
          </div>
          <div className='bg-muted h-2 overflow-hidden rounded-full'>
            <div className='bg-primary h-full rounded-full transition-[width] duration-500' style={{ width: `${percentage}%` }} />
          </div>
        </div>
      </section>

      <div className='grid gap-4 sm:grid-cols-2 lg:grid-cols-3'>
        {(batch.items ?? []).map((item) => (
          <article key={item.id} className='border-border bg-card flex min-w-0 flex-col overflow-hidden rounded-xl border'>
            <div className='bg-muted relative aspect-[4/5] w-full overflow-hidden'>
              {item.content === null ? (
                <Skeleton className='size-full rounded-none' />
              ) : (
                <ContentPreview content={item.content} handle={item.account.handle} className='h-full! w-full!' />
              )}
            </div>
            <div className='flex flex-col gap-2 p-3'>
              <div className='flex min-w-0 items-center gap-2'>
                <AccountAvatar src={accounts.find((account) => account.id === item.account.id)?.profile_picture_url} className='size-7' />
                <div className='flex min-w-0 flex-1 flex-col'>
                  <span className='truncate text-sm font-medium'>{item.account.handle ?? 'account'}</span>
                  <span className={cn('inline-flex items-center gap-1 text-xs', itemTone(item.status))}>
                    <ItemIcon status={item.status} />
                    {item.status === 'completed' ? t('Draft ready') : tText(batchStatusLabel(item.status))}
                  </span>
                </div>
              </div>
              {item.error !== null ? <p className='text-destructive line-clamp-2 text-xs'>{item.error}</p> : null}
              {item.content !== null ? (
                <Button size='sm' variant='outline' className='self-start' onClick={() => { window.location.href = '/simedia/content' }}>
                  Review in Content
                </Button>
              ) : null}
            </div>
          </article>
        ))}
      </div>
    </div>
  )
}

export default BatchProgressView
