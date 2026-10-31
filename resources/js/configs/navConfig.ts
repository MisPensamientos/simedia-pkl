import type { Icon as PhosphorIcon } from '@phosphor-icons/react'
import { ChartBarIcon, FilePlusIcon, FileTextIcon, HouseIcon, PaperPlaneTiltIcon, UsersThreeIcon } from '@phosphor-icons/react'

export type NavItem = {
  icon: PhosphorIcon
  label: string
  href: string

  /** Route prefix that also marks this item active, for panels with sub-routes. */
  activePath?: string
}

/**
 * The six destinations, in sidebar order. Sidebar, bottom navigation, and command palette all read
 * this list, so the three can never disagree.
 */
export const navItems: NavItem[] = [
  { icon: HouseIcon, label: 'Dashboard', href: '/simedia/home' },
  { icon: FileTextIcon, label: 'Content', href: '/simedia/content', activePath: '/simedia/content' },
  { icon: FilePlusIcon, label: 'Create', href: '/simedia/content/create' },
  { icon: UsersThreeIcon, label: 'Accounts', href: '/simedia/accounts' },
  { icon: PaperPlaneTiltIcon, label: 'Publication', href: '/simedia/publication' },
  { icon: ChartBarIcon, label: 'Analytics', href: '/simedia/analytics' }
]

/**
 * Exact routes win over prefixes; otherwise the longest matching prefix marks the item active.
 * Wizard sub-routes below Create keep Content lit, per design.md §6.
 */
export const isItemActive = (item: NavItem, pathname: string): boolean => {
  const exact = navItems.find((candidate) => candidate.href === pathname)

  if (exact) {
    return exact.href === item.href
  }

  if (/^\/simedia\/content\/create\/.+/.test(pathname)) {
    return item.href === '/simedia/content'
  }

  return item.activePath ? pathname.startsWith(item.activePath) : pathname === item.href
}
