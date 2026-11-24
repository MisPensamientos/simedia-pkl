'use client'

import { router, usePage } from '@inertiajs/react'
import { SignOutIcon } from '@phosphor-icons/react'

import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuGroup,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuSeparator,
  DropdownMenuTrigger
} from '@/components/ui/dropdown-menu'
import { useLocale } from '@/components/LocaleProvider'
import { Button } from '@/components/ui/button'

export type AuthUser = {
  name: string
  email: string
}

const initials = (name: string): string =>
  name
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0]?.toUpperCase() ?? '')
    .join('')

/** Signed-in identity from the shared `auth.user` prop, plus the only account action that exists. */
const ProfileMenu = () => {
  const { auth } = usePage<{ auth: { user: AuthUser | null } }>().props
  const { t } = useLocale()
  const user = auth?.user

  if (!user) {
    return null
  }

  return (
    <DropdownMenu>
      <DropdownMenuTrigger
        render={
          <Button
            variant='ghost'
            size='icon'
            className='size-11 rounded-full sm:size-9'
            aria-label={t('Open account menu')}
          />
        }
      >
        <span className='bg-brand-soft text-foreground flex size-8 items-center justify-center rounded-full text-xs font-medium'>
          {initials(user.name)}
        </span>
      </DropdownMenuTrigger>

      <DropdownMenuContent align='end' className='w-60'>
        <DropdownMenuGroup>
          <DropdownMenuLabel className='flex flex-col items-start gap-0.5 px-2 py-2 font-normal'>
            <span className='text-foreground truncate text-sm font-medium'>{user.name}</span>
            <span className='text-muted-foreground w-full truncate text-xs'>{user.email}</span>
          </DropdownMenuLabel>
        </DropdownMenuGroup>

        <DropdownMenuSeparator />

        <DropdownMenuItem variant='destructive' className='cursor-pointer' onClick={() => router.post('/logout')}>
          <SignOutIcon />
          <span>{t('Sign out')}</span>
        </DropdownMenuItem>
      </DropdownMenuContent>
    </DropdownMenu>
  )
}

export default ProfileMenu
