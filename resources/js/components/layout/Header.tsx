import { useState } from 'react'

import { usePage } from '@inertiajs/react'

import CommandPalette from '@/components/layout/CommandPalette'
import ModeToggle from '@/components/layout/ModeToggle'
import PlatformFlyout from '@/components/simedia/PlatformFlyout'
import ProfileMenu from '@/components/shared/ProfileMenu'
import { Button } from '@/components/ui/button'
import { createIconWeight, isItemActive, navItems } from '@/configs/navConfig'

const createItem = navItems.find((item) => item.href === '/simedia/content/create')
const CreateIcon = createItem?.icon

/**
 * Full-width bar above the rail. There is no sidebar trigger: the rail widens on hover and no
 * button is needed to open it.
 *
 * Below `md` the rail is gone, so Create lives here instead — at the leading edge, where the eye
 * starts, with the same platform menu the rail opens. From `md` up it is hidden: the rail already
 * has the destination and two entry points would be one too many.
 */
const Header = () => {
  const { url } = usePage()
  const [createOpen, setCreateOpen] = useState(false)
  const active = createItem ? isItemActive(createItem, url.split('?')[0]) : false

  return (
    <header className='bg-card border-border sticky top-0 z-50 border-b'>
      <div className='flex items-center justify-end gap-1.5 px-4 py-2 sm:px-6'>
        {createItem && CreateIcon ? (
          <PlatformFlyout
            open={createOpen}
            onOpenChange={setCreateOpen}
            side='bottom'
            align='start'
            trigger={
              <Button
                type='button'
                variant='ghost'
                size='icon'
                aria-label='Create content'
                className='text-foreground mr-auto size-11 rounded-full md:hidden'
              />
            }
          >
            <CreateIcon aria-hidden='true' className='size-5' weight={createIconWeight(active)} />
          </PlatformFlyout>
        ) : null}

        <CommandPalette />
        <ModeToggle />
        <ProfileMenu />
      </div>
    </header>
  )
}

export default Header
