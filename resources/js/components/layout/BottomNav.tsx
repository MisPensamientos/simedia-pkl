'use client'

import { Link, usePage } from '@inertiajs/react'
import { DotsThreeIcon } from '@phosphor-icons/react'

import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuTrigger
} from '@/components/ui/dropdown-menu'
import PlatformFlyout from '@/components/simedia/PlatformFlyout'
import { isItemActive, navItems } from '@/configs/navConfig'
import { cn } from '@/lib/utils'

const itemClass = (active: boolean): string =>
  cn(
    'flex min-h-11 w-full flex-col items-center justify-center gap-1 px-1 py-2',
    active ? 'text-foreground' : 'text-muted-foreground'
  )

/**
 * Navigation below 768px: four primary destinations, and the remaining destinations inside More.
 * Labels sit under the icons; the bar is hidden from 768px up via CSS.
 */
const BottomNav = () => {
  const { url } = usePage()
  const pathname = url.split('?')[0]
  const primaryItems = navItems.slice(0, 4)
  const overflowItems = navItems.slice(4)
  const overflowActive = overflowItems.some((item) => isItemActive(item, pathname))

  return (
    <nav
      aria-label='Primary navigation'
      className='bg-background fixed inset-x-0 bottom-0 z-40 border-t md:hidden'
      style={{ paddingBottom: 'env(safe-area-inset-bottom)' }}
    >
      <ul className='flex items-stretch'>
        {primaryItems.map((item) => {
          const active = isItemActive(item, pathname)

          // On a phone the fly-out flips above the button, so it never runs off the bottom edge
          // behind the safe area.
          if (item.href === '/simedia/content/create') {
            return (
              <li key={item.href} className='flex-1'>
                <PlatformFlyout
                  side='top'
                  align='center'
                  trigger={<button type='button' aria-label='Create content' className={itemClass(active)} />}
                >
                  <item.icon size={20} weight={active ? 'fill' : 'regular'} className='shrink-0' />
                  <span className='text-[0.625rem] leading-none'>{item.label}</span>
                </PlatformFlyout>
              </li>
            )
          }

          return (
            <li key={item.href} className='flex-1'>
              <Link href={item.href} aria-current={active ? 'page' : undefined} className={itemClass(active)}>
                <item.icon size={20} weight={active ? 'fill' : 'regular'} className='shrink-0' />
                <span className='text-[0.625rem] leading-none'>{item.label}</span>
              </Link>
            </li>
          )
        })}

        <li className='flex-1'>
          <DropdownMenu>
            <DropdownMenuTrigger className={itemClass(overflowActive)} aria-label='More destinations'>
              <DotsThreeIcon size={20} weight='bold' className='shrink-0' />
              <span className='text-[0.625rem] leading-none'>More</span>
            </DropdownMenuTrigger>

            <DropdownMenuContent align='end' side='top' className='w-44 min-w-44 p-1'>
              {overflowItems.map((item) => {
                const active = isItemActive(item, pathname)

                return (
                  <DropdownMenuItem
                    key={item.href}
                    className='cursor-pointer gap-2'
                    render={<Link href={item.href} aria-current={active ? 'page' : undefined} />}
                  >
                    <item.icon size={16} weight={active ? 'fill' : 'regular'} className='size-4 shrink-0' />
                    <span>{item.label}</span>
                  </DropdownMenuItem>
                )
              })}
            </DropdownMenuContent>
          </DropdownMenu>
        </li>
      </ul>
    </nav>
  )
}

export default BottomNav
