import { useMemo, useState } from 'react'

import { CheckIcon, MapPinIcon } from '@phosphor-icons/react'

import { useLocale } from '@/components/LocaleProvider'
import { Command, CommandEmpty, CommandGroup, CommandInput, CommandItem, CommandList } from '@/components/ui/command'
import { ScrollArea } from '@/components/ui/scroll-area'
import { cn } from '@/lib/utils'
import type { Province } from '@/types/narvia-types'

/**
 * The province picker, grouped by island.
 *
 * Thirty-eight entries are more than a scroll can carry, so the Command primitive's own filter
 * does the searching; grouping by island is what lets an operator who does not remember the exact
 * spelling still find their province by where it is.
 */
export const AccountLocationStep = ({
  provinces,
  value,
  onChange
}: {
  provinces: Province[]
  value: string | null
  onChange: (name: string) => void
}) => {
  const { t } = useLocale()
  // Insertion order is the catalogue's island order, which is the order a reader expects.
  const grouped = useMemo(() => {
    const groups = new Map<string, Province[]>()

    provinces.forEach((province) => {
      groups.set(province.island, [...(groups.get(province.island) ?? []), province])
    })

    return [...groups.entries()]
  }, [provinces])

  const [query, setQuery] = useState('')

  return (
    <div className='flex min-h-0 flex-1 flex-col'>
      <Command
        // The catalogue is already grouped, so the filter must not reorder or regroup it.
        shouldFilter
        className='bg-background min-h-0 flex-1 rounded-none'
      >
        <div className='border-border border-b px-4 py-3'>
          <CommandInput
            value={query}
            onValueChange={setQuery}
            placeholder={t('Search a province')}
            aria-label={t('Search a province')}
          />
        </div>

        <ScrollArea className='min-h-0 flex-1'>
        <CommandList className='max-h-none overflow-visible px-2 py-2'>
          <CommandEmpty className='text-muted-foreground py-8 text-center text-sm'>
            No province matches that search.
          </CommandEmpty>

          {grouped.map(([island, entries]) => (
            <CommandGroup key={island} heading={island}>
              {entries.map((province) => {
                const active = province.name === value

                return (
                  <CommandItem
                    key={province.id}
                    value={province.name}
                    onSelect={() => onChange(province.name)}
                    aria-selected={active}
                    className={cn(
                      'flex items-center gap-2 rounded-md px-2 py-2 text-sm',
                      active && 'bg-muted text-foreground font-medium'
                    )}
                  >
                    <MapPinIcon aria-hidden='true' className='text-muted-foreground size-4 shrink-0' />
                    <span className='min-w-0 flex-1 truncate'>{province.name}</span>
                    {active ? <CheckIcon aria-hidden='true' className='text-primary size-4 shrink-0' /> : null}
                  </CommandItem>
                )
              })}
            </CommandGroup>
          ))}
        </CommandList>
        </ScrollArea>
      </Command>

      <p className='text-muted-foreground border-border border-t px-5 py-3 text-xs'>
        {value ? `Location: ${value}` : 'Choose where this account publishes from.'}
      </p>
    </div>
  )
}

export default AccountLocationStep
