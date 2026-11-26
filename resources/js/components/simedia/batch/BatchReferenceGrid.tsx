import { useMemo, useState } from 'react'

import {
  ArrowSquareOutIcon,
  CheckCircleIcon,
  CheckIcon,
  GlobeHemisphereWestIcon,
  InstagramLogoIcon,
  LinkSimpleIcon,
  MagnifyingGlassIcon,
  NewspaperClippingIcon,
  PlayIcon,
  SpinnerGapIcon,
  WarningCircleIcon
} from '@phosphor-icons/react'

import { useLocale } from '@/components/LocaleProvider'
import { AccountAvatar } from '@/components/simedia/accounts/AccountAvatar'
import { CardIconBadge } from '@/components/simedia/CardIconBadge'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { ScrollArea } from '@/components/ui/scroll-area'
import { Skeleton } from '@/components/ui/skeleton'
import { relativeTime } from '@/lib/relative-time'
import { cn } from '@/lib/utils'
import type { BatchAccount, BatchReference, BatchReferenceType } from '@/components/simedia/batch/types'

const SOURCES: { value: BatchReferenceType; label: string; icon: typeof GlobeHemisphereWestIcon }[] = [
  { value: 'national', label: 'National', icon: GlobeHemisphereWestIcon },
  { value: 'local', label: 'Local', icon: NewspaperClippingIcon },
  { value: 'instagram', label: 'Instagram', icon: InstagramLogoIcon },
  { value: 'url', label: 'Link / URL', icon: LinkSimpleIcon }
]

