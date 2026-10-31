import { useState } from 'react'

import { router } from '@inertiajs/react'

import { platforms } from '@/configs/platforms'
import {
  Popover,
  PopoverContent,
  PopoverTrigger
} from '@/components/ui/popover'
import { cn } from '@/lib/utils'
import type { Platform } from '@/configs/platforms'

/**
 * Platform fly-out for the Create action.
 *
 * Opens on click, anchored to the button that opened it, with an arrow pointing back at it. Only
 * Instagram can start the wizard; the other five are listed with a `Read only` label because they
 * have no connection or publication path yet. On a phone the popover flips above the trigger, which
 * keeps it inside the screen when the button sits near the bottom navigation.
 */
export const PlatformFlyout = ({
  trigger,
  children,
  side = 'right',
  align = 'start'
}: {
  trigger: React.ReactElement
  children?: React.ReactNode
  side?: 'top' | 'bottom' | 'left' | 'right'
  align?: 'start' | 'center' | 'end'
}) => {
  const [open, setOpen] = useState(false)

  const choose = (platform: Platform) => {
    if (platform.readOnly) {
      return
    }

    setOpen(false)
    router.visit('/simedia/content/create')
  }

  return (
    <Popover open={open} onOpenChange={setOpen}>
      <PopoverTrigger render={trigger}>{children}</PopoverTrigger>

      <PopoverContent side={side} align={align} sideOffset={8} className='w-56 p-1'>
        {platforms.map((platform) => (
          <button
            key={platform.value}
            type='button'
            disabled={platform.readOnly}
            onClick={() => choose(platform)}
            className={cn(
              'flex w-full items-center gap-2.5 rounded-md px-2 py-2 text-left text-sm transition-colors',
              'focus-visible:ring-ring focus-visible:ring-2 focus-visible:outline-none',
              platform.readOnly ? 'text-muted-foreground cursor-not-allowed' : 'hover:bg-muted text-foreground'
            )}
          >
            <platform.icon aria-hidden='true' className='size-4 shrink-0' />
            <span className='min-w-0 flex-1 truncate'>{platform.label}</span>
            {platform.readOnly ? <span className='text-muted-foreground shrink-0 text-[11px]'>Read only</span> : null}
          </button>
        ))}
      </PopoverContent>
    </Popover>
  )
}

export default PlatformFlyout
