import { SidebarSimpleIcon } from '@phosphor-icons/react'
import { usePage } from '@inertiajs/react'

import { useLocale } from '@/components/LocaleProvider'
import CommandPalette from '@/components/layout/CommandPalette'
import LanguageToggle from '@/components/layout/LanguageToggle'
import ModeToggle from '@/components/layout/ModeToggle'
import { useCreate } from '@/components/simedia/create/CreateProvider'
import ProfileMenu from '@/components/shared/ProfileMenu'
import { Button } from '@/components/ui/button'
import { createIconWeight, isItemActive, navItems } from '@/configs/navConfig'

const createItem = navItems.find((item) => item.href === '/simedia/content/create')
const CreateIcon = createItem?.icon

/**
 * Full-width bar above the rail. The rail widens on hover and can be pinned open from the
 * leading toggle, so the labels stay available after the pointer leaves.
 *
 * Below `md` the rail is gone, so Create lives here instead — at the leading edge, where the eye
 * starts, opening account selection directly. From `md` up it is hidden: the rail already has the
 * destination and two entry points would be one too many.
 */
const Header = ({ sidebarPinned, onToggleSidebar }: { sidebarPinned: boolean; onToggleSidebar: () => void }) => {
  const { url } = usePage()
  const { t } = useLocale()
  const { isOpen, openCreate } = useCreate()
  const active = createItem ? isItemActive(createItem, url.split('?')[0]) : false

  return (
    <header className='bg-card/75 supports-[backdrop-filter]:bg-card/70 border-border/60 sticky top-0 z-50 border-b shadow-sm backdrop-blur-xl dark:shadow-black/30'>
      <div className='flex items-center justify-end gap-1.5 px-4 py-2 sm:px-6'>
        <Button
          type='button'
          variant='ghost'
          size='icon'
          aria-label={sidebarPinned ? t('Close sidebar') : t('Open sidebar')}
          aria-pressed={sidebarPinned}
          onClick={onToggleSidebar}
          className='text-foreground mr-auto hidden size-10 rounded-full md:inline-flex'
        >
          <SidebarSimpleIcon aria-hidden='true' className='size-5' />
        </Button>

        {createItem && CreateIcon ? (
          <Button
            type='button'
            variant='ghost'
            size='icon'
            aria-label={t('Create content')}
            onClick={() => openCreate()}
            className='text-foreground mr-auto size-11 rounded-full md:hidden'
          >
            <CreateIcon aria-hidden='true' className='size-5' weight={createIconWeight(active || isOpen)} />
          </Button>
        ) : null}

        <LanguageToggle />
        <CommandPalette />
        <ModeToggle />
        <ProfileMenu />
      </div>
    </header>
  )
}

export default Header
