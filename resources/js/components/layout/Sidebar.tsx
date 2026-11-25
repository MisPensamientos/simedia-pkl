'use client'

import { useState } from 'react'

import { useLocale } from '@/components/LocaleProvider'
import { useCreate } from '@/components/simedia/create/CreateProvider'

import { Link } from '@inertiajs/react'
import { ScrollArea } from '@/components/ui/scroll-area'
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
import { createIconWeight, isItemActive, navItems } from '@/configs/navConfig'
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
  'group-data-[collapsible=icon]:group-data-[create-open]/sidenav:w-full!',
  // The row's width follows the rail. The explicit transition only exists so the row and the label
  // start and finish on the same 200ms curve; the rail itself drives the layout.
  'group-data-[collapsible=icon]:transition-[width]! group-data-[collapsible=icon]:duration-200! group-data-[collapsible=icon]:ease-linear!',
  'gap-2!',
  'group-data-[collapsible=icon]:group-hover/sidenav:p-2!',
  'group-data-[collapsible=icon]:group-data-[create-open]/sidenav:p-2!',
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
 * The max-width is wide enough for the longest destination ("Dashboard") so the clip, not the
 * text, is what animates.
 */
const collapsedLabelClass = cn(
  'min-w-0 truncate',
  'group-data-[collapsible=icon]:max-w-0!',
  'group-data-[collapsible=icon]:overflow-hidden!',
  'group-data-[collapsible=icon]:group-hover/sidenav:max-w-48!',
  'group-data-[collapsible=icon]:group-data-[create-open]/sidenav:max-w-48!',
  'transition-[max-width] duration-200 ease-linear'
)

/**
 * Desktop icon rail. It sits below the sticky header, blends into the page at rest, and widens on
 * hover as its own layer — the content column never shifts because the rail is `fixed` and the
 * primitive reserves a gap at the icon width.
 *
 * The rail also widens while the Create menu is open, and stays that way: the platform list is
 * rendered inside the rail, so the rail is where it belongs and the labels beside it are the
 * context for the choice. Hover alone would collapse the rail the moment the pointer moved onto
 * the panel.
 */
const SidebarNav = ({ pathname, pinned }: { pathname: string; pinned: boolean }) => {
  const { isOpen } = useCreate()
  const { t, tText } = useLocale()
  const [createOpen, setCreateOpen] = useState(false)
  const labelClass = pinned ? 'min-w-0 truncate max-w-48! transition-[max-width] duration-200 ease-linear' : collapsedLabelClass
  const pinnedRow = pinned ? 'group-data-[collapsible=icon]:w-full! group-data-[collapsible=icon]:p-2!' : undefined
  const [rail, setRail] = useState<HTMLDivElement | null>(null)

  return (
    <Sidebar
      collapsible='icon'
      variant='sidebar'
      ref={setRail}
      data-create-open={createOpen ? '' : undefined}
      className={cn(
        'group/sidenav top-[3.3125rem]! bottom-auto! z-30 h-[calc(100svh-3.3125rem)]!',
        'group-data-[side=left]:border-r-0',
        'group-data-[collapsible=icon]:hover:w-(--sidebar-width)!',
        'group-data-[collapsible=icon]:hover:shadow-xl',
        '[&_[data-slot=sidebar-inner]]:group-data-[collapsible=icon]:group-hover/sidenav:bg-card',
        '[&_[data-slot=sidebar-inner]]:transition-colors',
        // Held open while the Create menu is up, on the same width and curve as the hover state.
        (createOpen || pinned) && 'group-data-[collapsible=icon]:w-(--sidebar-width)!',
        (createOpen || pinned) && 'shadow-xl',
        (createOpen || pinned) && '[&_[data-slot=sidebar-inner]]:bg-card'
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
              {/* The wordmark replaces the old image lockup. It uses the same label reveal as the nav
                  items, so the collapsed rail clips it to nothing and the hover-widened rail slides
                  it back in on the same 200ms curve. There is no glyph: the Product Owner asked for
                  the label alone. */}
              <span className={cn(labelClass, 'font-heading text-xl font-bold tracking-tight')}>
                SIMEDIA
              </span>
            </SidebarMenuButton>
          </SidebarMenuItem>
        </SidebarMenu>
      </SidebarHeader>

      <SidebarContent className='overflow-hidden group-data-[collapsible=icon]:pt-2'>
        <ScrollArea className='min-h-0 flex-1'>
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
                          open={createOpen}
                          onOpenChange={setCreateOpen}
                          container={rail}
                          trigger={
                            <SidebarMenuButton
                              className={cn(menuButtonClass, pinnedRow)}
                              // The Create page renders outside this shell, so the menu being open is
                              // the only moment the rail can show Create as engaged; the bold stroke
                              // follows it.
                              isActive={active || createOpen || isOpen}
                              aria-label={t('Create content')}
                            />
                          }
                        >
                          <span className={iconColumnClass} aria-hidden='true'>
                            <item.icon size={20} weight={createIconWeight(active || createOpen || isOpen)} />
                          </span>
                          <span className={labelClass}>{tText(item.label)}</span>
                        </PlatformFlyout>
                      </SidebarMenuItem>
                    )
                  }

                  return (
                    <SidebarMenuItem key={item.href}>
                      <SidebarMenuButton
                        className={cn(menuButtonClass, pinnedRow)}
                        render={<Link href={item.href} aria-current={active ? 'page' : undefined} />}
                        isActive={active}
                      >
                        <span className={iconColumnClass} aria-hidden='true'>
                          <item.icon size={20} weight={active ? 'fill' : 'regular'} />
                        </span>
                        <span className={labelClass}>{tText(item.label)}</span>
                      </SidebarMenuButton>
                    </SidebarMenuItem>
                  )
                })}
              </SidebarMenu>
            </SidebarGroupContent>
          </SidebarGroup>
        </ScrollArea>
      </SidebarContent>
    </Sidebar>
  )
}

export default SidebarNav
