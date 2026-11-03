import { platforms, type Platform } from '@/configs/platforms'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue
} from '@/components/ui/select'

/** `all` means "do not narrow on this axis"; every other value is a real id or label. */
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

/**
 * One row of three filters over the lists: which account, which platform, how far back.
 *
 * Shared by Content and Analytics, so a "last 7 days" means the same window on both pages instead of
 * two controls that look alike and disagree.
 *
 * Three controls rather than one dropdown: each axis narrows independently, and the current state
 * must be readable without opening anything. A filter that is on is visible as a value, so a
 * narrowed list can never look like a short one.
 *
 * Platforms are limited to those the accounts actually use — offering Instagram, Threads, and
 * YouTube to a workspace with only an Instagram row would be four dead options.
 */
/** The least both sample account lists share; `platform` is optional so a list without one works. */
export type FilterAccount = { id: string | number; handle: string; platform?: Platform['value'] }

export const ContentFilters = ({
  value,
  accounts,
  active,
  onChange,
  onClear,
  trailing
}: {
  value: ContentFiltersState
  accounts: FilterAccount[]
  /** True when any axis is narrowed; only then does `Clear` appear. */
  active: boolean
  onChange: (next: ContentFiltersState) => void
  onClear: () => void
  /** The Select controls sit at the start; the page's own actions ride at the end. */
  trailing?: React.ReactNode
}) => {
  const usedPlatforms = platforms.filter((platform) =>
    accounts.some((account) => account.platform === platform.value)
  )

  const accountLabel = (handle: string): string =>
    handle === 'all'
      ? 'All accounts'
      : (accounts.find((account) => account.handle === handle)?.handle ?? 'All accounts')

  return (
    <div className='flex flex-wrap items-center gap-2'>
      <Select
        value={value.accountId}
        onValueChange={(next) => onChange({ ...value, accountId: next ?? 'all' })}
      >
        <SelectTrigger size='sm' className='w-full sm:w-44' aria-label='Account'>
          <SelectValue>{(id: string) => accountLabel(id)}</SelectValue>
        </SelectTrigger>

        <SelectContent>
          <SelectItem value='all'>{'All accounts'}</SelectItem>

          {accounts.map((account) => (
            <SelectItem key={account.id} value={account.handle}>
              {account.handle}
            </SelectItem>
          ))}
        </SelectContent>
      </Select>

      <Select
        value={value.platform}
        onValueChange={(next) => onChange({ ...value, platform: next ?? 'all' })}
      >
        <SelectTrigger size='sm' className='w-full sm:w-44' aria-label='Platform'>
          <SelectValue>
            {(platform: string) =>
              platform === 'all'
                ? 'All platforms'
                : (platforms.find((entry) => entry.value === platform)?.label ?? 'All platforms')
            }
          </SelectValue>
        </SelectTrigger>

        <SelectContent>
          <SelectItem value='all'>{'All platforms'}</SelectItem>

          {usedPlatforms.map((platform) => (
            <SelectItem key={platform.value} value={platform.value}>
              {platform.label}
            </SelectItem>
          ))}
        </SelectContent>
      </Select>

      <Select
        value={value.days}
        onValueChange={(next) => onChange({ ...value, days: next ?? 'all' })}
      >
        <SelectTrigger size='sm' className='w-full sm:w-44' aria-label='Time range'>
          <SelectValue>
            {(days: string) =>
              TIME_RANGES.find((range) => range.value === days)?.label ?? 'All time'
            }
          </SelectValue>
        </SelectTrigger>

        <SelectContent>
          {TIME_RANGES.map((range) => (
            <SelectItem key={range.value} value={range.value}>
              {range.label}
            </SelectItem>
          ))}
        </SelectContent>
      </Select>

      {active ? (
        <button
          type='button'
          onClick={onClear}
          className='text-muted-foreground hover:text-foreground rounded-md px-2 py-1.5 text-sm transition-colors'
        >
          Clear
        </button>
      ) : null}

      {trailing ? <div className='ml-auto flex items-center gap-2'>{trailing}</div> : null}
    </div>
  )
}

export default ContentFilters
