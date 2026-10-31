import CommandPalette from '@/components/layout/CommandPalette'
import ModeToggle from '@/components/layout/ModeToggle'
import ProfileMenu from '@/components/shared/ProfileMenu'

/**
 * Full-width bar above the rail. There is no sidebar trigger: the rail widens on hover and no
 * button is needed to open it.
 */
const Header = () => (
  <header className='bg-card border-border sticky top-0 z-50 border-b'>
    <div className='flex items-center justify-end gap-1.5 px-4 py-2 sm:px-6'>
      <CommandPalette />
      <ModeToggle />
      <ProfileMenu />
    </div>
  </header>
)

export default Header
