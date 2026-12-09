'use client'

import { useEffect, useState } from 'react'

import { router } from '@inertiajs/react'
import { MagnifyingGlassIcon } from '@phosphor-icons/react'

import { useLocale } from '@/components/LocaleProvider'
import { useCreate } from '@/components/simedia/create/CreateProvider'
import { Button } from '@/components/ui/button'
import {
  Command,
  CommandDialog,
  CommandEmpty,
  CommandGroup,
  CommandInput,
  CommandItem,
  CommandList
} from '@/components/ui/command'
import { navItems } from '@/configs/navConfig'

/**
 * Ctrl/Cmd+K palette. It lists exactly the destinations the shell has — nothing speculative.
 */
const CommandPalette = () => {
  const { t, tText } = useLocale()
  const { openCreate } = useCreate()
  const [open, setOpen] = useState(false)

  useEffect(() => {
    const onKeyDown = (event: KeyboardEvent): void => {
      if (event.key === 'k' && (event.metaKey || event.ctrlKey)) {
        event.preventDefault()
        setOpen((current) => !current)
      }
    }

    window.addEventListener('keydown', onKeyDown)

    return () => window.removeEventListener('keydown', onKeyDown)
  }, [])

  return (
    <>
      <Button
        variant='outline'
        onClick={() => setOpen(true)}
        aria-label={t('Search pages (Ctrl K)')}
        aria-keyshortcuts='Control+K'
        className='text-muted-foreground h-11 w-11 justify-center px-0 sm:h-9 sm:w-56 sm:justify-start sm:px-2.5'
      >
        <MagnifyingGlassIcon className='size-4 shrink-0' />
        <span className='hidden flex-1 text-left sm:inline'>{t('Search')}</span>
        <kbd className='bg-muted text-foreground hidden rounded border px-1.5 py-0.5 font-mono text-[11px] leading-none sm:inline-block'>
          Ctrl K
        </kbd>
      </Button>

      <CommandDialog open={open} onOpenChange={setOpen} title={t('Search')} description={t('Jump to a page')}>
        {/* `CommandDialog` renders only the dialog shell; cmdk's store lives on `Command`, which
            every item and the input subscribe to. */}
        <Command>
          <CommandInput placeholder={t('Search pages...')} />
          <CommandList>
            <CommandEmpty>{t('No pages found.')}</CommandEmpty>
            <CommandGroup heading='simedia'>
              {navItems.map((item) => {
                const label = tText(item.label)

                return (
                  <CommandItem
                    key={item.href}
                    value={`${label} ${item.label} ${item.href}`}
                    onSelect={() => {
                      setOpen(false)
                      if (item.href === '/simedia/content/create') {
                        openCreate()

                        return
                      }
                      router.visit(item.href)
                    }}
                  >
                    <item.icon />
                    <span className='truncate'>{label}</span>
                  </CommandItem>
                )
              })}
            </CommandGroup>
          </CommandList>
        </Command>
      </CommandDialog>
    </>
  )
}

export default CommandPalette
