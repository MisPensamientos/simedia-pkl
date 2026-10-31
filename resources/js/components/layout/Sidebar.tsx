'use client'

import { Link } from '@inertiajs/react'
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
import PlatformFlyout from '@/components/simedia/PlatformFlyout'
import { isItemActive, navItems } from '@/configs/navConfig'
import { cn } from '@/lib/utils'

/**
 * Row styling layered over the stock `SidebarMenuButton`.
 *
 * - Icon state: 56px = 8px pad + 40px icon column + 8px pad, so the glyph's centre is exactly the
 *   rail's centre (36px). It is also the 44px-minimum touch target.
 * - Active row: no row background, per design.md §6; only the icon weight changes.
 * - Hover-widened: the row starts on the same left edge (no `mx-auto`) and grows to full width, so
 *   the icon column's 8px offset never changes. The rail narrows by animating its own width, and
 *   because the row is left-anchored at a constant 8px, the glyph stays at 36px in both directions.
 */
const menuButtonClass = cn(
  'group-data-[collapsible=icon]:size-14!',
  'group-data-[collapsible=icon]:group-hover/sidenav:w-full!',
  // The row's width follows the rail. The explicit transition only exists so the row and the label
  // start and finish on the same 200ms curve; the rail itself drives the layout.
  'group-data-[collapsible=icon]:transition-[width]! group-data-[collapsible=icon]:duration-200! group-data-[collapsible=icon]:ease-linear!',
  'gap-2!',
  'group-data-[collapsible=icon]:group-hover/sidenav:p-2!',
  'data-active:bg-transparent! data-active:text-sidebar-foreground!',
  '[&_svg]:size-5!'
)

/** Fixed icon column: 40px in both states, measured from the same 8px pad. */
const iconColumnClass = cn(
  'flex size-9 shrink-0 items-center justify-center',
  'group-data-[collapsible=icon]:size-10!'
)

/**
 * Label: anchored 8px after the icon column at a fixed left edge, revealed by animating
 * `max-width` so the clip edge travels with the rail instead of the text vanishing ahead of it.
 * The max-width is wide enough for the longest destination ("Publication") so the clip, not the
 * text, is what animates.
 */
const labelClass = cn(
  'min-w-0 truncate',
  'group-data-[collapsible=icon]:max-w-0!',
  'group-data-[collapsible=icon]:overflow-hidden!',
  'group-data-[collapsible=icon]:group-hover/sidenav:max-w-48!',
  'transition-[max-width] duration-200 ease-linear'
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
            className='h-11! group-data-[collapsible=icon]:w-full! group-data-[collapsible=icon]:gap-0! gap-2! overflow-visible! bg-transparent! p-2!'
            render={<Link href={themeConfig.homePageUrl} aria-label={`${themeConfig.appName} home`} />}
          >
            {/* Two marks stacked in one slot: the glyph while the rail rests, the full lockup once
                it widens. They cross-fade on the rail's own 200ms ease, so the swap reads as one
                motion rather than a swap. */}
            <span className={cn(iconColumnClass, 'relative')} aria-hidden='true'>
              <img
                src='/mock/Logo 1.png'
                alt=''
                width={28}
                height={28}
                className='size-7 shrink-0 object-contain transition-opacity duration-200 ease-linear group-data-[collapsible=icon]:group-hover/sidenav:opacity-0'
              />
              <img
                src='/mock/Logo 2.png'
                alt=''
                width={80}
                height={28}
                className='absolute inset-y-0 left-0 h-7 w-auto max-w-none object-contain opacity-0 transition-opacity duration-200 ease-linear group-data-[collapsible=icon]:group-hover/sidenav:opacity-100'
              />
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

              // Create opens the platform fly-out rather than navigating; the page exists for
              // direct links and back navigation, not as the click target.
              if (item.href === '/simedia/content/create') {
                return (
                  <SidebarMenuItem key={item.href}>
                    <PlatformFlyout
                      trigger={
                        <SidebarMenuButton className={menuButtonClass} isActive={active} aria-label='Create content' />
                      }
                    >
                      <span className={iconColumnClass} aria-hidden='true'>
                        <item.icon size={20} weight={active ? 'fill' : 'regular'} />
                      </span>
                      <span className={labelClass}>{item.label}</span>
                    </PlatformFlyout>
                  </SidebarMenuItem>
                )
              }

              return (
                <SidebarMenuItem key={item.href}>
                  <SidebarMenuButton
                    className={menuButtonClass}
                    render={<Link href={item.href} aria-current={active ? 'page' : undefined} />}
                    isActive={active}
                  >
                    <span className={iconColumnClass} aria-hidden='true'>
                      <item.icon size={20} weight={active ? 'fill' : 'regular'} />
                    </span>
                    <span className={labelClass}>{item.label}</span>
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