/** Visual reference picker with source filter, search, URL scrape, and per-account assignment pills. */
export const BatchReferenceGrid = ({
  accounts,
  selectedIds,
  activeAccountId,
  referenceType,
  items,
  activeId,
  assignments,
  refreshing,
  urlInput = '',
  scrapingUrl = false,
  urlError = null,
  onUrlInputChange,
  onScrapeUrl,
  onTypeChange,
  onActiveAccount,
  onSelect
}: {
  accounts: BatchAccount[]
  selectedIds: number[]
  activeAccountId: number | null
  referenceType: BatchReferenceType
  items: BatchReference[]
  activeId: number | string | null
  assignments: Record<number, BatchReference>
  refreshing: boolean
  urlInput?: string
  scrapingUrl?: boolean
  urlError?: string | null
  onUrlInputChange?: (value: string) => void
  onScrapeUrl?: () => void
  onTypeChange: (type: BatchReferenceType) => void
  onActiveAccount: (id: number) => void
  onSelect: (item: BatchReference) => void
}) => {
  const { t, tText } = useLocale()
  const [query, setQuery] = useState('')
  const selected = accounts.filter((account) => selectedIds.includes(account.id))
  const isSharedSource = referenceType === 'national' || referenceType === 'url'
  const filtered = useMemo(() => {
    const needle = query.trim().toLowerCase()

    return needle === ''
      ? items
      : items.filter((item) => `${item.title} ${item.source}`.toLowerCase().includes(needle))
  }, [items, query])

  return (
    <div className='flex flex-col gap-3'>
      <div className='flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between'>
        <div role='group' aria-label={t('Reference source')} className='flex flex-wrap gap-1.5'>
          {SOURCES.map(({ value, label, icon: Icon }) => (
            <button
              key={value}
              type='button'
              aria-pressed={referenceType === value}
              onClick={() => onTypeChange(value)}
              className={cn(
                'inline-flex h-8 items-center gap-1.5 rounded-full px-3 text-xs font-medium transition-colors',
                referenceType === value
                  ? 'bg-primary text-primary-foreground'
                  : 'bg-muted text-muted-foreground hover:text-foreground'
              )}
            >
              <Icon aria-hidden='true' className='size-3.5' />
              {tText(label)}
            </button>
          ))}
        </div>
        {referenceType !== 'url' ? (
          <div className='relative min-w-0 sm:w-56'>
            <MagnifyingGlassIcon aria-hidden='true' className='text-muted-foreground pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2' />
            <Input value={query} onChange={(event) => setQuery(event.target.value)} placeholder={t('Search references…')} className='h-8 pl-8 text-xs' aria-label={t('Search references')} />
          </div>
        ) : null}
      </div>

      {referenceType === 'url' ? (
        <div className='flex flex-col gap-2'>
          <div className='flex flex-col gap-2 sm:flex-row'>
            <div className='relative min-w-0 grow'>
              <LinkSimpleIcon aria-hidden='true' className='text-muted-foreground pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2' />
              <Input
                type='url'
                value={urlInput}
                onChange={(event) => onUrlInputChange?.(event.target.value)}
                onKeyDown={(event) => {
                  if (event.key === 'Enter' && !scrapingUrl) {
                    event.preventDefault()
                    onScrapeUrl?.()
                  }
                }}
                placeholder={t('Paste an article or social post URL to generate for all selected accounts')}
                className='h-10 pl-9 text-sm'
                disabled={scrapingUrl}
                aria-label={t('Reference URL')}
                aria-invalid={urlError !== null}
              />
            </div>
            <Button type='button' className='h-10 shrink-0' disabled={scrapingUrl} onClick={() => onScrapeUrl?.()}>
              {scrapingUrl ? <SpinnerGapIcon aria-hidden='true' className='animate-spin' /> : null}
              {scrapingUrl ? t('Scraping…') : t('Scrape URL')}
            </Button>
          </div>
          {urlError !== null ? <p role='alert' className='text-destructive text-xs'>{urlError}</p> : null}
        </div>
      ) : null}

      {!isSharedSource ? (
        selected.length === 0 ? (
          <p className='text-muted-foreground rounded-lg bg-muted px-3 py-2 text-xs'>{t('Select at least one account in step 1 to assign references.')}</p>
        ) : (
          <div className='flex flex-col gap-2'>
            <div className='flex items-center justify-between gap-2 text-xs'>
              <span className='text-muted-foreground'>Assign to account</span>
              <span className='text-muted-foreground tabular-nums'>
                {selected.filter((account) => assignments[account.id] !== undefined).length} / {selected.length} assigned
              </span>
            </div>
            <div className='flex gap-2 overflow-x-auto pb-1'>
              {selected.map((account) => {
                const active = account.id === activeAccountId
                const assigned = assignments[account.id] !== undefined

                return (
                  <button
                    key={account.id}
                    type='button'
                    aria-pressed={active}
                    onClick={() => onActiveAccount(account.id)}
                    className={cn(
                      'flex shrink-0 items-center gap-1.5 rounded-full border px-2 py-1 text-xs transition-colors',
                      active ? 'border-primary bg-primary/10 text-foreground' : 'border-border text-muted-foreground hover:text-foreground'
                    )}
                  >
                    <AccountAvatar src={account.profile_picture_url} className='size-5' />
                    <span className='max-w-32 truncate'>{account.handle}</span>
                    {assigned ? <CheckIcon aria-hidden='true' className='text-primary size-3' weight='bold' /> : null}
                  </button>
                )
              })}
            </div>
          </div>
        )
      ) : null}

      {refreshing ? (
        <div className='grid gap-3 sm:grid-cols-2 xl:grid-cols-3' aria-label={t('Refreshing references')}>
          {Array.from({ length: 6 }, (_, index) => <Skeleton key={index} className='h-44 rounded-xl' />)}
        </div>
      ) : items.length === 0 ? (
        <div className='border-border text-muted-foreground flex min-h-44 flex-col items-center justify-center gap-2 rounded-xl border border-dashed px-4 text-center text-sm'>
          {referenceType === 'url'
            ? t('Paste a link above and press Scrape URL to use it for all selected accounts.')
            : !isSharedSource && selected.length === 0
              ? t('Select accounts first, then choose their province references.')
              : t('No references for this source yet. Refresh to fetch the latest stories.')}
        </div>
      ) : filtered.length === 0 ? (
        <div className='border-border text-muted-foreground flex min-h-44 items-center justify-center rounded-xl border border-dashed px-4 text-sm'>
          No references match “{query}”.
        </div>
      ) : (
        <ScrollArea className='h-96'>
          <div className='grid gap-3 pr-2 sm:grid-cols-2 xl:grid-cols-3'>
            {filtered.map((item) => {
              const active = activeId === item.id
              const isVideo = item.type === 'Reels' || item.type === 'Video'

              return (
                <div key={item.id} className='relative min-w-0'>
                  <button
                    type='button'
                    aria-pressed={active}
                    onClick={() => onSelect(item)}
                    className={cn(
                      'group border-border bg-card hover:border-foreground/30 flex h-full w-full flex-col overflow-hidden rounded-xl border text-left transition-colors',
                      active && 'border-primary ring-primary ring-1 ring-inset'
                    )}
                  >
                    <span className='bg-muted relative block aspect-[16/10] w-full overflow-hidden'>
                      {item.image_url === null ? (
                        <span className='text-muted-foreground flex size-full items-center justify-center'>
                          {item.scope === 'instagram' ? <InstagramLogoIcon aria-hidden='true' className='size-6' /> : <NewspaperClippingIcon aria-hidden='true' className='size-6' />}
                        </span>
                      ) : (
                        <img
                          src={item.image_url}
                          alt=''
                          decoding='async'
                          loading='lazy'
                          referrerPolicy='no-referrer'
                          className='size-full object-cover transition-transform duration-300 group-hover:scale-[1.02]'
                        />
                      )}
                      {active ? (
                        <span className='bg-primary text-primary-foreground absolute top-2 right-2 flex size-7 items-center justify-center rounded-full shadow-sm'>
                          <CheckIcon aria-hidden='true' className='size-4' weight='bold' />
                        </span>
                      ) : null}
                      {isVideo ? (
                        <CardIconBadge label='Video' className='absolute right-2 bottom-2'>
                          <PlayIcon aria-hidden='true' className='size-4' weight='fill' />
                        </CardIconBadge>
                      ) : null}
                    </span>
                    <span className='flex grow flex-col gap-1 p-2.5'>
                      {item.scope === 'instagram' && typeof item.usable === 'boolean' ? (
                        <span className='flex items-center gap-1.5 text-[11px] font-medium'>
                          <span
                            className={cn(
                              'flex size-3.5 items-center justify-center rounded-full',
                              item.usable ? 'bg-brand text-brand-foreground' : 'bg-destructive text-destructive-foreground'
                            )}
                          >
                            {item.usable ? (
                              <CheckCircleIcon aria-hidden='true' className='size-2.5' weight='fill' />
                            ) : (
                              <WarningCircleIcon aria-hidden='true' className='size-2.5' weight='fill' />
                            )}
                          </span>
                          <span className={item.usable ? 'text-brand' : 'text-destructive'}>
                            {item.usable ? tText('Recommended') : tText('Not recommended')}
                          </span>
                        </span>
                      ) : null}
                      <span className='line-clamp-2 text-xs leading-5 font-medium'>{item.title}</span>
                      <span className='text-muted-foreground mt-auto truncate text-[11px]'>
                        {[item.source, item.published_at ? relativeTime(item.published_at) : ''].filter(Boolean).join(' · ')}
                      </span>
                    </span>
                  </button>

                  <Button
                    type='button'
                    size='icon-sm'
                    variant='secondary'
                    className='bg-background/90 text-foreground absolute top-2 left-2 size-7 rounded-full shadow-sm backdrop-blur-xs'
                    nativeButton={false}
                    render={<a href={item.url} target='_blank' rel='noopener noreferrer' aria-label={t('Open reference in a new tab')} />}
                  >
                    <ArrowSquareOutIcon aria-hidden='true' className='size-4' />
                  </Button>
                </div>
              )
            })}
          </div>
        </ScrollArea>
      )}
    </div>
  )
}

export default BatchReferenceGrid
