import type { Icon as PhosphorIcon } from '@phosphor-icons/react'
import {
  FacebookLogoIcon,
  InstagramLogoIcon,
  ThreadsLogoIcon,
  TiktokLogoIcon,
  XLogoIcon,
  YoutubeLogoIcon
} from '@phosphor-icons/react'

export type Platform = {
  value: 'instagram' | 'tiktok' | 'x' | 'threads' | 'facebook' | 'youtube'
  label: string
  icon: PhosphorIcon
  readOnly: boolean
}

/**
 * One config list feeds Accounts, Publication, and Analytics (design.md §7). Only Instagram can be
 * connected and selected for publishing at this stage; the rest render the "Read only" label.
 */
export const platforms: Platform[] = [
  { value: 'instagram', label: 'Instagram', icon: InstagramLogoIcon, readOnly: false },
  { value: 'tiktok', label: 'TikTok', icon: TiktokLogoIcon, readOnly: true },
  { value: 'x', label: 'X', icon: XLogoIcon, readOnly: true },
  { value: 'threads', label: 'Threads', icon: ThreadsLogoIcon, readOnly: true },
  { value: 'facebook', label: 'Facebook', icon: FacebookLogoIcon, readOnly: true },
  { value: 'youtube', label: 'YouTube', icon: YoutubeLogoIcon, readOnly: true }
]
