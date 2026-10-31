'use client'

import { Link } from '@inertiajs/react'
import { SparkleIcon } from '@phosphor-icons/react'

import {
  Sidebar,
  SidebarContent,
  SidebarGroup,
  SidebarGroupContent,
  SidebarHeader,
  SidebarMenu,
  SidebarMenuButton,
  SidebarMenuItem
} from '@/components/ui/sidebar'
import themeConfig from '@/configs/themeConfig'
import { isItemActive, navItems } from '@/configs/navConfig'
import { cn } from '@/lib/utils'

/**
 * Row styling layered over the stock `SidebarMenuButton`.
 *
 * - Icon state: a 44px target inside the 4.5rem rail, centered, fill icon only.
 * - Active row: no row background, per design.md §6; only the icon weight changes.
 * - Hover-widened: the row becomes full width again so the label has room, without moving content
 *   (the rail is `fixed` and the reserved gap keeps its icon width).
 */
const menuButtonClass = cn(
  'group-data-[collapsible=icon]:mx-auto! group-data-[collapsible=icon]:size-11!',
  'group-data-[collapsible=icon]:group-hover/sidenav:w-full!',
  'data-active:bg-transparent! data-active:text-sidebar-foreground!',
  '[&_svg]:size-5!'
)

/**
 * Desktop icon rail. It sits below the sticky header, blends into the page at rest, and widens on
 * hover as its own layer — the content column never shifts because the rail is `fixed` and the
 * primitive reserves a gap at the icon width.
 */
const SidebarNav = ({ pathname }: { pathname: string }) => (
  <Sidebar
    collapsible='icon'
    variant='sidebar'
    className={cn(
      'group/sidenav top-[3.3125rem]! bottom-auto! h-[calc(100svh-3.3125rem)]!',
      'group-data-[side=left]:border-r-0',
      'group-data-[collapsible=icon]:hover:w-(--sidebar-width)!',
      'group-data-[collapsible=icon]:hover:shadow-xl',
      '[&_[data-slot=sidebar-inner]]:group-data-[collapsible=icon]:group-hover/sidenav:bg-card',
      '[&_[data-slot=sidebar-inner]]:transition-colors'
    )}
  >
    <SidebarHeader className='px-2 pt-4 pb-3'>
      <SidebarMenu>
        <SidebarMenuItem>
          {/* `w-full!` is scoped to the collapsed state because the primitive pins that state to
              `size-8!`, which would otherwise keep the brand label at zero width on hover. */}
          <SidebarMenuButton
            className='h-10! group-data-[collapsible=icon]:w-full! gap-2! overflow-visible! bg-transparent! p-1.5!'
            render={<Link href={themeConfig.homePageUrl} aria-label={`${themeConfig.appName} home`} />}
          >
            <SparkleIcon weight='fill' className='text-brand size-7! shrink-0' />
            <span
              className={cn(
                'overflow-hidden text-sm leading-5 font-medium text-nowrap transition-[max-width] duration-200 ease-linear',
                'group-data-[collapsible=icon]:max-w-0',
                'group-data-[collapsible=icon]:group-hover/sidenav:max-w-40'
              )}
            >
              simedia
            </span>
          </SidebarMenuButton>
        </SidebarMenuItem>
      </SidebarMenu>
    </SidebarHeader>

    <SidebarContent className='group-data-[collapsible=icon]:pt-2'>
      <SidebarGroup>
        <SidebarGroupContent>
          <SidebarMenu>
            {navItems.map((item) => {
              const active = isItemActive(item, pathname)

              return (
                <SidebarMenuItem key={item.href}>
                  <SidebarMenuButton
                    className={menuButtonClass}
                    render={<Link href={item.href} aria-current={active ? 'page' : undefined} />}
                    isActive={active}
                  >
                    <item.icon size={20} weight={active ? 'fill' : 'regular'} />
                    <span className='min-w-0 flex-1 truncate'>{item.label}</span>
                  </SidebarMenuButton>
                </SidebarMenuItem>
              )
            })}
          </SidebarMenu>
        </SidebarGroupContent>
      </SidebarGroup>
    </SidebarContent>
  </Sidebar>
)

export default SidebarNav
