'use client'

import { useState } from 'react'

import { DotsThreeOutlineIcon } from '@phosphor-icons/react'
import { Link, usePage } from '@inertiajs/react'

import { useLocale } from '@/components/LocaleProvider'
import { Sheet, SheetContent, SheetHeader, SheetTitle } from '@/components/ui/sheet'
import { bottomNavItems, isItemActive, moreNavItems } from '@/configs/navConfig'
import { cn } from '@/lib/utils'

const itemClass = (active: boolean): string =>
  cn(
    'flex min-h-12 w-full flex-col items-center justify-center gap-1 px-1 py-2',
    active ? 'text-foreground' : 'text-muted-foreground'
  )

/** Navigation below 768px: four primary destinations plus a More sheet for the rest. */
const BottomNav = () => {
  const { url } = usePage()
  const { t, tText } = useLocale()
  const pathname = url.split('?')[0]
  const [moreOpen, setMoreOpen] = useState(false)
  const moreActive = moreNavItems.some((item) => isItemActive(item, pathname))

  return (
    <>
      <nav
        aria-label={t('Primary navigation')}
        className='bg-card/80 border-border/60 fixed inset-x-0 bottom-0 z-40 border-t shadow-lg backdrop-blur-xl md:hidden dark:shadow-black/40'
        style={{ paddingBottom: 'env(safe-area-inset-bottom)' }}
      >
        <ul className='flex items-stretch'>
          {bottomNavItems.map((item) => {
            const active = isItemActive(item, pathname)

            return (
              <li key={item.href} className='flex-1'>
                <Link href={item.href} aria-current={active ? 'page' : undefined} className={itemClass(active)}>
                  <item.icon size={20} weight={active ? 'fill' : 'regular'} className='shrink-0' />
                  <span className='text-[0.625rem] leading-none'>{tText(item.label)}</span>
                </Link>
              </li>
            )
          })}
          <li className='flex-1'>
            <button
              type='button'
              aria-label={t('More destinations')}
              aria-haspopup='dialog'
              aria-expanded={moreOpen}
              onClick={() => setMoreOpen(true)}
              className={itemClass(moreActive)}
            >
              <DotsThreeOutlineIcon size={20} weight={moreActive ? 'fill' : 'regular'} className='shrink-0' />
              <span className='text-[0.625rem] leading-none'>{t('More')}</span>
            </button>
          </li>
        </ul>
      </nav>

      <Sheet open={moreOpen} onOpenChange={setMoreOpen}>
        <SheetContent side='bottom' className='pb-[max(1rem,env(safe-area-inset-bottom))] md:hidden'>
          <SheetHeader>
            <SheetTitle>{t('More destinations')}</SheetTitle>
          </SheetHeader>
          <div className='grid grid-cols-2 gap-2 px-4 pb-2'>
            {moreNavItems.map((item) => {
              const active = isItemActive(item, pathname)

              return (
                <Link
                  key={item.href}
                  href={item.href}
                  onClick={() => setMoreOpen(false)}
                  aria-current={active ? 'page' : undefined}
                  className={cn(
                    'flex min-h-12 items-center gap-2 rounded-lg border px-3 text-sm font-medium',
                    active ? 'border-primary bg-primary/5 text-foreground' : 'border-border text-muted-foreground'
                  )}
                >
                  <item.icon aria-hidden='true' size={18} weight={active ? 'fill' : 'regular'} />
                  <span className='truncate'>{tText(item.label)}</span>
                </Link>
              )
            })}
          </div>
        </SheetContent>
      </Sheet>
    </>
  )
}

export default BottomNav
