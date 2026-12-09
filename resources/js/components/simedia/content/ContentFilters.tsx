import { useLocale } from '@/components/LocaleProvider'
import { CheckIcon, FunnelIcon } from '@phosphor-icons/react'

import { Button } from '@/components/ui/button'
import { ScrollArea } from '@/components/ui/scroll-area'
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover'
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs'
import { platforms, type Platform } from '@/configs/platforms'
import { cn } from '@/lib/utils'

/** `all` means "do not narrow on this axis"; every other value is a real id or label. */
export const UNASSIGNED_ACCOUNT_FILTER = '__unassigned__'

export type ContentFiltersState = {
  accountId: string
  platform: string
  days: string
}

export const DEFAULT_FILTERS: ContentFiltersState = { accountId: 'all', platform: 'all', days: 'all' }

export const TIME_RANGES: { value: string; label: string; days: number | null }[] = [
  { value: 'all', label: 'All time', days: null },
  { value: '7', label: 'Last 7 days', days: 7 },
  { value: '30', label: 'Last 30 days', days: 30 },
  { value: '90', label: 'Last 90 days', days: 90 }
]

/** The least both sample account lists share; `platform` is optional so a list without one works. */
export type FilterAccount = { id: string | number; handle: string; platform?: Platform['value'] }

/**
 * One control over the lists: which account, which platform, how far back.
 *
 * One button, not three selects. Three controls in a row cost the width of the list above them and
 * stacked into three rows on a phone; the panel keeps all three axes but spends one control on
 * them. The axes are tabs, not a stack: three stacked groups made a panel taller than a phone
 * screen. The trigger still says what is narrowed, so a short list never has to be opened to be
 * explained.
 *
 * Plain buttons inside the panel, not `Select`: a `Select` portals its own popup to `body`, and two
 * portalled layers fight over focus and outside-clicks. The option buttons follow the same pattern
 * as `PlatformFlyout`.
 *
 * Shared by Content and Analytics, so a "last 7 days" means the same window on both pages.
 * Platforms are limited to those the accounts actually use — offering Instagram, Threads, and
 * YouTube to a workspace with only an Instagram row would be four dead options.
 */
