'use client'

import { Link, usePage } from '@inertiajs/react'

import { bottomNavItems, isItemActive } from '@/configs/navConfig'
import { cn } from '@/lib/utils'

const itemClass = (active: boolean): string =>
  cn(
    'flex min-h-11 w-full flex-col items-center justify-center gap-1 px-1 py-2',
    active ? 'text-foreground' : 'text-muted-foreground'
  )

/**
 * Navigation below 768px: every destination except Create, which sits at the leading edge of the
 * header on a phone. The bar carries the whole list, so nothing hides behind an overflow menu.
 */
const BottomNav = () => {
  const { url } = usePage()
  const pathname = url.split('?')[0]

  return (
    <nav
      aria-label='Primary navigation'
      className='bg-background fixed inset-x-0 bottom-0 z-40 border-t md:hidden'
      style={{ paddingBottom: 'env(safe-area-inset-bottom)' }}
    >
      <ul className='flex items-stretch'>
        {bottomNavItems.map((item) => {
          const active = isItemActive(item, pathname)

          return (
            <li key={item.href} className='flex-1'>
              <Link href={item.href} aria-current={active ? 'page' : undefined} className={itemClass(active)}>
                <item.icon size={20} weight={active ? 'fill' : 'regular'} className='shrink-0' />
                <span className='text-[0.625rem] leading-none'>{item.label}</span>
              </Link>
            </li>
          )
        })}
      </ul>
    </nav>
  )
}

export default BottomNav
