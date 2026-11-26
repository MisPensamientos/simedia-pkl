import type { Icon as PhosphorIcon } from '@phosphor-icons/react'
import { ChartBarIcon, HouseIcon, MagnifyingGlassIcon, PlusIcon, FileTextIcon, CalendarDotsIcon, PulseIcon, StackIcon, SwatchesIcon, TerminalWindowIcon, UsersThreeIcon } from '@phosphor-icons/react'

export type NavItem = {
  icon: PhosphorIcon
  label: string
  href: string

  /** Route prefix that also marks this item active, for panels with sub-routes. */
  activePath?: string
}

/**
 * The eight destinations, in sidebar order. Sidebar, bottom navigation, and command palette all read
 * this list, so the three can never disagree.
 */
export const navItems: NavItem[] = [
  { icon: HouseIcon, label: 'Dashboard', href: '/simedia/home' },
  { icon: FileTextIcon, label: 'Content', href: '/simedia/content', activePath: '/simedia/content' },
  { icon: PlusIcon, label: 'Create', href: '/simedia/content/create' },
  { icon: CalendarDotsIcon, label: 'Schedule', href: '/simedia/schedule', activePath: '/simedia/schedule' },
  { icon: StackIcon, label: 'Batch', href: '/simedia/batch', activePath: '/simedia/batch' },
  { icon: MagnifyingGlassIcon, label: 'Search', href: '/simedia/search' },
  { icon: UsersThreeIcon, label: 'Accounts', href: '/simedia/accounts' },
  { icon: ChartBarIcon, label: 'Analytics', href: '/simedia/analytics' },
  { icon: PulseIcon, label: 'Sentiment', href: '/simedia/sentiment' },
  { icon: TerminalWindowIcon, label: 'Logs', href: '/simedia/logs' },
  { icon: SwatchesIcon, label: 'Templates', href: '/simedia/templates' }
]

/**
 * On a phone Create lives in the header and Analytics and Sentiment are reached from the sheet, so
 * the bottom bar holds the other four. Both bars read this list rather than slicing `navItems`, so removing a
 * destination from one never silently moves it into the other.
 */
const MOBILE_PRIMARY = ['/simedia/home', '/simedia/content', '/simedia/schedule', '/simedia/accounts']
const MOBILE_MORE = ['/simedia/batch', '/simedia/search', '/simedia/analytics', '/simedia/sentiment', '/simedia/templates', '/simedia/logs']

export const bottomNavItems: NavItem[] = navItems.filter((item) => MOBILE_PRIMARY.includes(item.href))

/** The destinations that do not fit in the five-slot phone bar. */
export const moreNavItems: NavItem[] = navItems.filter((item) => MOBILE_MORE.includes(item.href))

/**
 * Create draws a `+`, a stroke glyph with nothing to fill: the filled weight other destinations use
 * for "active" changes nothing on it, so its weight is what carries the state.
 */
export const createIconWeight = (active: boolean): 'bold' | 'regular' => (active ? 'bold' : 'regular')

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