export const ContentFilters = ({
  value,
  accounts,
  active,
  includeUnassigned = false,
  onChange,
  onClear,
  trailing
}: {
  value: ContentFiltersState
  accounts: FilterAccount[]
  /** True when any axis is narrowed; only then does `Clear all` appear. */
  active: boolean
  /** Shows a Content Bank (No account) option inside the Account filter tab. */
  includeUnassigned?: boolean
  onChange: (next: ContentFiltersState) => void
  onClear: () => void
  /** The page's own actions ride at the end of the same row. */
  trailing?: React.ReactNode
}) => {
  const { t, tText } = useLocale()
  const usedPlatforms = platforms.filter((platform) =>
    accounts.some((account) => account.platform === platform.value)
  )

  const accountLabel = (handle: string): string =>
    handle === 'all'
      ? t('All accounts')
      : handle === UNASSIGNED_ACCOUNT_FILTER
        ? t('Content Bank')
        : (accounts.find((account) => account.handle === handle)?.handle ?? t('All accounts'))

  const rangeLabel = (days: string): string =>
    tText(TIME_RANGES.find((range) => range.value === days)?.label ?? 'All time')

  const platformLabel = (platform: string): string =>
    platform === 'all'
      ? t('All platforms')
      : tText(platforms.find((entry) => entry.value === platform)?.label ?? 'All platforms')

  // How many axes are on, so the button itself says the list is narrowed.
  const activeCount = [
    value.accountId !== 'all',
    value.platform !== 'all',
    value.days !== 'all'
  ].filter(Boolean).length

  const summary =
    activeCount === 0
      ? t('Filters')
      : [value.accountId !== 'all' ? accountLabel(value.accountId) : null, value.platform !== 'all' ? platformLabel(value.platform) : null, value.days !== 'all' ? rangeLabel(value.days) : null]
          .filter(Boolean)
          .join(' · ')

  return (
    <div className='flex items-center gap-2'>
      <Popover>
        <PopoverTrigger
          render={
            <Button
              type='button'
              variant={active ? 'secondary' : 'outline'}
              size='sm'
              aria-label={active ? `${t('Filters')}: ${summary}` : t('Filters')}
              className='max-w-[calc(100vw-8rem)]'
            />
          }
        >
          <FunnelIcon aria-hidden='true' className='size-4 shrink-0' />
          <span className='truncate'>{summary}</span>
          {activeCount > 0 ? (
            <span className='bg-primary text-primary-foreground inline-flex size-4 shrink-0 items-center justify-center rounded-full text-[10px] font-semibold tabular-nums'>
              {activeCount}
            </span>
          ) : null}
        </PopoverTrigger>

        <PopoverContent
          align='start'
          // One axis per tab: three stacked axes made a ~530px panel that filled a phone, and the
          // cap keeps `Clear all` reachable on a short screen.
          className='w-72 max-w-[calc(100vw-2rem)] gap-2 p-3'
          style={{ maxHeight: 'min(22rem, calc(100dvh - 8rem))' }}
        >
          <Tabs defaultValue='account'>
            <TabsList className='w-full'>
              <TabsTrigger value='account'>{t('Account')}</TabsTrigger>
              <TabsTrigger value='platform'>{t('Platform')}</TabsTrigger>
              <TabsTrigger value='range'>{t('Time range')}</TabsTrigger>
            </TabsList>

            <TabsContent value='account'>
              <ScrollArea className='h-56'>
                <FilterOption
                  selected={value.accountId === 'all'}
                  onClick={() => onChange({ ...value, accountId: 'all' })}
                >
                  {t('All accounts')}
                </FilterOption>

                {includeUnassigned ? (
                  <FilterOption
                    selected={value.accountId === UNASSIGNED_ACCOUNT_FILTER}
                    onClick={() => onChange({ ...value, accountId: UNASSIGNED_ACCOUNT_FILTER })}
                  >
                    {t('Content Bank (No account)')}
                  </FilterOption>
                ) : null}

                {accounts.map((account) => (
                  <FilterOption
                    key={account.id}
                    selected={value.accountId === account.handle}
                    onClick={() => onChange({ ...value, accountId: account.handle })}
                  >
                    {account.handle}
                  </FilterOption>
                ))}
              </ScrollArea>
            </TabsContent>

            <TabsContent value='platform'>
              <ScrollArea className='h-56'>
                <FilterOption
                  selected={value.platform === 'all'}
                  onClick={() => onChange({ ...value, platform: 'all' })}
                >
                  {t('All platforms')}
                </FilterOption>

                {usedPlatforms.map((platform) => (
                  <FilterOption
                    key={platform.value}
                    selected={value.platform === platform.value}
                    onClick={() => onChange({ ...value, platform: platform.value })}
                  >
                    {platform.label}
                  </FilterOption>
                ))}
              </ScrollArea>
            </TabsContent>

            <TabsContent value='range'>
              <div className='grid grid-cols-2 gap-1'>
                {TIME_RANGES.map((range) => (
                  <FilterOption
                    key={range.value}
                    selected={value.days === range.value}
                    onClick={() => onChange({ ...value, days: range.value })}
                  >
                    {tText(range.label)}
                  </FilterOption>
                ))}
              </div>
            </TabsContent>
          </Tabs>

          {active ? (
            <div className='border-border border-t pt-2'>
              <Button type='button' variant='ghost' size='sm' onClick={onClear}>
                {t('Clear all')}
              </Button>
            </div>
          ) : null}
        </PopoverContent>
      </Popover>

      {trailing ? <div className='ml-auto flex items-center gap-2'>{trailing}</div> : null}
    </div>
  )
}

/** A single choice inside the panel; pressing it narrows (or widens) one axis and keeps the panel open. */
const FilterOption = ({
  selected,
  onClick,
  children
}: {
  selected: boolean
  onClick: () => void
  children: React.ReactNode
}) => (
  <button
    type='button'
    aria-pressed={selected}
    onClick={onClick}
    className={cn(
      'focus-visible:ring-ring hover:bg-muted text-foreground flex w-full items-center gap-2 rounded-md px-2 py-1.5 text-left text-sm transition-colors focus-visible:ring-2 focus-visible:outline-none',
      selected && 'font-medium'
    )}
  >
    <CheckIcon
      aria-hidden='true'
      className={cn('size-3.5 shrink-0', selected ? 'opacity-100' : 'opacity-0')}
      weight='bold'
    />
    <span className='min-w-0 flex-1 truncate'>{children}</span>
  </button>
)

export default ContentFilters
